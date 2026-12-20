<?php

namespace App\Ark\Operations\Messaging;

use App\Ark\Operations\Communications\CommunicationsDeliveryResolver;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationMessageAttachment;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerSmsSendEligibility;
use App\Ark\Operations\Observations\CustomerRepliedObservationEmitter;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopIntegrationCredentials;
use App\Ark\Platform\Communications\CommunicationMessageContext;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class SendOutboundMessageAction
{
    public function __construct(
        private readonly CommunicationsDeliveryResolver $delivery,
        private readonly ConversationRecorder $recorder,
        private readonly ConversationLinker $linker,
        private readonly ConversationMessageBroadcaster $broadcaster,
        private readonly CustomerRepliedObservationEmitter $customerRepliedObservations,
        private readonly OutboundAttachmentStore $attachments,
        private readonly ShopIntegrationCredentials $credentials,
        private readonly ResolvePhoneSmsCapabilityAction $smsCapability,
        private readonly OutboundSmsLifecycle $lifecycle,
    ) {}

    /**
     * @param  list<UploadedFile>  $attachments
     * @param  list<array{type: string, id: string}>  $context
     * @param  array<string, mixed>  $metadata
     * @return array{message: ?ConversationMessage, provider_message_sid: string}
     */
    public function execute(
        Customer $customer,
        User $actor,
        string $body,
        ?RepairOrder $repairOrder = null,
        ?UploadedFile $attachment = null,
        ?Conversation $conversation = null,
        array $metadata = [],
        ?string $toPhone = null,
        array $attachments = [],
        array $context = [],
        ?string $idempotencyKey = null,
        bool $applyPosture = true,
    ): array {
        $transport = $this->delivery->smsTransport();
        if (! $transport->isConfigured()) {
            throw new RuntimeException('Outbound SMS is not configured.');
        }

        $destinationPhone = filled($toPhone) ? $toPhone : $customer->phone;
        $eligibility = CustomerSmsSendEligibility::for($customer, $this->credentials, $destinationPhone);

        if ($blockReason = $eligibility->blockReason()) {
            throw new RuntimeException($blockReason);
        }

        if (! filled($destinationPhone)) {
            throw new RuntimeException('Customer does not have a phone number on file.');
        }

        $this->smsCapability->assertCapableOrFail((string) $destinationPhone);

        $files = $this->files($attachment, $attachments);
        $storedAttachments = $files === [] ? [] : $this->attachments->storeMany($files);
        $advisorBody = trim($body);

        if ($advisorBody === '' && $storedAttachments === []) {
            throw new RuntimeException('Enter a message or attach a file.');
        }

        $mediaUrls = array_map(
            static fn (array $stored): string => (string) $stored['public_url'],
            $storedAttachments,
        );
        $messageBody = $advisorBody === '' ? '(attachment)' : $advisorBody;

        $context = CommunicationMessageContext::merge(
            $repairOrder instanceof RepairOrder ? CommunicationMessageContext::forRepairOrder($repairOrder) : [],
            $context,
        );
        $operationKey = $this->lifecycle->operationKey($idempotencyKey);
        $context = CommunicationMessageContext::merge($context, [[
            'type' => 'idempotency_key',
            'id' => $operationKey,
        ]]);

        $delivered = $this->lifecycle->deliver(
            idempotencyKey: $operationKey,
            recordPending: function () use ($customer, $actor, $messageBody, $repairOrder, $conversation, $metadata, $storedAttachments, $operationKey, $applyPosture): ConversationMessage {
                $message = $this->recordOutboundMessage(
                    customer: $customer,
                    actor: $actor,
                    body: $messageBody,
                    providerMessageSid: '',
                    repairOrder: $repairOrder,
                    conversation: $conversation,
                    metadata: array_merge($metadata, [
                        'idempotency_key' => $operationKey,
                        'delivery_status' => OutboundSmsLifecycle::PENDING,
                        'delivery' => OutboundSmsLifecycle::PENDING,
                    ]),
                    applyPosture: $applyPosture,
                );
                foreach ($storedAttachments as $storedAttachment) {
                    ConversationMessageAttachment::query()->create([
                        'conversation_message_id' => $message->id,
                        'content_type' => $storedAttachment['content_type'],
                        'storage_path' => $storedAttachment['storage_path'],
                        'byte_size' => $storedAttachment['byte_size'],
                    ]);
                }

                return $message;
            },
            send: fn (): OutboundSmsResult => $transport->send((string) $destinationPhone, $advisorBody, $mediaUrls, $context),
            afterAccepted: function (ConversationMessage $message) use ($customer, $destinationPhone, $actor, $storedAttachments): void {
                if (PhoneNumber::normalize($destinationPhone) === PhoneNumber::normalize($customer->phone)) {
                    $customer->forceFill([
                        'last_sms_delivery_status' => (string) ($message->metadata['delivery_status'] ?? 'queued'),
                    ])->save();
                }
                if ($storedAttachments !== []) {
                    $message->load('attachments');
                }
                $this->broadcaster->broadcast($message);
                $this->customerRepliedObservations->resolveAfterShopReply($message, $actor);
            },
        );

        if ($delivered['replayed']) {
            foreach ($storedAttachments as $storedAttachment) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete((string) $storedAttachment['storage_path']);
            }
        }

        return [
            'message' => $delivered['message'],
            'provider_message_sid' => $delivered['provider_message_sid'],
        ];
    }

    /**
     * @param  list<UploadedFile>  $attachments
     * @return list<UploadedFile>
     */
    private function files(?UploadedFile $attachment, array $attachments): array
    {
        $files = [];
        if ($attachment instanceof UploadedFile) {
            $files[] = $attachment;
        }

        foreach ($attachments as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordOutboundMessage(
        Customer $customer,
        User $actor,
        string $body,
        string $providerMessageSid,
        ?RepairOrder $repairOrder,
        ?Conversation $conversation,
        array $metadata = [],
        bool $applyPosture = true,
    ): ConversationMessage {
        if ($conversation !== null) {
            abort_unless(
                in_array($conversation->contact_surface, [
                    ConversationContactSurface::Phone,
                    ConversationContactSurface::Customer,
                ], true),
                422,
                'Only phone or customer conversations can receive SMS replies.',
            );

            $this->linker->link($conversation, $customer);

            if ($repairOrder !== null) {
                $this->linker->linkRepairOrderContext($conversation, $repairOrder);
            }

            return $this->recorder->recordOutboundSmsToConversation(
                conversation: $conversation,
                actor: $actor,
                body: $body,
                providerMessageSid: $providerMessageSid,
                repairOrder: $repairOrder,
                metadata: $metadata,
                applyPosture: $applyPosture,
            );
        }

        return $this->recorder->recordOutboundSms(
            customer: $customer,
            actor: $actor,
            body: $body,
            providerMessageSid: $providerMessageSid,
            repairOrder: $repairOrder,
            metadata: $metadata,
            applyPosture: $applyPosture,
        );
    }
}
