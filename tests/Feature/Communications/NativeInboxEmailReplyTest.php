<?php

use App\Ark\Installation\Mail\InstallationMailConfiguration;
use App\Ark\Installation\Mail\InstallationMailTransportFactory;
use App\Ark\Operations\Communications\CoreCommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    config()->set('broadcasting.default', 'null');
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->sent = [];
});

function nativeInboxMailOff(): void
{
    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Native Mail Shop',
        'installation_mail_mode' => InstallationMailConfiguration::MODE_DISABLED,
        'installation_mail_enabled' => false,
        'cloud_status' => 'disconnected',
        'ark_mail_from_email' => null,
    ]);
}

function nativeInboxMailOn(array &$sent): void
{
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

    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->andReturnUsing(function (RawMessage $message) use (&$sent) {
        $sent[] = $message;

        return null;
    });
    app()->instance(InstallationMailTransportFactory::class, new class($transport) extends InstallationMailTransportFactory
    {
        public function __construct(private TransportInterface $transport) {}

        public function make(array $config): TransportInterface
        {
            return $this->transport;
        }
    });
}

test('standalone inbox email stays unavailable until installation mail is configured', function (): void {
    nativeInboxMailOff();
    $conversation = app(ConversationResolver::class)->forEmail('parts@vendor.test');

    expect(app(CoreCommunicationsWorkspaceSignals::class)->emailReplyUrl($conversation))->toBeNull();

    $this->actingAs($this->advisor)
        ->post(route('operations.communications.conversations.email', $conversation), [
            'body' => 'Need a quote',
        ])
        ->assertNotFound();
});

test('standalone inbox email sends through installation mail and records transport acceptance', function (): void {
    nativeInboxMailOn($this->sent);
    $conversation = app(ConversationResolver::class)->forEmail('parts@vendor.test');

    expect(app(CoreCommunicationsWorkspaceSignals::class)->emailReplyUrl($conversation))
        ->toBe(route('operations.communications.conversations.email', $conversation));

    $this->actingAs($this->advisor)
        ->from(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]))
        ->post(route('operations.communications.conversations.email', $conversation), [
            'subject' => 'Warranty claim',
            'body' => 'Please send the invoice.',
            'cc' => 'claims@vendor.test',
            'bcc' => 'archive@shop.test',
            'idempotency_key' => 'native-email-1',
            'return_to' => route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]),
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->where('conversation_id', $conversation->id)->sole();
    expect($message->channel)->toBe(OperationalCommunicationChannel::Email)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Outbound)
        ->and($message->body)->toBe('Please send the invoice.')
        ->and($message->metadata['subject'])->toBe('Warranty claim')
        ->and($message->metadata['cc'])->toBe(['claims@vendor.test'])
        ->and($message->metadata['bcc'])->toBe(['archive@shop.test'])
        ->and($message->metadata['delivery'])->toBe('transport_accepted')
        ->and($message->metadata['delivery'])->not->toBe('delivered')
        ->and($conversation->fresh()->waiting_on)->not->toBe(ConversationWaitingOn::Customer)
        ->and($this->sent)->toHaveCount(1);

    $this->actingAs($this->advisor)
        ->post(route('operations.communications.conversations.email', $conversation), [
            'body' => 'Invoice attached.',
            'idempotency_key' => 'native-email-attach',
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('invoice.pdf', 12, 'application/pdf')],
        ])
        ->assertRedirect();

    $withFile = ConversationMessage::query()->where('conversation_id', $conversation->id)->where('body', 'Invoice attached.')->sole();
    expect($withFile->attachments)->toHaveCount(1)
        ->and($withFile->attachments->first()?->content_type)->toBe('application/pdf')
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->exists((string) $withFile->attachments->first()?->storage_path))->toBeTrue();

    $email = $this->sent[0];
    expect($email)->toBeInstanceOf(Email::class)
        ->and($email->getSubject())->toBe('Warranty claim')
        ->and($email->getCc()[0]->getAddress())->toBe('claims@vendor.test')
        ->and($email->getBcc()[0]->getAddress())->toBe('archive@shop.test')
        ->and($email->getHeaders()->get('Message-ID')?->getBodyAsString())->toBe($message->metadata['message_id']);
});

test('standalone inbox email reply keeps threading headers from the previous message', function (): void {
    nativeInboxMailOn($this->sent);
    $conversation = app(ConversationResolver::class)->forEmail('advisor.reply@vendor.test');
    app(ConversationRecorder::class)->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, displayName: 'Vendor'),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'Can you confirm?',
        metadata: [
            'subject' => 'Pickup time',
            'message_id' => '<prev@vendor.test>',
            'references' => '<root@vendor.test>',
        ],
    );

    $this->actingAs($this->advisor)
        ->post(route('operations.communications.conversations.email', $conversation), [
            'body' => 'Confirmed for Tuesday.',
            'idempotency_key' => 'native-email-reply',
        ])
        ->assertRedirect();

    $reply = ConversationMessage::query()
        ->where('conversation_id', $conversation->id)
        ->where('direction', OperationalCommunicationDirection::Outbound)
        ->sole();

    expect($reply->metadata['subject'])->toBe('Re: Pickup time')
        ->and($reply->metadata['in_reply_to'])->toBe('<prev@vendor.test>')
        ->and($reply->metadata['references'])->toContain('<prev@vendor.test>');

    $email = $this->sent[0];
    expect($email->getHeaders()->get('In-Reply-To')?->getBodyAsString())->toBe('<prev@vendor.test>')
        ->and($email->getHeaders()->get('References')?->getBodyAsString())->toContain('<root@vendor.test>');
});

test('standalone inbox email send is idempotent for the same key', function (): void {
    nativeInboxMailOn($this->sent);
    $conversation = app(ConversationResolver::class)->forEmail('repeat@vendor.test');
    $payload = [
        'body' => 'Same reply',
        'idempotency_key' => 'native-email-repeat',
    ];

    $this->actingAs($this->advisor)
        ->post(route('operations.communications.conversations.email', $conversation), $payload)
        ->assertRedirect();
    $this->actingAs($this->advisor)
        ->post(route('operations.communications.conversations.email', $conversation), $payload)
        ->assertRedirect();

    expect(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBe(1)
        ->and($this->sent)->toHaveCount(1);
});

test('standalone inbox email reply requires a stable idempotency key', function (): void {
    nativeInboxMailOn($this->sent);
    $conversation = app(ConversationResolver::class)->forEmail('missing-key@vendor.test');

    $this->actingAs($this->advisor)
        ->from(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]))
        ->post(route('operations.communications.conversations.email', $conversation), [
            'body' => 'No key.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('idempotency_key');

    expect(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBe(0)
        ->and($this->sent)->toHaveCount(0);
});

test('standalone inbox email composer shows subject and send when mail is configured', function (): void {
    nativeInboxMailOn($this->sent);
    $conversation = app(ConversationResolver::class)->forEmail('composer@vendor.test');

    $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Send Email')
        ->assertSee('name="subject"', false)
        ->assertSee('composer@vendor.test');
});
