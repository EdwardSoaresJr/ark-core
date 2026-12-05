<?php

namespace App\Ark\Operations\Portal;

/**
 * Server-only record of which consumed portal challenge established the current portal login.
 * Used by Book APT (#144) to mint booking verification proofs without a second OTP.
 */
final class PortalAccessProof
{
    public const SESSION_KEY = 'portal_access_proof';

    /**
     * Absolute adoption eligibility window after the portal challenge was consumed.
     * Independent of Laravel session idle lifetime and of the original OTP entry window.
     */
    public static function adoptionTtlMinutes(): int
    {
        $authority = max(1, (int) config('phone_verification.session_ttl_minutes', 30));
        $email = max(1, (int) config('email_verification.session_ttl_minutes', 30));
        $configured = (int) config('portal.booking_adoption_ttl_minutes', 0);

        if ($configured > 0) {
            return min($configured, $authority, $email);
        }

        return min($authority, $email);
    }

    /**
     * @return array{
     *     challenge_id: int,
     *     customer_id: int,
     *     channel: string,
     *     destination: string,
     *     verified_at: int,
     *     adoption_generation: int
     * }|null
     */
    /**
     * @param  \Illuminate\Contracts\Session\Session|\Illuminate\Session\SessionManager|null  $session
     */
    public static function read(mixed $session = null): ?array
    {
        $session ??= session();
        $proof = $session->get(self::SESSION_KEY);

        if (! is_array($proof)) {
            return null;
        }

        $challengeId = (int) ($proof['challenge_id'] ?? 0);
        $customerId = (int) ($proof['customer_id'] ?? 0);
        $channel = (string) ($proof['channel'] ?? '');
        $destination = (string) ($proof['destination'] ?? '');
        $verifiedAt = (int) ($proof['verified_at'] ?? 0);
        $generation = (int) ($proof['adoption_generation'] ?? 1);

        if ($challengeId < 1 || $customerId < 1 || $destination === '' || $verifiedAt < 1) {
            return null;
        }

        if (! in_array($channel, [PortalAccessChannel::Sms->value, PortalAccessChannel::Email->value], true)) {
            return null;
        }

        return [
            'challenge_id' => $challengeId,
            'customer_id' => $customerId,
            'channel' => $channel,
            'destination' => $destination,
            'verified_at' => $verifiedAt,
            'adoption_generation' => max(1, $generation),
        ];
    }

    /**
     * @param  \Illuminate\Contracts\Session\Session|\Illuminate\Session\SessionManager  $session
     */
    public static function write(
        mixed $session,
        PortalAccessChallenge $challenge,
    ): void {
        $session->put(self::SESSION_KEY, [
            'challenge_id' => (int) $challenge->id,
            'customer_id' => (int) $challenge->customer_id,
            'channel' => $challenge->channel instanceof PortalAccessChannel
                ? $challenge->channel->value
                : (string) $challenge->channel,
            'destination' => (string) $challenge->destination,
            'verified_at' => now()->timestamp,
            'adoption_generation' => 1,
        ]);
    }

    /**
     * @param  \Illuminate\Contracts\Session\Session|\Illuminate\Session\SessionManager  $session
     */
    public static function forget(mixed $session): void
    {
        $session->forget(self::SESSION_KEY);
    }
}
