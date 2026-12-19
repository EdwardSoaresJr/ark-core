<?php

use App\Ark\Installation\Mail\InboundConversationEmail;
use App\Ark\Installation\Mail\InboundMailboxReader;
use App\Ark\Installation\Mail\InstallationMailConfiguration;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\RecordInboundConversationEmail;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Native Mail Shop',
        'installation_mail_mode' => InstallationMailConfiguration::MODE_SHOP,
        'installation_mail_enabled' => true,
        'installation_mail_mailer' => 'smtp',
        'installation_mail_host' => '127.0.0.1',
        'installation_mail_port' => 587,
        'installation_mail_from_address' => 'shop@example.test',
        'cloud_status' => 'disconnected',
    ]);
});

function inboundEmail(array $overrides = []): InboundConversationEmail
{
    return new InboundConversationEmail(
        from: $overrides['from'] ?? 'parts@vendor.test',
        fromName: $overrides['fromName'] ?? 'Vendor Desk',
        to: $overrides['to'] ?? ['shop@example.test'],
        cc: $overrides['cc'] ?? [],
        subject: $overrides['subject'] ?? 'Pickup window',
        body: $overrides['body'] ?? 'Can you confirm Tuesday?',
        messageId: $overrides['messageId'] ?? '<in-1@vendor.test>',
        inReplyTo: $overrides['inReplyTo'] ?? null,
        references: $overrides['references'] ?? null,
        providerMessageId: $overrides['providerMessageId'] ?? 'imap:11',
        occurredAt: $overrides['occurredAt'] ?? Carbon::parse('2026-11-01 09:15:00'),
        attachments: $overrides['attachments'] ?? [],
    );
}

test('inbound email from an unknown sender appears without a customer record', function (): void {
    $message = app(RecordInboundConversationEmail::class)->record(inboundEmail());

    expect($message)->not->toBeNull()
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Email)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Inbound)
        ->and($message->metadata['subject'])->toBe('Pickup window')
        ->and($message->metadata['message_id'])->toBe('<in-1@vendor.test>')
        ->and($message->occurred_at?->equalTo(Carbon::parse('2026-11-01 09:15:00')))->toBeTrue();

    $conversation = Conversation::query()->find($message->conversation_id);
    expect($conversation?->contact_surface)->toBe(ConversationContactSurface::Email)
        ->and($conversation?->contact_address)->toBe('parts@vendor.test')
        ->and($conversation?->customer_id)->toBeNull()
        ->and($conversation?->waiting_on)->toBe(ConversationWaitingOn::Shop);

    $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('parts@vendor.test')
        ->assertSee('Can you confirm Tuesday?');
});

test('inbound email replies stay on the thread named by In-Reply-To', function (): void {
    $outboundConversation = app(ConversationResolver::class)->forEmail('claims@vendor.test');
    app(ConversationRecorder::class)->record(
        $outboundConversation,
        app(ConversationParticipantResolver::class)->advisor($outboundConversation, $this->advisor),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Outbound,
        'Please send the invoice.',
        metadata: [
            'subject' => 'Warranty claim',
            'message_id' => '<out-1@shop.test>',
            'email_message_id' => '<out-1@shop.test>',
        ],
    );

    $reply = app(RecordInboundConversationEmail::class)->record(inboundEmail([
        'from' => 'adjuster@vendor.test',
        'subject' => 'Re: Warranty claim',
        'body' => 'Invoice attached.',
        'messageId' => '<in-2@vendor.test>',
        'inReplyTo' => '<out-1@shop.test>',
        'references' => '<out-1@shop.test>',
        'providerMessageId' => 'imap:12',
    ]));

    expect($reply?->conversation_id)->toBe($outboundConversation->id);
});

test('duplicate inbound email is recorded once', function (): void {
    $first = app(RecordInboundConversationEmail::class)->record(inboundEmail());
    $second = app(RecordInboundConversationEmail::class)->record(inboundEmail([
        'providerMessageId' => 'imap:99',
    ]));

    expect($second?->id)->toBe($first?->id)
        ->and(ConversationMessage::query()->where('channel', OperationalCommunicationChannel::Email)->count())->toBe(1);
});

test('ambiguous customer email stays unlinked', function (): void {
    Customer::query()->create(['first_name' => 'One', 'last_name' => 'Shared', 'email' => 'shared@vendor.test']);
    Customer::query()->create(['first_name' => 'Two', 'last_name' => 'Shared', 'email' => 'shared@vendor.test']);

    $message = app(RecordInboundConversationEmail::class)->record(inboundEmail([
        'from' => 'shared@vendor.test',
        'messageId' => '<shared@vendor.test>',
        'providerMessageId' => 'imap:13',
    ]));

    $conversation = Conversation::query()->find($message?->conversation_id);
    expect($conversation?->customer_id)->toBeNull()
        ->and($conversation?->links()->where('linkable_type', (new Customer)->getMorphClass())->count())->toBe(0);
});

test('mailbox fetch records unread mail through a fake reader and skips hosted products', function (): void {
    $reader = new class implements InboundMailboxReader
    {
        public array $seen = [];

        public function unread(): array
        {
            return [['uid' => '11', 'email' => inboundEmail()]];
        }

        public function markSeen(string $uid): void
        {
            $this->seen[] = $uid;
        }
    };
    app()->instance(InboundMailboxReader::class, $reader);
    ShopSettings::current()->persistTrusted([
        'installation_mail_imap_enabled' => true,
        'installation_mail_imap_host' => '127.0.0.1',
        'installation_mail_imap_port' => 993,
        'installation_mail_imap_encryption' => 'ssl',
        'installation_mail_imap_username' => 'shop',
        'installation_mail_imap_password' => 'secret',
        'installation_mail_imap_mailbox' => 'INBOX',
    ]);

    $this->artisan('mail:fetch-inbox')->assertSuccessful();

    expect(ConversationMessage::query()->where('metadata->provider_message_id', 'imap:11')->exists())->toBeTrue()
        ->and($reader->seen)->toBe(['11']);
});
