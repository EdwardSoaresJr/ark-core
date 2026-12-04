<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Portal\PortalAccessChallenge;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config()->set('services.twilio.auth_token', 'test-token');
    config()->set('services.twilio.account_sid', 'ACtestaccount');

    ShopSettings::current()->update([
        'shop_name' => 'LugsNPlugs',
        'telephony_inbound_number' => '7195559999',
        'twilio_account_sid' => 'ACtestaccount',
        'twilio_auth_token' => 'test-token',
    ]);
});

test('portal sign-in shows shop contact help without a secondary get-a-code card', function () {
    $this->get(route('portal.access'))
        ->assertOk()
        ->assertSee('Send Code', false)
        ->assertSee('Need help signing in?', false)
        ->assertSee('Contact our shop', false)
        ->assertDontSee("Don't have a code yet?", false)
        ->assertDontSee('Resend code', false);
});

test('verify shows resend assistance only after a code was requested', function () {
    usePlatformPortalMail();

    portalAccessCustomer(email: 'resend-help@example.test');

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'resend-help@example.test',
    ])->assertRedirect(route('portal.access.verify'));

    $this->get(route('portal.access.verify'))
        ->assertOk()
        ->assertSee('Resend code', false)
        ->assertDontSee("Don't have a code yet?", false);
});

test('customer can access portal with sms code', function () {
    Http::fake([
        'https://api.twilio.com/*' => Http::response([
            'sid' => 'SMportal001',
            'status' => 'queued',
        ], 201),
    ]);

    $customer = portalAccessCustomer(phone: '7195551212');

    $this->post(route('portal.access.challenges.store'), [
        'contact' => '719-555-1212',
    ])->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice')
        ->assertSessionHas('portal_access_challenge_id');

    $challenge = PortalAccessChallenge::query()->sole();
    $plainCode = null;

    Http::assertSent(function ($request) use (&$plainCode): bool {
        if (! str_contains($request->url(), 'api.twilio.com')) {
            return false;
        }

        parse_str((string) $request->body(), $body);
        $message = (string) ($body['Body'] ?? '');

        if (preg_match('/(\d{6})/', $message, $matches) !== 1) {
            return false;
        }

        $plainCode = $matches[1];

        return true;
    });

    expect($plainCode)->toMatch('/^\d{6}$/')
        ->and($challenge->customer_id)->toBe($customer->id)
        ->and($challenge->destination)->toBe('7195551212');

    $this->post(route('portal.access.verify.store'), [
        'code' => $plainCode,
    ])->assertRedirect(route('portal.home'));

    $this->get(route('portal.home'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertSee('2014 Jeep Wrangler')
        ->assertSee('2021 Subaru Outback');
});

test('customer can access portal with email code', function () {
    usePlatformPortalMail();

    $customer = portalAccessCustomer(email: 'molly@example.test');

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'molly@example.test',
    ])->assertRedirect(route('portal.access.verify'));

    $challenge = PortalAccessChallenge::query()->sole();
    $plainCode = recordedPortalSignInCode();

    assertPlatformTransactionalMail('portal.sign_in', 'molly@example.test', $plainCode);

    $this->post(route('portal.access.verify.store'), [
        'code' => $plainCode,
    ])->assertRedirect(route('portal.home'));
});

test('connected shop sends portal sign-in codes through platform', function () {
    usePlatformPortalMail();

    portalAccessCustomer(email: 'molly@example.test');

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'molly@example.test',
    ])->assertRedirect(route('portal.access.verify'));

    assertPlatformTransactionalMail('portal.sign_in', 'molly@example.test');
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/starter/'));
});

test('unknown contact still redirects to verify without revealing absence', function () {
    Mail::fake();

    Http::fake([
        'https://api.twilio.com/*' => Http::response(['sid' => 'SMnone', 'status' => 'queued'], 201),
    ]);

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'unknown@example.test',
    ])->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice')
        ->assertSessionMissing('portal_access_challenge_id');

    expect(PortalAccessChallenge::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('placeholder easter egg stays on sign in and never sends a code', function (string $contact, string $messageNeedle) {
    Mail::fake();
    Http::fake();

    $expected = \App\Ark\Operations\Portal\PortalAccessEasterEgg::messageFor($contact);
    expect($expected)->not->toBeNull();

    $this->from(route('portal.access'))
        ->post(route('portal.access.challenges.store'), [
            'contact' => $contact,
        ])
        ->assertRedirect(route('portal.access'))
        ->assertSessionHas('portal_access_easter_egg', $expected)
        ->assertSessionMissing('portal_access_challenge_id');

    expect(PortalAccessChallenge::query()->count())->toBe(0);
    Mail::assertNothingSent();
    Http::assertNothingSent();

    $this->get(route('portal.access'))
        ->assertOk()
        ->assertSee($messageNeedle, false)
        ->assertSee($contact, false);
})->with([
    'jenny email' => ['jenny@example.com', 'jukebox'],
    'jenny email mixed case' => ['Jenny@Example.com', 'jukebox'],
    'jenny phone' => ['555-867-5309', 'jukebox'],
    'prior local jenny phone' => ['719-867-5309', 'jukebox'],
    'crash override email' => ['crashoverride@example.com', 'hack the planet'],
    'acid burn email' => ['acidburn@example.com', 'Gibson'],
    'hackers phone' => ['555-555-4202', 'Zero Cool'],
    'venkman email' => ['venkman@example.com', 'who you gonna call'],
    'ghostbusters phone' => ['555-555-2368', 'Ghostbusters hotline'],
    'ferris email' => ['ferris@example.com', 'personal day'],
    'bueller phone' => ['555-555-2383', 'not coming in'],
    'neo email' => ['neo@example.com', 'no code'],
    'matrix phone' => ['555-555-0690', 'callback number'],
]);

test('invalid code does not create portal session', function () {
    usePlatformPortalMail();

    portalAccessCustomer(email: 'verify@example.test');

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'verify@example.test',
    ])->assertRedirect(route('portal.access.verify'));

    $this->post(route('portal.access.verify.store'), [
        'code' => '000000',
    ])->assertRedirect()
        ->assertSessionHasErrors('code');

    $this->get(route('portal.home'))->assertRedirect(route('portal.access'));
});

test('wrong customer cannot access another customers vehicles through session guard', function () {
    usePlatformPortalMail();

    $owner = portalAccessCustomer(email: 'owner@example.test');
    $other = Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'Customer',
        'phone' => '7195559999',
        'email' => 'other@example.test',
    ]);

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'owner@example.test',
    ]);

    $challenge = PortalAccessChallenge::query()->sole();
    $plainCode = portalAccessPlainCodeFromMailFake();

    $this->post(route('portal.access.verify.store'), [
        'code' => $plainCode,
    ])->assertRedirect(route('portal.home'));

    $this->get(route('portal.home'))
        ->assertOk()
        ->assertSee($owner->first_name)
        ->assertDontSee('Other Customer');

    expect($other->id)->not->toBe($owner->id);
});

test('unconfigured email delivery redirects like unknown contact and deletes orphan challenge', function () {
    config()->set('services.ark_platform.mail_send', false);

    portalAccessCustomer(email: 'nodeliver@example.test');

    $this->withSession([
        'portal_access_challenge_id' => 999,
        'portal_access_destination_label' => 'n***@example.test',
    ])->from(route('portal.access'))
        ->post(route('portal.access.challenges.store'), [
            'contact' => 'nodeliver@example.test',
        ])
        ->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice', 'If we found a matching record, we sent a 6-digit code.')
        ->assertSessionMissing('portal_access_challenge_id')
        ->assertSessionMissing('portal_access_destination_label')
        ->assertSessionMissing('errors');

    expect(PortalAccessChallenge::query()->count())->toBe(0);
});

test('unconfigured sms delivery redirects without five hundred and cleans session', function () {
    ShopSettings::current()->update([
        'twilio_account_sid' => null,
        'twilio_auth_token' => null,
        'telephony_inbound_number' => null,
    ]);
    config()->set('services.twilio.auth_token', null);
    config()->set('services.twilio.account_sid', null);

    portalAccessCustomer(phone: '7195553434');

    $this->withSession([
        'portal_access_challenge_id' => 888,
        'portal_access_destination_label' => '(719) 555-3434',
    ])->post(route('portal.access.challenges.store'), [
        'contact' => '719-555-3434',
    ])
        ->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice')
        ->assertSessionMissing('portal_access_challenge_id')
        ->assertSessionMissing('portal_access_destination_label');

    expect(PortalAccessChallenge::query()->count())->toBe(0);
});

test('provider mail failure redirects without disclosing codes or destination', function () {
    enableHostedPlatformMail();

    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        if (str_contains($request->url(), '/api/v1/services/mail/messages/transactional')) {
            return Http::response([
                'ok' => false,
                'message' => 'provider rejected code 654321 for secret@example.test',
            ], 200);
        }

        return Http::response([], 200);
    });

    portalAccessCustomer(email: 'secret@example.test');

    $response = $this->from(route('portal.access'))
        ->post(route('portal.access.challenges.store'), [
            'contact' => 'secret@example.test',
        ]);

    $response->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice')
        ->assertSessionMissing('portal_access_challenge_id');

    expect(PortalAccessChallenge::query()->count())->toBe(0);

    $follow = $this->followRedirects($response);
    $follow->assertOk();
    expect($follow->getContent())
        ->not->toContain('654321')
        ->not->toContain('provider rejected')
        ->and($follow->getContent())->toContain('If we found a matching record');
});

test('delivery failure response shape matches unknown contact to avoid enumeration', function () {
    config()->set('services.ark_platform.mail_send', false);

    portalAccessCustomer(email: 'known@example.test');

    $failed = $this->post(route('portal.access.challenges.store'), [
        'contact' => 'known@example.test',
    ]);

    $unknown = $this->post(route('portal.access.challenges.store'), [
        'contact' => 'missing@example.test',
    ]);

    $failed->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice', 'If we found a matching record, we sent a 6-digit code.')
        ->assertSessionMissing('portal_access_challenge_id');

    $unknown->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice', 'If we found a matching record, we sent a 6-digit code.')
        ->assertSessionMissing('portal_access_challenge_id');
});

test('provider exception containing a code is not chained or logged', function () {
    $logged = [];
    \Illuminate\Support\Facades\Log::listen(function (\Illuminate\Log\Events\MessageLogged $event) use (&$logged): void {
        $logged[] = [
            'level' => $event->level,
            'message' => $event->message,
            'context' => $event->context,
        ];
    });

    $this->app->bind(\App\Ark\Operations\Messaging\OutboundSmsTransport::class, function () {
        return new class implements \App\Ark\Operations\Messaging\OutboundSmsTransport
        {
            public function isConfigured(): bool
            {
                return true;
            }

            public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): \App\Ark\Operations\Messaging\OutboundSmsResult
            {
                throw new RuntimeException('Twilio rejected body with code 112233 for '.$toPhone.': '.$body);
            }
        };
    });

    portalAccessCustomer(phone: '7195551212');

    try {
        app(\App\Ark\Operations\Portal\CreatePortalAccessChallengeAction::class)
            ->execute('719-555-1212');
        expect(false)->toBeTrue('expected PortalAccessDeliveryException');
    } catch (\App\Ark\Operations\Portal\PortalAccessDeliveryException $e) {
        expect($e->getMessage())->toBe(
            'We could not send a sign-in code right now. Call the shop or try again later.',
        )
            ->and($e->getPrevious())->toBeNull()
            ->and($e->getMessage())->not->toContain('112233')
            ->and($e->getMessage())->not->toContain('7195551212')
            ->and($e->getMessage())->not->toContain('sign-in code is');
    }

    expect(PortalAccessChallenge::query()->count())->toBe(0);

    $deliveryLogs = collect($logged)->filter(
        fn (array $entry): bool => str_contains((string) $entry['message'], 'Portal sign-in delivery failed'),
    );
    expect($deliveryLogs)->not->toBeEmpty();
    foreach ($deliveryLogs as $entry) {
        $encoded = json_encode($entry) ?: '';
        expect($encoded)
            ->not->toContain('112233')
            ->not->toContain('7195551212')
            ->not->toContain('sign-in code is');
    }
});

test('rate limited destination still redirects to verify without revealing limit', function () {
    usePlatformPortalMail();

    portalAccessCustomer(email: 'limited@example.test');

    foreach (range(1, 3) as $_) {
        $this->post(route('portal.access.challenges.store'), [
            'contact' => 'limited@example.test',
        ])->assertRedirect(route('portal.access.verify'));
    }

    expect(PortalAccessChallenge::query()->count())->toBeGreaterThan(0);

    $this->post(route('portal.access.challenges.store'), [
        'contact' => 'limited@example.test',
    ])
        ->assertRedirect(route('portal.access.verify'))
        ->assertSessionHas('portal_access_notice')
        ->assertSessionMissing('portal_access_challenge_id');
});

function portalAccessCustomer(?string $phone = null, ?string $email = null): Customer
{
    $customer = Customer::query()->create([
        'first_name' => 'Molly',
        'last_name' => 'Customer',
        'phone' => $phone ?? '7195550100',
        'email' => $email ?? 'molly.customer@example.test',
    ]);

    Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2014,
        'make' => 'Jeep',
        'model' => 'Wrangler',
        'plate' => 'JEEP14',
    ]);

    Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2021,
        'make' => 'Subaru',
        'model' => 'Outback',
        'plate' => 'SUB21',
    ]);

    return $customer;
}

function portalAccessPlainCodeFromMailFake(): string
{
    return recordedPortalSignInCode();
}
