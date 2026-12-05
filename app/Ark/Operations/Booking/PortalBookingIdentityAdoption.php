<?php

namespace App\Ark\Operations\Booking;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\EmailVerification\EmailVerification;
use App\Ark\Operations\EmailVerification\EmailVerificationAuthority;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\PhoneVerification\PhoneVerification;
use App\Ark\Operations\PhoneVerification\PhoneVerificationAuthority;
use App\Ark\Operations\Portal\PortalAccessChallenge;
use App\Ark\Operations\Portal\PortalAccessChannel;
use App\Ark\Operations\Portal\PortalAccessProof;
use App\Ark\Operations\Portal\RepairOrderPortalSessionController;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Bridge an active portal login into a consumable Book APT verification proof (#144).
 *
 * Portal-derived proofs remain bound to a live portal authentication context. Ordinary guest OTP
 * proofs do not use this service and keep their existing lifecycle.
 */
final class PortalBookingIdentityAdoption
{
    public const STORE_KEY = 'portal_adoption';

    public function __construct(
        private readonly PhoneVerificationAuthority $phones,
        private readonly EmailVerificationAuthority $emails,
    ) {}

    /**
     * Mint or reuse a booking verification session slice for the current portal customer.
     * Writes into $store (ArraySession / identity_token backing store). Returns true on success.
     */
    public function adoptInto(Session $store, bool $embed = false): bool
    {
        if ($embed) {
            return false;
        }

        $gate = $this->authorizationContext();
        if ($gate === null) {
            return false;
        }

        ['customer' => $customer, 'proof' => $proof, 'challenge' => $challenge] = $gate;

        $absoluteExpiresAt = $this->absoluteExpiryTimestamp($proof, $challenge);
        if ($absoluteExpiresAt <= now()->timestamp) {
            return false;
        }

        $tenantKey = function_exists('tenant') && tenant() !== null
            ? (string) (tenant()->getTenantKey() ?? tenant()->getKey() ?? '')
            : 'standalone';
        $limiterKey = 'portal-booking-adopt:'.sha1($tenantKey.'|'.$proof['customer_id'].'|'.$proof['challenge_id']);
        if (RateLimiter::tooManyAttempts($limiterKey, 30)) {
            Log::warning('Portal booking adoption rate limited.', [
                'customer_id' => $proof['customer_id'],
                'challenge_id' => $proof['challenge_id'],
            ]);

            return false;
        }
        RateLimiter::hit($limiterKey, 3600);

        $existing = $store->get(self::STORE_KEY);
        if (is_array($existing)
            && (int) ($existing['challenge_id'] ?? 0) === $proof['challenge_id']
            && (int) ($existing['customer_id'] ?? 0) === $proof['customer_id']
            && (int) ($existing['absolute_expires_at'] ?? 0) === $absoluteExpiresAt
            && $this->unconsumedVerificationId($existing) !== null
            && $this->assertAuthorized($store)
        ) {
            return true;
        }

        $channel = PortalAccessChannel::from($proof['channel']);
        if ($channel === PortalAccessChannel::Sms) {
            $sessionSlice = $this->phones->adoptPortalVerification($proof['destination']);
        } else {
            $sessionSlice = $this->emails->adoptPortalVerification($proof['destination']);
        }

        if ($sessionSlice === null) {
            return false;
        }

        // Cap the verified session slice so reload cannot extend past the original adoption deadline.
        $sessionSlice['verified_at'] = min(
            (int) ($sessionSlice['verified_at'] ?? now()->timestamp),
            $absoluteExpiresAt - 1,
        );

        $authorityKey = $channel === PortalAccessChannel::Sms
            ? PhoneVerificationAuthority::SESSION_KEY
            : EmailVerificationAuthority::SESSION_KEY;

        $store->forget($channel === PortalAccessChannel::Sms
            ? EmailVerificationAuthority::SESSION_KEY
            : PhoneVerificationAuthority::SESSION_KEY);
        $store->put($authorityKey, $sessionSlice);
        $store->put(self::STORE_KEY, [
            'challenge_id' => $proof['challenge_id'],
            'customer_id' => $proof['customer_id'],
            'channel' => $channel === PortalAccessChannel::Sms ? 'phone' : 'email',
            'destination' => $proof['destination'],
            'adopted_at' => now()->timestamp,
            'absolute_expires_at' => $absoluteExpiresAt,
            'verification_id' => (int) ($sessionSlice['verification_id'] ?? 0),
            'adoption_generation' => $proof['adoption_generation'],
        ]);

        $recognition = BookingRecognition::forVerifiedContact(
            $channel === PortalAccessChannel::Sms ? $proof['destination'] : null,
            $channel === PortalAccessChannel::Email ? $proof['destination'] : null,
        );

        if ($recognition->customerId() !== null && $recognition->customerId() !== $customer->id) {
            Log::warning('Portal booking adoption aborted: recognition customer mismatch.', [
                'portal_customer_id' => $customer->id,
                'recognition_customer_id' => $recognition->customerId(),
            ]);
            $store->forget([self::STORE_KEY, $authorityKey]);

            return false;
        }

        return true;
    }

    /**
     * Fail closed for portal-derived proofs when the originating portal context is gone or stale.
     * Guest OTP stores (no STORE_KEY) always pass.
     */
    public function assertAuthorized(Session $store): bool
    {
        $meta = $store->get(self::STORE_KEY);
        if (! is_array($meta)) {
            return true;
        }

        $gate = $this->authorizationContext();
        if ($gate === null) {
            return false;
        }

        ['customer' => $customer, 'proof' => $proof] = $gate;

        if ((int) ($meta['customer_id'] ?? 0) !== $proof['customer_id']
            || (int) ($meta['customer_id'] ?? 0) !== (int) $customer->id
            || (int) ($meta['challenge_id'] ?? 0) !== $proof['challenge_id']
        ) {
            return false;
        }

        $absolute = (int) ($meta['absolute_expires_at'] ?? 0);
        if ($absolute < 1 || $absolute <= now()->timestamp) {
            return false;
        }

        $destination = (string) ($meta['destination'] ?? '');
        if ($destination === '' || $destination !== $proof['destination']) {
            return false;
        }

        $bookingChannel = (string) ($meta['channel'] ?? '');
        if ($bookingChannel === 'phone') {
            $normalized = PhoneNumber::normalize($destination);
            if ($normalized === null || PhoneNumber::normalize((string) $customer->phone) !== $normalized) {
                return false;
            }
        } elseif ($bookingChannel === 'email') {
            $email = EmailVerification::normalizeEmail($destination);
            if ($email === null || EmailVerification::normalizeEmail((string) $customer->email) !== $email) {
                return false;
            }
        } else {
            return false;
        }

        return true;
    }

    /**
     * Clear portal-derived identity from a booking store when authorization is lost.
     */
    public function revokeFrom(Session $store): void
    {
        $meta = $store->get(self::STORE_KEY);
        if (! is_array($meta)) {
            return;
        }

        $store->forget([
            self::STORE_KEY,
            PhoneVerificationAuthority::SESSION_KEY,
            EmailVerificationAuthority::SESSION_KEY,
        ]);
    }

    /**
     * @return array{customer: Customer, proof: array, challenge: PortalAccessChallenge}|null
     */
    private function authorizationContext(): ?array
    {
        if (! Auth::guard('portal')->check()) {
            return null;
        }

        $authId = Auth::guard('portal')->id();
        $customer = is_numeric($authId) ? Customer::query()->find((int) $authId) : null;
        if (! $customer instanceof Customer) {
            return null;
        }

        $session = session();
        if ($session->has(RepairOrderPortalSessionController::STAFF_ACTOR_SESSION_KEY)) {
            return null;
        }

        $proof = PortalAccessProof::read($session);
        if ($proof === null || $proof['customer_id'] !== (int) $customer->id) {
            return null;
        }

        $challenge = PortalAccessChallenge::query()->find($proof['challenge_id']);
        if ($challenge === null
            || $challenge->used_at === null
            || (int) $challenge->customer_id !== $proof['customer_id']
            || (string) $challenge->destination !== $proof['destination']
        ) {
            return null;
        }

        $channel = $challenge->channel instanceof PortalAccessChannel
            ? $challenge->channel
            : PortalAccessChannel::tryFrom((string) $challenge->channel);

        if ($channel === null || $channel->value !== $proof['channel']) {
            return null;
        }

        if ($channel === PortalAccessChannel::Sms) {
            $normalized = PhoneNumber::normalize($proof['destination']);
            if ($normalized === null || PhoneNumber::normalize((string) $customer->phone) !== $normalized) {
                return null;
            }
        } else {
            $email = EmailVerification::normalizeEmail($proof['destination']);
            if ($email === null || EmailVerification::normalizeEmail((string) $customer->email) !== $email) {
                return null;
            }
        }

        $usedAt = $challenge->used_at instanceof Carbon
            ? $challenge->used_at->getTimestamp()
            : $proof['verified_at'];

        if ($usedAt < 1 || Carbon::createFromTimestamp($usedAt)->lte(now()->subMinutes(PortalAccessProof::adoptionTtlMinutes()))) {
            return null;
        }

        return compact('customer', 'proof', 'challenge');
    }

    /**
     * @param  array{challenge_id: int, customer_id: int, channel: string, destination: string, verified_at: int, adoption_generation: int}  $proof
     */
    private function absoluteExpiryTimestamp(array $proof, PortalAccessChallenge $challenge): int
    {
        $fromUsed = ($challenge->used_at instanceof Carbon
            ? $challenge->used_at->getTimestamp()
            : $proof['verified_at']) + (PortalAccessProof::adoptionTtlMinutes() * 60);

        // Never later than the original adoption deadline; mint/refresh cannot extend it.
        return $fromUsed;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function unconsumedVerificationId(array $meta): ?int
    {
        $id = (int) ($meta['verification_id'] ?? 0);
        if ($id < 1) {
            return null;
        }

        $channel = (string) ($meta['channel'] ?? '');
        if ($channel === 'phone') {
            $ok = PhoneVerification::query()->whereKey($id)->whereNull('consumed_at')->whereNotNull('verified_at')->exists();
        } elseif ($channel === 'email') {
            $ok = EmailVerification::query()->whereKey($id)->whereNull('consumed_at')->whereNotNull('verified_at')->exists();
        } else {
            return null;
        }

        return $ok ? $id : null;
    }
}
