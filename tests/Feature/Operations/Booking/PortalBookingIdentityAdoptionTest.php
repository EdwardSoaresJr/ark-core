<?php

use App\Ark\Operations\Booking\PortalBookingIdentityAdoption;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneVerification\PhoneVerification;
use App\Ark\Operations\PhoneVerification\PhoneVerificationAuthority;
use App\Ark\Operations\Portal\PortalAccessChallenge;
use App\Ark\Operations\Portal\PortalAccessChannel;
use App\Ark\Operations\Portal\PortalAccessProof;
use App\Ark\Operations\Portal\RepairOrderPortalSessionController;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.twilio.auth_token', 'test-token');
    config()->set('services.twilio.account_sid', 'ACtestaccount');
    config()->set('phone_verification.session_ttl_minutes', 30);

    ShopSettings::current()->update([
        'shop_name' => 'Adoption Garage',
        'telephony_inbound_number' => '7195559999',
        'twilio_account_sid' => 'ACtestaccount',
        'twilio_auth_token' => 'test-token',
    ]);
});

function bookingStore(): Store
{
    $store = new Store('portal_booking_adopt', new ArraySessionHandler(30));
    $store->start();

    return $store;
}

function portalCustomerWithChallenge(string $phone = '7195551212'): array
{
    Http::fake([
        'https://api.twilio.com/*' => Http::response(['sid' => 'SMadopt001', 'status' => 'queued'], 201),
    ]);

    $customer = Customer::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Customer',
        'phone' => $phone,
        'email' => 'ada.adopt@example.test',
    ]);

    test()->post(route('portal.access.challenges.store'), [
        'contact' => $phone,
    ])->assertRedirect(route('portal.access.verify'));

    $challenge = PortalAccessChallenge::query()->sole();
    $plainCode = null;
    Http::assertSent(function ($request) use (&$plainCode): bool {
        if (! str_contains($request->url(), 'api.twilio.com')) {
            return false;
        }
        parse_str((string) $request->body(), $body);
        if (preg_match('/(\d{6})/', (string) ($body['Body'] ?? ''), $m) !== 1) {
            return false;
        }
        $plainCode = $m[1];

        return true;
    });

    test()->post(route('portal.access.verify.store'), [
        'code' => $plainCode,
    ])->assertRedirect(route('portal.home'));

    expect(session()->has(PortalAccessProof::SESSION_KEY))->toBeTrue()
        ->and(Auth::guard('portal')->id())->toBe($customer->id);

    return ['customer' => $customer->fresh(), 'challenge' => $challenge->fresh()];
}

test('portal verify writes access proof for customer sessions', function () {
    portalCustomerWithChallenge();

    $proof = PortalAccessProof::read();
    expect($proof)->not->toBeNull()
        ->and($proof['channel'])->toBe(PortalAccessChannel::Sms->value)
        ->and($proof['destination'])->toBe('7195551212');
});

test('happy path adopts portal sms proof into booking store without another otp', function () {
    ['customer' => $customer] = portalCustomerWithChallenge();
    $store = bookingStore();
    $adoption = app(PortalBookingIdentityAdoption::class);

    expect($adoption->adoptInto($store))->toBeTrue()
        ->and($store->get(PhoneVerificationAuthority::SESSION_KEY))->toBeArray()
        ->and($store->get(PortalBookingIdentityAdoption::STORE_KEY)['customer_id'])->toBe($customer->id);

    $verificationId = (int) $store->get(PortalBookingIdentityAdoption::STORE_KEY)['verification_id'];
    expect(PhoneVerification::query()->whereKey($verificationId)->whereNotNull('verified_at')->whereNull('consumed_at')->exists())->toBeTrue();

    // Repeat adopt reuses the unconsumed row.
    $before = PhoneVerification::query()->count();
    expect($adoption->adoptInto($store))->toBeTrue()
        ->and(PhoneVerification::query()->count())->toBe($before);
});

test('embed mode never adopts', function () {
    portalCustomerWithChallenge();
    $store = bookingStore();

    expect(app(PortalBookingIdentityAdoption::class)->adoptInto($store, embed: true))->toBeFalse()
        ->and($store->has(PortalBookingIdentityAdoption::STORE_KEY))->toBeFalse();
});

test('staff impersonation never adopts', function () {
    ['customer' => $customer] = portalCustomerWithChallenge();
    session()->put(RepairOrderPortalSessionController::STAFF_ACTOR_SESSION_KEY, 99);
    PortalAccessProof::forget(session());

    $store = bookingStore();
    expect(app(PortalBookingIdentityAdoption::class)->adoptInto($store))->toBeFalse();

    // Even with a forged proof blob, staff sessions fail closed.
    session()->put(PortalAccessProof::SESSION_KEY, [
        'challenge_id' => 1,
        'customer_id' => $customer->id,
        'channel' => 'sms',
        'destination' => '7195551212',
        'verified_at' => now()->timestamp,
        'adoption_generation' => 1,
    ]);
    expect(app(PortalBookingIdentityAdoption::class)->adoptInto($store))->toBeFalse();
});

test('previously minted token fails after portal logout', function () {
    portalCustomerWithChallenge();
    $store = bookingStore();
    $adoption = app(PortalBookingIdentityAdoption::class);
    expect($adoption->adoptInto($store))->toBeTrue();
    $tokenMeta = $store->get(PortalBookingIdentityAdoption::STORE_KEY);

    $this->post(route('portal.logout'))->assertRedirect();
    expect(Auth::guard('portal')->check())->toBeFalse();

    // Rehydrate the previously minted booking store after logout.
    $replay = bookingStore();
    $replay->put(PortalBookingIdentityAdoption::STORE_KEY, $tokenMeta);
    $replay->put(PhoneVerificationAuthority::SESSION_KEY, $store->get(PhoneVerificationAuthority::SESSION_KEY));

    expect($adoption->assertAuthorized($replay))->toBeFalse();
});

test('absolute adoption deadline is not extended by refresh', function () {
    ['challenge' => $challenge] = portalCustomerWithChallenge();
    $challenge->forceFill(['used_at' => now()->subMinutes(PortalAccessProof::adoptionTtlMinutes() + 1)])->save();

    $store = bookingStore();
    expect(app(PortalBookingIdentityAdoption::class)->adoptInto($store))->toBeFalse();
});

test('ordinary guest otp proof remains authorized without portal session', function () {
    $store = bookingStore();
    $store->put(PhoneVerificationAuthority::SESSION_KEY, [
        'phone' => '7195558888',
        'verified_at' => now()->timestamp,
        'verification_id' => 123,
    ]);

    expect(app(PortalBookingIdentityAdoption::class)->assertAuthorized($store))->toBeTrue();
});

test('contact change after adoption fails authorization', function () {
    ['customer' => $customer] = portalCustomerWithChallenge();
    $store = bookingStore();
    $adoption = app(PortalBookingIdentityAdoption::class);
    expect($adoption->adoptInto($store))->toBeTrue();

    $customer->forceFill(['phone' => '7195559999'])->save();

    expect($adoption->assertAuthorized($store))->toBeFalse();
});
