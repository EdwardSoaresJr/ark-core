<?php

use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerSmsConsentStatus;
use App\Ark\Operations\Customers\CustomerSmsSendEligibility;
use App\Ark\Operations\Messaging\OutboundSmsReadiness;
use App\Ark\Operations\Messaging\OutboundSmsResult;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Settings\ShopIntegrationCredentials;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use App\Ark\Platform\Communications\PlatformCommunicationsInboxProjection;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    config()->set('broadcasting.default', 'null');
});

test('inbox compose opens the authorized compose workflow instead of global search', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertOk()
        ->assertSee(route('operations.communications.compose.create'), false)
        ->assertDontSee('label="Compose" data-ops-global-search-open', false);

    $this->actingAs($advisor)
        ->get(route('operations.communications.compose.create', ['phone' => '7195550199']))
        ->assertOk()
        ->assertSee('New Message', false)
        ->assertSee('7195550199', false);
});

test('outbound sms readiness follows platform send or configured transport not env twilio alone', function (): void {
    config()->set('services.ark_platform.communications_authority', false);
    config()->set('services.ark_platform.communications_send', false);

    app()->instance(OutboundSmsTransport::class, new class implements OutboundSmsTransport
    {
        public function isConfigured(): bool
        {
            return false;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            return new OutboundSmsResult('SMready000000000000000000000000001', 'queued');
        }
    });

    expect(OutboundSmsReadiness::ready())->toBeFalse();

    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_send', true);
    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'test-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);

    expect(ManagedCommunicationsGate::platformSend())->toBeTrue()
        ->and(OutboundSmsReadiness::ready())->toBeTrue();

    $customer = Customer::query()->create([
        'first_name' => 'Ready',
        'last_name' => 'Text',
        'phone' => '7195550201',
        'sms_consent_status' => CustomerSmsConsentStatus::Subscribed,
    ]);

    expect(CustomerSmsSendEligibility::for($customer, ShopIntegrationCredentials::forCurrentShop())->canSend())
        ->toBeTrue();
});

test('platform inbox projects delivery status consent notices and live events from workspace signals', function (): void {
    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_inbox', true);
    config()->set('services.ark_platform.communications_core_mirror', false);

    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'test-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Signal',
        'last_name' => 'Lane',
        'phone' => '7195550202',
        'sms_consent_status' => CustomerSmsConsentStatus::OptedOut,
    ]);
    app(ConversationWork::class)->ensureForPhone('7195550202');

    Http::fake(function ($request) {
        $url = $request->url();
        if (str_contains($url, '/conversations/pc_signal')) {
            return Http::response([
                'ok' => true,
                'conversation' => [
                    'public_id' => 'pc_signal',
                    'contact_address' => '+17195550202',
                ],
                'messages' => [
                    [
                        'public_id' => 'pm_fail',
                        'direction' => 'outbound',
                        'body' => 'Still need the keys?',
                        'delivery_status' => 'undelivered',
                        'error_code' => '30005',
                        'occurred_at' => now()->subMinute()->toIso8601String(),
                    ],
                ],
            ], 200);
        }

        return Http::response([
            'ok' => true,
            'conversations' => [[
                'public_id' => 'pc_signal',
                'contact_address' => '+17195550202',
                'last_message_at' => now()->toIso8601String(),
                'preview' => 'Still need the keys?',
                'delivery_status' => 'undelivered',
                'unread' => false,
                'core_customer_id' => null,
            ]],
        ], 200);
    });

    $workspace = app(PlatformCommunicationsInboxProjection::class)->inbox(
        $advisor,
        'pc_signal',
        'needs',
    );

    expect($workspace['notices'] ?? null)->toBeArray()
        ->and($workspace['live_events'] ?? null)->toBeArray()
        ->and($workspace['thread']['event_deliveries'][0]['failed'] ?? false)->toBeTrue()
        ->and($workspace['thread']['event_deliveries'][0]['status'] ?? null)->toBe('undelivered')
        ->and($workspace['thread']['identity']['permission']['texting'] ?? null)->toBe('opted_out')
        ->and($workspace['context']['permission']['texting'] ?? null)->toBe('opted_out');

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'platform_conversation' => 'pc_signal',
        ]))
        ->assertOk()
        ->assertSee('data-comms-delivery="undelivered"', false)
        ->assertSee('data-comms-context-texting="opted_out"', false)
        ->assertSee('Conversation', false)
        ->assertSee('State', false);
});

test('filter=all remains a deep link without a redundant lane pill', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Needs attention')
        ->toContain('Waiting')
        ->toContain('Resolved')
        ->not->toContain('>All</span>')
        ->and(substr_count($html, 'filter=all'))->toBeGreaterThan(0);
});
