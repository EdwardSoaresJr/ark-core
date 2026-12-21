<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\OutboundSmsLifecycle;
use App\Ark\Operations\Messaging\OutboundSmsResult;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Messaging\SendOutboundContactMessageAction;
use App\Ark\Operations\Messaging\SendOutboundMessageAction;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    config()->set('services.ark_platform.communications_authority', false);
    config()->set('services.ark_platform.communications_send', false);
});

function lifecycleTransport(object $state): OutboundSmsTransport
{
    return new class($state) implements OutboundSmsTransport
    {
        public function __construct(private object $state) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            $this->state->sends++;
            $this->state->keys[] = collect($context)->firstWhere('type', 'idempotency_key')['id'] ?? null;
            if (($this->state->fail ?? null) === 'timeout') {
                throw new RuntimeException('Connection timed out.');
            }
            if (($this->state->fail ?? null) === 'rejected') {
                throw new RuntimeException('Provider rejected the message.');
            }
            if (($this->state->fail ?? null) === 'crash-after-accept') {
                throw new RuntimeException('Worker interrupted after provider accept.');
            }

            return new OutboundSmsResult('SMlife'.str_pad((string) $this->state->sends, 28, '0', STR_PAD_LEFT), 'queued');
        }
    };
}

test('outbound sms persists a pending record before the provider is called', function (): void {
    $state = (object) ['sends' => 0, 'keys' => [], 'seenPending' => false];
    app()->instance(OutboundSmsTransport::class, new class($state) implements OutboundSmsTransport
    {
        public function __construct(private object $state) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            $pending = ConversationMessage::query()->where('metadata->idempotency_key', 'conversation-send:life-1')->first();
            $this->state->seenPending = $pending instanceof ConversationMessage
                && ($pending->metadata['delivery_status'] ?? null) === OutboundSmsLifecycle::PENDING;
            $this->state->sends++;

            return new OutboundSmsResult('SMpending000000000000000000000001', 'queued');
        }
    });

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558801',
    ]);

    $result = app(SendOutboundContactMessageAction::class)->execute(
        $conversation,
        $this->advisor,
        'Pending first.',
        idempotencyKey: 'life-1',
    );

    expect($state->seenPending)->toBeTrue()
        ->and($result['message']->metadata['delivery_status'])->toBe('queued')
        ->and($result['message']->metadata['twilio_message_sid'])->toBe('SMpending000000000000000000000001');
});

test('a retry with the same key does not send a second external message', function (): void {
    $state = (object) ['sends' => 0, 'keys' => []];
    app()->instance(OutboundSmsTransport::class, lifecycleTransport($state));
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558802',
    ]);

    $first = app(SendOutboundContactMessageAction::class)->execute($conversation, $this->advisor, 'Same text.', idempotencyKey: 'life-2');
    $again = app(SendOutboundContactMessageAction::class)->execute($conversation, $this->advisor, 'Same text.', idempotencyKey: 'life-2');

    expect($state->sends)->toBe(1)
        ->and($state->keys)->toBe(['conversation-send:life-2'])
        ->and($again['message']->is($first['message']))->toBeTrue()
        ->and(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBe(1);
});

test('an unknown provider outcome is not sent again on retry', function (): void {
    $state = (object) ['sends' => 0, 'keys' => [], 'fail' => 'timeout'];
    app()->instance(OutboundSmsTransport::class, lifecycleTransport($state));
    $customer = Customer::query()->create([
        'first_name' => 'Unknown',
        'last_name' => 'Outcome',
        'phone' => '7195558803',
    ]);

    expect(fn () => app(SendOutboundMessageAction::class)->execute(
        customer: $customer,
        actor: $this->advisor,
        body: 'Maybe sent.',
        idempotencyKey: 'life-unknown',
    ))->toThrow(RuntimeException::class);

    $message = ConversationMessage::query()->where('metadata->idempotency_key', 'life-unknown')->first();
    expect($message?->metadata['delivery_status'])->toBe(OutboundSmsLifecycle::UNKNOWN)
        ->and($state->sends)->toBe(1);

    $state->fail = null;
    $retry = app(SendOutboundMessageAction::class)->execute(
        customer: $customer,
        actor: $this->advisor,
        body: 'Maybe sent.',
        idempotencyKey: 'life-unknown',
    );

    expect($state->sends)->toBe(1)
        ->and($retry['message']->is($message))->toBeTrue()
        ->and($retry['message']->fresh()->metadata['delivery_status'])->toBe(OutboundSmsLifecycle::UNKNOWN);
});

test('a confirmed provider rejection can be retried with the same key', function (): void {
    $state = (object) ['sends' => 0, 'keys' => [], 'fail' => 'rejected'];
    app()->instance(OutboundSmsTransport::class, lifecycleTransport($state));
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558804',
    ]);

    expect(fn () => app(SendOutboundContactMessageAction::class)->execute(
        $conversation,
        $this->advisor,
        'Retry me.',
        idempotencyKey: 'life-fail',
    ))->toThrow(RuntimeException::class);

    expect(ConversationMessage::query()->where('metadata->idempotency_key', 'conversation-send:life-fail')->value('id'))->not->toBeNull()
        ->and($state->sends)->toBe(1);

    $state->fail = null;
    $retry = app(SendOutboundContactMessageAction::class)->execute(
        $conversation,
        $this->advisor,
        'Retry me.',
        idempotencyKey: 'life-fail',
    );

    expect($state->sends)->toBe(2)
        ->and($state->keys)->toBe(['conversation-send:life-fail', 'conversation-send:life-fail'])
        ->and($retry['message']->metadata['delivery_status'])->toBe('queued')
        ->and(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBe(1);
});
