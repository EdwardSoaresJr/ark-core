<?php

use App\Ark\Installation\Mail\InstallationMailConfiguration;
use App\Ark\Operations\Communications\BuiltinCommunicationChannelAdapter;
use App\Ark\Operations\Communications\CallableCommunicationProvider;
use App\Ark\Operations\Communications\CommunicationChannelCapabilities;
use App\Ark\Operations\Communications\CommunicationChannelRegistry;
use App\Ark\Operations\Communications\CommunicationsSurfaceChannel;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\CoreCommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Messaging\OutboundSmsResult;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    Http::fake();
});

function phaseAAdvisor(): User
{
    return User::factory()->create()->assignRole(ArkRole::Advisor->value);
}

function phaseAKeys(array $payload): array
{
    return array_map(
        fn (array $item): string => (string) ($item['key'] ?? ''),
        $payload['list_items'] ?? [],
    );
}

test('history lists conversation identities without requiring a search', function (): void {
    $advisor = phaseAAdvisor();
    $conversation = app(ConversationResolver::class)->forPhone('7195557601');
    app(ConversationRecorder::class)->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, null, 'History Guest'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Need a quote',
    );
    $conversation->update(['status' => ConversationStatus::Resolved]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.history'))
        ->assertOk()
        ->assertSee('conversation='.$conversation->id, false)
        ->assertSee('(719) 555-7601', false);
});

test('unknown phone identities remain first-class All rows', function (): void {
    $advisor = phaseAAdvisor();
    $conversation = app(ConversationResolver::class)->forPhone('7195557602');
    app(ConversationRecorder::class)->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, null, 'Unknown caller'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Is this the shop?',
    );

    $all = app(CommunicationsWorkspaceProjection::class)->inbox($advisor, null, null, null, null, null, 'all', 'everyone');

    expect($conversation->customer_id)->toBeNull()
        ->and(phaseAKeys($all))->toContain('conversation:'.$conversation->fresh()->id);
});

test('archived conversations remain in All after archive and leave Needs attention', function (): void {
    $advisor = phaseAAdvisor();
    $conversation = app(ConversationResolver::class)->forPhone('7195557603');
    app(ConversationRecorder::class)->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, null, 'Archive Guest'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Please archive after this',
    );
    app(ConversationWork::class)->archive($conversation->fresh(), $advisor);

    $workspace = app(CommunicationsWorkspaceProjection::class);
    $all = $workspace->inbox($advisor, null, null, null, null, null, 'all', 'everyone');
    $needs = $workspace->inbox($advisor, null, null, null, null, null, 'needs', 'everyone');
    $archived = $workspace->inbox($advisor, null, null, null, null, null, 'archived', 'everyone');

    expect(phaseAKeys($all))->toContain('conversation:'.$conversation->id)
        ->and(phaseAKeys($needs))->not->toContain('conversation:'.$conversation->id)
        ->and(phaseAKeys($archived))->toContain('conversation:'.$conversation->id);
});

test('channel registry keeps SMS and Twilio-style providers separate and refuses internal dispatch', function (): void {
    $registry = app(CommunicationChannelRegistry::class);

    expect($registry->adapter('sms')?->id())->toBe('sms')
        ->and($registry->adapter('internal')?->capabilities()->internalOnly)->toBeTrue()
        ->and($registry->dispatchAllowed('internal'))->toBeFalse()
        ->and($registry->dispatchAllowed('sms'))->toBeTrue()
        ->and($registry->providers('sms'))->not->toBeEmpty()
        ->and($registry->inboxFilterTabs())->toContain(CommunicationsSurfaceChannel::Sms)
        ->and($registry->inboxFilterTabs())->not->toContain(CommunicationsSurfaceChannel::Messenger);

    $registry->register(new BuiltinCommunicationChannelAdapter(
        'test',
        'Test channel',
        null,
        new CommunicationChannelCapabilities(text: true, reply: true),
        fn (): bool => true,
    ));
    $registry->registerProvider(new CallableCommunicationProvider(
        'alternate_sms',
        'sms',
        managed: false,
        configured: fn (): bool => true,
    ));

    $smsProviders = array_map(
        fn ($provider): string => $provider->id(),
        app(CommunicationChannelRegistry::class)->providers('sms'),
    );

    expect($registry->adapter('test')?->available())->toBeTrue()
        ->and($smsProviders)->toContain('configured_sms')
        ->and($smsProviders)->toContain('alternate_sms');
});

test('standalone Core boots the channel registry without a hosted subscription', function (): void {
    $registry = app(CommunicationChannelRegistry::class);

    expect($registry->adapter('email')?->capabilities()->threading)->toBeTrue()
        ->and($registry->adapter('phone')?->capabilities()->recordings)->toBeTrue()
        ->and($registry->adapter('portal')?->available())->toBeTrue()
        ->and(collect($registry->providers())->every(fn ($provider): bool => $provider->managed() === false))->toBeTrue();
});

test('native email provider stays unconfigured until installation mail can send', function (): void {
    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Native Mail Shop',
        'installation_mail_mode' => InstallationMailConfiguration::MODE_DISABLED,
        'installation_mail_enabled' => false,
        'cloud_status' => 'disconnected',
        'ark_mail_from_email' => null,
    ]);

    $registry = app(CommunicationChannelRegistry::class);

    expect($registry->channelConfigured('email'))->toBeFalse()
        ->and($registry->adapter('email')?->available())->toBeTrue();

    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Native Mail Shop',
        'installation_mail_mode' => InstallationMailConfiguration::MODE_SHOP,
        'installation_mail_enabled' => true,
        'installation_mail_mailer' => 'smtp',
        'installation_mail_host' => '127.0.0.1',
        'installation_mail_port' => 587,
        'installation_mail_from_address' => 'shop@example.test',
        'cloud_status' => 'disconnected',
        'ark_mail_from_email' => null,
    ]);

    expect(app(CommunicationChannelRegistry::class)->channelConfigured('email'))->toBeTrue();
});

test('sms composer readiness follows the registered sms provider', function (): void {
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
            return new OutboundSmsResult('SMphaseb00000000000000000000000001', 'queued');
        }
    });

    $registry = app(CommunicationChannelRegistry::class);

    expect($registry->channelConfigured('sms'))->toBeFalse()
        ->and(CoreCommunicationsWorkspaceSignals::messagingReady())->toBeFalse()
        ->and($registry->adapter('sms')?->available())->toBeTrue();

    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_send', true);
    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'test-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);

    expect(ManagedCommunicationsGate::platformSend())->toBeTrue()
        ->and(app(CommunicationChannelRegistry::class)->channelConfigured('sms'))->toBeTrue()
        ->and(CoreCommunicationsWorkspaceSignals::messagingReady())->toBeTrue();
});
