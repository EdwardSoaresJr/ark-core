<?php

use App\Ark\Install\InstallationIdentity;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\SendOutboundMessageAction;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'retired-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);
    config()->set('services.twilio.auth_token', 'authority-test-token');
});

function postSignedInboundSms(array $params): Illuminate\Testing\TestResponse
{
    $url = 'http://localhost/webhooks/communications/twilio/messaging/incoming';
    ksort($params, SORT_STRING);
    $data = $url;
    foreach ($params as $key => $value) {
        $data .= $key.$value;
    }

    return test()->call('POST', $url, $params, [], [], [
        'HTTP_X_TWILIO_SIGNATURE' => base64_encode(hash_hmac('sha1', $data, 'authority-test-token', true)),
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
    ], http_build_query($params));
}

test('stale Platform connection data does not make the platform transcript the shop Inbox', function (): void {
    expect(ManagedCommunicationsGate::platformConnected())->toBeTrue()
        ->and(ManagedCommunicationsGate::platformInbox())->toBeFalse()
        ->and(ManagedCommunicationsGate::platformSend())->toBeTrue();
});

test('inbound texts record in Core even when stale Platform connection data remains', function (): void {
    expect(ManagedCommunicationsGate::platformInbox())->toBeFalse()
        ->and(ManagedCommunicationsGate::platformSend())->toBeTrue();

    Http::fake();

    postSignedInboundSms([
        'MessageSid' => 'SMauthority0000000000000000000001',
        'From' => '+17195550142',
        'To' => '+17195556227',
        'Body' => 'Is my truck ready?',
    ])->assertOk();

    $message = ConversationMessage::query()->sole();
    expect($message->body)->toBe('Is my truck ready?')
        ->and($message->metadata['twilio_message_sid'] ?? null)->toBe('SMauthority0000000000000000000001');
    Http::assertNothingSent();
});

test('the authority switch is read from ARK_PLATFORM_COMMUNICATIONS_AUTHORITY', function (): void {
    $config = file_get_contents(base_path('config/services.php'));

    expect($config)->toContain("'communications_authority' => env('ARK_PLATFORM_COMMUNICATIONS_AUTHORITY', true)");
});

test('platform-authority send with Core mirror off still writes a Core conversation row', function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    InstallationIdentity::write('11111111-1111-4111-8111-111111111111');
    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_send', true);
    config()->set('services.ark_platform.communications_core_mirror', false);

    expect(ManagedCommunicationsGate::platformSend())->toBeTrue()
        ->and(ManagedCommunicationsGate::coreMirrorEnabled())->toBeFalse()
        ->and(ManagedCommunicationsGate::platformInbox())->toBeFalse();

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Riley',
        'last_name' => 'Nguyen',
        'phone' => '7195550142',
    ]);

    Http::fake([
        'https://cloud.test/*' => Http::response([
            'ok' => true,
            'status' => 'queued',
            'provider_message_id' => 'SMauthoritysend1',
        ], 200),
    ]);

    $result = app(SendOutboundMessageAction::class)->execute(
        customer: $customer,
        actor: $advisor,
        body: 'Your truck is ready.',
        idempotencyKey: 'authority-send-1',
    );

    expect($result['message'])->not->toBeNull()
        ->and($result['provider_message_sid'])->toBe('SMauthoritysend1')
        ->and(ConversationMessage::query()->count())->toBe(1)
        ->and(ConversationMessage::query()->sole()->body)->toBe('Your truck is ready.')
        ->and(ConversationMessage::query()->sole()->metadata['idempotency_key'] ?? null)->toBe('authority-send-1');

    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sms/messages/conversation'));
});

test('the retired platform inbox send route cannot deliver without a Core conversation', function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    Http::fake();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->postJson('/app/communications/platform-conversations/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/messages', [
            'body' => 'Should not send',
            'idempotency_key' => 'retired-platform-send',
        ])
        ->assertNotFound();

    expect(ConversationMessage::query()->count())->toBe(0);
    Http::assertNothingSent();
});
