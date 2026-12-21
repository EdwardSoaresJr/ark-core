<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationMessageAttachment;
use App\Ark\Operations\Messaging\OutboundAttachmentStore;
use App\Ark\Operations\Messaging\OutboundSmsResult;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Messaging\SendOutboundContactMessageAction;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    Storage::fake('local');

    $this->sent = new class implements OutboundSmsTransport
    {
        /** @var list<list<array{type: string, id: string}>> */
        public array $contexts = [];

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            $this->contexts[] = $context;

            return new OutboundSmsResult('SM'.str_pad((string) count($this->contexts), 32, '0', STR_PAD_LEFT), 'queued');
        }
    };

    app()->instance(OutboundSmsTransport::class, $this->sent);
});

function idempotencyConversation(): Conversation
{
    return Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558090',
    ]);
}

test('a conversation send hands its idempotency key to the transport so a retry is not sent twice', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    app(SendOutboundContactMessageAction::class)->execute(
        idempotencyConversation(), $advisor, 'Your car is ready.', idempotencyKey: 'compose-123',
    );

    expect($this->sent->contexts)->toBe([[['type' => 'idempotency_key', 'id' => 'conversation-send:compose-123']]]);
});

test('a conversation send without a caller key is refused', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    expect(fn () => app(SendOutboundContactMessageAction::class)->execute(idempotencyConversation(), $advisor, 'Your car is ready.'))
        ->toThrow(RuntimeException::class, 'stable idempotency key');

    expect($this->sent->contexts)->toBe([]);
});

test('a repeated key the transport answers with the first send is not recorded again', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $transport = new class implements OutboundSmsTransport
    {
        public int $sends = 0;

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            $this->sends++;

            return new OutboundSmsResult('SMreplay00000000000000000000000001', 'queued');
        }
    };
    app()->instance(OutboundSmsTransport::class, $transport);
    $conversation = idempotencyConversation();
    $send = fn () => app(SendOutboundContactMessageAction::class)->execute($conversation, $advisor, 'Here are the photos.',
        idempotencyKey: 'compose-photo', attachments: [UploadedFile::fake()->image('pads.jpg', 64, 64)]);

    $first = $send();
    $again = $send();

    expect($again['message']->is($first['message']))->toBeTrue()
        ->and(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBe(1)
        ->and(ConversationMessageAttachment::query()->count())->toBe(1)
        ->and(Storage::disk('local')->files(OutboundAttachmentStore::STORAGE_DIRECTORY))->toHaveCount(1);
});
