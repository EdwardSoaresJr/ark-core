<?php

use App\Ark\Operations\Communications\CallableCommunicationProvider;
use App\Ark\Operations\Communications\CommunicationChannelRegistry;
use App\Ark\Operations\Communications\CommunicationsDeliveryResolver;
use App\Ark\Operations\Communications\ConversationEmailReplySender;
use App\Ark\Operations\Communications\CoreCommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\OutboundSmsResult;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Messaging\SendOutboundMessageAction;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\Contracts\TelephonyProvider;
use App\Ark\Operations\Telephony\IncomingCallPayload;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    config()->set('services.ark_platform.communications_authority', false);
    config()->set('services.ark_platform.communications_send', false);
});

test('a registered sms provider without a transport does not advertise send readiness', function (): void {
    app()->instance(OutboundSmsTransport::class, new class implements OutboundSmsTransport
    {
        public function isConfigured(): bool
        {
            return false;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            throw new RuntimeException('The unbound transport must not send.');
        }
    });

    app(CommunicationChannelRegistry::class)->registerProvider(new CallableCommunicationProvider(
        'alternate_sms',
        'sms',
        managed: false,
        configured: fn (): bool => true,
    ));

    expect(app(CommunicationChannelRegistry::class)->channelConfigured('sms'))->toBeFalse()
        ->and(CoreCommunicationsWorkspaceSignals::messagingReady())->toBeFalse()
        ->and(app(CommunicationsDeliveryResolver::class)->selectedProvider('sms'))->toBeNull();
});

test('an alternate sms provider sends through the application service and appears in the inbox', function (): void {
    $transport = new class implements OutboundSmsTransport
    {
        /** @var list<array{to: string, body: string, key: string}> */
        public array $sends = [];

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            $key = '';
            foreach ($context as $item) {
                if (($item['type'] ?? '') === 'idempotency_key') {
                    $key = (string) $item['id'];
                }
            }
            $this->sends[] = ['to' => $toPhone, 'body' => $body, 'key' => $key];

            return new OutboundSmsResult('SMalt'.str_pad((string) count($this->sends), 29, '0', STR_PAD_LEFT), 'accepted');
        }
    };

    app()->instance(OutboundSmsTransport::class, new class implements OutboundSmsTransport
    {
        public function isConfigured(): bool
        {
            return false;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): OutboundSmsResult
        {
            throw new RuntimeException('The default transport must not send.');
        }
    });

    $registry = app(CommunicationChannelRegistry::class);
    $registry->registerProvider(new CallableCommunicationProvider(
        'alternate_sms',
        'sms',
        managed: false,
        configured: fn (): bool => true,
    ), $transport);

    $customer = Customer::query()->create([
        'first_name' => 'Alt',
        'last_name' => 'Sms',
        'phone' => '7195554411',
    ]);

    $result = app(SendOutboundMessageAction::class)->execute(
        customer: $customer,
        actor: $this->advisor,
        body: 'Alternate provider text.',
        idempotencyKey: 'alt-sms-1',
    );

    $message = $result['message'];
    expect(app(CommunicationsDeliveryResolver::class)->selectedProvider('sms')?->id())->toBe('alternate_sms')
        ->and($transport->sends)->toHaveCount(1)
        ->and($transport->sends[0]['body'])->toBe('Alternate provider text.')
        ->and($transport->sends[0]['key'])->toBe('alt-sms-1')
        ->and($message)->toBeInstanceOf(ConversationMessage::class)
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Sms)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Outbound)
        ->and($message->body)->toBe('Alternate provider text.')
        ->and($message->metadata['twilio_message_sid'])->toBe($result['provider_message_sid']);

    app(\App\Ark\Operations\Messaging\RecordCustomerSmsDeliveryStatusAction::class)
        ->execute($customer->fresh(), $result['provider_message_sid'], 'delivered');

    expect($customer->fresh()->last_sms_delivery_status)->toBe('delivered');

    $conversation = Conversation::query()->find($message->conversation_id);
    $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('Alternate provider text.');
});

test('an alternate email provider sends through the normal reply path and keeps inbox presentation', function (): void {
    $sender = new class implements ConversationEmailReplySender
    {
        /** @var list<array<string, mixed>> */
        public array $sends = [];

        public function available(): bool
        {
            return true;
        }

        public function send(
            Conversation $conversation,
            User $actor,
            string $body,
            ?string $subject = null,
            array $cc = [],
            array $bcc = [],
            array $attachments = [],
            ?string $idempotencyKey = null,
        ): ConversationMessage {
            $this->sends[] = compact('subject', 'cc', 'bcc', 'attachments', 'idempotencyKey', 'body');
            $names = array_map(
                fn (UploadedFile $file): string => $file->getClientOriginalName(),
                array_values(array_filter($attachments, fn ($file): bool => $file instanceof UploadedFile)),
            );

            $message = app(\App\Ark\Operations\Conversations\ConversationRecorder::class)->record(
                $conversation,
                app(\App\Ark\Operations\Conversations\ConversationParticipantResolver::class)->advisor($conversation, $actor),
                OperationalCommunicationChannel::Email,
                OperationalCommunicationDirection::Outbound,
                $body,
                metadata: [
                    'subject' => $subject,
                    'to' => [$conversation->contact_address],
                    'cc' => $cc,
                    'bcc' => $bcc,
                    'message_id' => '<alt-email-1@example.test>',
                    'email_message_id' => '<alt-email-1@example.test>',
                    'in_reply_to' => '<prior@example.test>',
                    'delivery' => 'accepted',
                    'delivery_status' => 'accepted',
                    'attachments' => $names,
                    'idempotency_key' => $idempotencyKey,
                ],
            );

            foreach ($attachments as $index => $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                $path = 'conversations/email/outbound/'.$message->id.'/'.$index.'-'.$file->getClientOriginalName();
                \Illuminate\Support\Facades\Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath() ?: $file->getPathname()));
                \App\Ark\Operations\Conversations\ConversationMessageAttachment::query()->create([
                    'conversation_message_id' => $message->id,
                    'content_type' => (string) ($file->getMimeType() ?: 'application/pdf'),
                    'storage_path' => $path,
                    'byte_size' => (int) $file->getSize(),
                ]);
            }

            return $message;
        }
    };

    app(CommunicationChannelRegistry::class)->registerProvider(new CallableCommunicationProvider(
        'alternate_mail',
        'email',
        managed: false,
        configured: fn (): bool => true,
    ), $sender);

    $conversation = app(ConversationResolver::class)->forEmail('claims@vendor.test');
    app(\App\Ark\Operations\Conversations\ConversationRecorder::class)->record(
        $conversation,
        app(\App\Ark\Operations\Conversations\ConversationParticipantResolver::class)->customer($conversation, null, displayName: 'Vendor'),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'Please reply.',
        metadata: ['subject' => 'Claim', 'message_id' => '<prior@example.test>', 'email_message_id' => '<prior@example.test>'],
    );

    $file = UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf');

    $this->actingAs($this->advisor)
        ->post(route('operations.communications.conversations.email', $conversation), [
            'subject' => 'Re: Claim',
            'body' => 'Invoice attached.',
            'cc' => 'desk@vendor.test',
            'bcc' => 'archive@shop.test',
            'idempotency_key' => 'alt-email-1',
            'attachments' => [$file],
        ])
        ->assertRedirect();

    $outbound = ConversationMessage::query()
        ->where('conversation_id', $conversation->id)
        ->where('direction', OperationalCommunicationDirection::Outbound)
        ->sole();

    expect(app(CommunicationsDeliveryResolver::class)->selectedProvider('email')?->id())->toBe('alternate_mail')
        ->and($sender->sends)->toHaveCount(1)
        ->and($sender->sends[0]['subject'])->toBe('Re: Claim')
        ->and($sender->sends[0]['cc'])->toBe(['desk@vendor.test'])
        ->and($sender->sends[0]['bcc'])->toBe(['archive@shop.test'])
        ->and($outbound->body)->toBe('Invoice attached.')
        ->and($outbound->metadata['subject'])->toBe('Re: Claim')
        ->and($outbound->metadata['to'])->toBe(['claims@vendor.test'])
        ->and($outbound->metadata['cc'])->toBe(['desk@vendor.test'])
        ->and($outbound->metadata['bcc'])->toBe(['archive@shop.test'])
        ->and($outbound->metadata['in_reply_to'])->toBe('<prior@example.test>')
        ->and($outbound->metadata['delivery_status'])->toBe('accepted')
        ->and($outbound->metadata['attachments'])->toBe(['invoice.pdf'])
        ->and($outbound->attachments()->count())->toBe(1)
        ->and($outbound->attachments()->value('storage_path'))->not->toBeNull();

    $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('Invoice attached.');
});

test('an alternate voice provider is selected and handles the supported call lifecycle', function (): void {
    $provider = new class implements TelephonyProvider
    {
        public function type(): TelephonyProviderType
        {
            return TelephonyProviderType::Fake;
        }

        public function parseIncomingVoiceRequest(Request $request): IncomingCallPayload
        {
            return new IncomingCallPayload(
                provider: TelephonyProviderType::Fake,
                providerCallSid: (string) $request->input('CallSid'),
                fromNumber: (string) $request->input('From'),
                toNumber: (string) $request->input('To'),
                normalizedFrom: '7195557788',
                normalizedTo: '7195550100',
                status: CallSessionStatus::Ringing,
                rawPayload: $request->all(),
                direction: CallSessionDirection::Inbound,
            );
        }

        public function buildIncomingVoiceResponse(IncomingCallPayload $payload): string
        {
            return '<Response><Say>Alternate voice</Say></Response>';
        }
    };

    app()->instance(TelephonyProvider::class, new App\Ark\Operations\Telephony\Providers\NotConfiguredTelephonyProvider);

    app(CommunicationChannelRegistry::class)->registerProvider(new CallableCommunicationProvider(
        'alternate_voice',
        'phone',
        managed: false,
        configured: fn (): bool => true,
    ), $provider);

    $resolved = app(CommunicationsDeliveryResolver::class)->telephony();
    $payload = $resolved->parseIncomingVoiceRequest(Request::create('/voice', 'POST', [
        'CallSid' => 'CAalternate0001',
        'From' => '+17195557788',
        'To' => '+17195550100',
    ]));
    $result = app(\App\Ark\Operations\Telephony\ProcessIncomingCallAction::class)->execute($payload);

    expect(app(CommunicationsDeliveryResolver::class)->selectedProvider('phone')?->id())->toBe('alternate_voice')
        ->and(app(CommunicationsDeliveryResolver::class)->voiceReady())->toBeTrue()
        ->and($resolved)->toBe($provider)
        ->and($payload->providerCallSid)->toBe('CAalternate0001')
        ->and($resolved->buildIncomingVoiceResponse($payload))->toContain('Alternate voice')
        ->and($result['created'])->toBeTrue()
        ->and($result['session']->provider_call_sid)->toBe('CAalternate0001');

    $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'call' => $result['session']->id]))
        ->assertOk()
        ->assertSee('(719) 555-7788');
});
