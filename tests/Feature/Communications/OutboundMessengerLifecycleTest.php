<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\OutboundMessengerLifecycle;
use App\Ark\Operations\Messaging\OutboundMessengerResult;
use App\Ark\Operations\Messaging\OutboundMessengerTransport;
use App\Ark\Operations\Messaging\SendOutboundMessengerAction;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    ShopSettings::current()->persistTrusted([
        'messenger_page_id' => 'page-life-1',
        'communications_channels' => [
            'messenger' => [
                'enabled' => true,
                'page_id' => 'page-life-1',
            ],
        ],
    ]);
    ShopSettings::forgetCurrent();
});

function messengerLifecycleCustomer(): Customer
{
    $customer = Customer::query()->create([
        'first_name' => 'Meta',
        'last_name' => 'Life',
        'phone' => '7195558820',
        'messenger_psid' => 'psid-life-1',
        'messenger_page_id' => 'page-life-1',
    ]);
    $conversation = app(ConversationResolver::class)->forContactKey(
        ConversationContactSurface::Messenger,
        'page-life-1:psid-life-1',
    );
    app(ConversationRecorder::class)->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, $customer, displayName: 'Meta Life'),
        OperationalCommunicationChannel::Messenger,
        OperationalCommunicationDirection::Inbound,
        'Can you look at this?',
    );

    return $customer;
}

test('outbound messenger persists a pending record before the provider is called', function (): void {
    $state = (object) ['sends' => 0, 'seenPending' => false];
    app()->instance(OutboundMessengerTransport::class, new class($state) implements OutboundMessengerTransport
    {
        public function __construct(private object $state) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $pageId, string $psid, string $body, array $mediaUrls = [], array $context = []): OutboundMessengerResult
        {
            $pending = ConversationMessage::query()->where('metadata->idempotency_key', 'messenger:'.Customer::query()->where('messenger_psid', 'psid-life-1')->value('id').':msg-life-1')->first();
            $this->state->seenPending = $pending instanceof ConversationMessage
                && ($pending->metadata['delivery_status'] ?? null) === OutboundMessengerLifecycle::PENDING;
            $this->state->sends++;

            return new OutboundMessengerResult('mid.pending.1', 'accepted');
        }
    });

    $customer = messengerLifecycleCustomer();
    $result = app(SendOutboundMessengerAction::class)->execute(
        customer: $customer,
        actor: $this->advisor,
        body: 'Pending first.',
        idempotencyKey: 'msg-life-1',
    );

    expect($state->seenPending)->toBeTrue()
        ->and($state->sends)->toBe(1)
        ->and($result['message']->metadata['delivery_status'])->toBe('accepted')
        ->and($result['provider_message_id'])->toBe('mid.pending.1')
        ->and($result['message']->body)->toBe('Pending first.');
});

test('an unknown messenger outcome is not sent again on retry', function (): void {
    $state = (object) ['sends' => 0, 'fail' => 'timeout'];
    app()->instance(OutboundMessengerTransport::class, new class($state) implements OutboundMessengerTransport
    {
        public function __construct(private object $state) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $pageId, string $psid, string $body, array $mediaUrls = [], array $context = []): OutboundMessengerResult
        {
            $this->state->sends++;
            if (($this->state->fail ?? null) === 'timeout') {
                throw new RuntimeException('Connection timed out.');
            }

            return new OutboundMessengerResult('mid.retry.1', 'accepted');
        }
    });

    $customer = messengerLifecycleCustomer();

    expect(fn () => app(SendOutboundMessengerAction::class)->execute(
        customer: $customer,
        actor: $this->advisor,
        body: 'Maybe sent.',
        idempotencyKey: 'msg-life-unknown',
    ))->toThrow(RuntimeException::class);

    $message = ConversationMessage::query()->where('body', 'Maybe sent.')->first();
    expect($message?->metadata['delivery_status'])->toBe(OutboundMessengerLifecycle::UNKNOWN)
        ->and($state->sends)->toBe(1);

    $state->fail = null;
    $retry = app(SendOutboundMessengerAction::class)->execute(
        customer: $customer,
        actor: $this->advisor,
        body: 'Maybe sent.',
        idempotencyKey: 'msg-life-unknown',
    );

    expect($state->sends)->toBe(1)
        ->and($retry['message']->is($message))->toBeTrue()
        ->and($retry['message']->fresh()->metadata['delivery_status'])->toBe(OutboundMessengerLifecycle::UNKNOWN);
});
