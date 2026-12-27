<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\ConversationSmsIntelligenceSliceTouch;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Correspondence\DirectoryInboundAssociation;
use App\Ark\Operations\Leads\RecordLeadFirstContactAction;
use App\Ark\Operations\Messaging\Messenger\MessengerContactAddress;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Support\Carbon;

class ConversationRecorder
{
    public function __construct(
        private readonly ConversationResolver $resolver,
        private readonly ConversationLinker $linker,
        private readonly ConversationParticipantResolver $participants,
        private readonly ConversationPosture $posture,
        private readonly ConversationCollaborationAudit $audit,
        private readonly ConversationMentionService $mentions,
    ) {}

    public function record(
        Conversation $conversation,
        ConversationParticipant $participant,
        OperationalCommunicationChannel $channel,
        OperationalCommunicationDirection $direction,
        string $body,
        ?Carbon $occurredAt = null,
        ?array $metadata = null,
        bool $keepBodyAsReceived = false,
        bool $applyPosture = true,
    ): ConversationMessage {
        $message = ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'channel' => $channel,
            'direction' => $direction,
            'body' => $keepBodyAsReceived ? $body : trim($body),
            'occurred_at' => $occurredAt ?? now(),
            'metadata' => $metadata,
        ]);

        app(ConversationCommunicationActivity::class)->touch(
            $conversation,
            $message->occurred_at,
        );

        if ($applyPosture) {
            $this->applyPosture($conversation, $channel, $direction, $participant, $metadata);
        }

        if ($direction === OperationalCommunicationDirection::Inbound) {
            app(DirectoryInboundAssociation::class)->associate($conversation);
        }

        if ($channel === OperationalCommunicationChannel::Sms) {
            app(ConversationSmsIntelligenceSliceTouch::class)->touchFromMessage($message);
        }

        if ($direction === OperationalCommunicationDirection::Outbound) {
            $actorId = $metadata['actor_user_id'] ?? $participant->user_id;

            if ($actorId !== null) {
                $actor = User::query()->find($actorId);

                if ($actor instanceof User) {
                    app(RecordLeadFirstContactAction::class)->execute($message, $actor);
                }
            }
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function applyPosture(
        Conversation $conversation,
        OperationalCommunicationChannel $channel,
        OperationalCommunicationDirection $direction,
        ConversationParticipant $participant,
        ?array $metadata,
    ): void {
        $metadata ??= [];

        // Website portal inbound participates in Turn precedence (phone Thread via forCustomer).
        if ($channel === OperationalCommunicationChannel::Website
            && $direction === OperationalCommunicationDirection::Inbound) {
            app(SyncConversationTurnAction::class)->execute($conversation->fresh());

            return;
        }

        if (! in_array($channel, [
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationChannel::Messenger,
            OperationalCommunicationChannel::Email,
        ], true)) {
            return;
        }

        if (($metadata['website_lead'] ?? false) === true) {
            app(SyncConversationTurnAction::class)->execute($conversation->fresh());

            return;
        }

        if ($direction === OperationalCommunicationDirection::Inbound) {
            $this->posture->recordInbound($conversation->fresh());

            return;
        }

        $actorId = $metadata['actor_user_id'] ?? $participant->user_id;

        if ($actorId === null) {
            return;
        }

        $actor = User::query()->find($actorId);

        if ($actor instanceof User) {
            $this->posture->recordOutbound($conversation->fresh(), $actor);
        }
    }

    public function recordRepairOrderEmail(
        RepairOrder $repairOrder,
        User $actor,
        string $recipientEmail,
        string $body,
        OperationalCommunicationChannel $channel = OperationalCommunicationChannel::Email,
        array $metadata = [],
    ): ConversationMessage {
        $repairOrder->loadMissing(['customer', 'vehicle']);

        // The thread is the recipient's. It concerns the repair order either way, but only the customer's own
        // address makes it the customer's: a warranty company or vendor never becomes the customer's contact.
        $recipient = strtolower(trim($recipientEmail));
        $conversation = $this->resolver->forEmail($recipient);
        $opened = $conversation->wasRecentlyCreated;

        if ($repairOrder->customer !== null && $conversation->isWithCustomer($repairOrder->customer)) {
            $this->linker->linkRepairOrderContext($conversation, $repairOrder);
        } else {
            $this->linker->link($conversation, $repairOrder);

            if ($repairOrder->vehicle !== null) {
                $this->linker->link($conversation, $repairOrder->vehicle);
            }

            $this->participants->customer($conversation, null, $recipient);
        }

        $participant = $this->participants->system($conversation, displayName: 'Shop');

        $message = $this->record(
            $conversation,
            $participant,
            $channel,
            OperationalCommunicationDirection::Outbound,
            $body,
            metadata: array_filter(array_merge([
                'actor_user_id' => $actor->id,
                'repair_order_id' => $repairOrder->id,
                'recipient_email' => $recipient,
            ], $metadata), fn (mixed $value): bool => $value !== null && $value !== []),
            applyPosture: false,
        );
        $this->fileDocumentSend($conversation, $opened);

        return $message;
    }

    public function recordAdvisorLog(
        RepairOrder $repairOrder,
        ?User $actor,
        OperationalCommunicationChannel $channel,
        OperationalCommunicationDirection $direction,
        string $body,
        array $metadata = [],
    ): ConversationMessage {
        $repairOrder->loadMissing('customer');

        $conversation = $this->resolver->forCustomer($repairOrder->customer);
        $this->linker->linkRepairOrderContext($conversation, $repairOrder);

        // A log about a warranty company, adjuster, or supplier is not the customer speaking. Record it as a
        // shop-side entry so it never reads as the customer's own message or starts a lead first-contact clock.
        $thirdParty = ($metadata['third_party'] ?? false) === true;

        $participant = match (true) {
            $thirdParty => $this->participants->system($conversation, displayName: $actor?->name ?? 'Shop'),
            $direction === OperationalCommunicationDirection::Inbound => $this->participants->customer(
                $conversation,
                $repairOrder->customer,
            ),
            $actor !== null => $this->participants->advisor($conversation, $actor),
            default => $this->participants->system($conversation, displayName: 'Shop'),
        };

        return $this->record(
            $conversation,
            $participant,
            $channel,
            $direction,
            $body,
            metadata: $metadata === [] ? null : $metadata,
        );
    }

    /**
     * @param  list<array{url: string, content_type: string, provider_media_sid: ?string}>  $media
     */
    /**
     * @param  list<array{url: string, content_type?: string|null}>  $media
     * @param  array<string, mixed>  $metadata
     */
    public function recordInboundSms(
        string $normalizedPhone,
        string $body,
        string $providerMessageSid,
        ?Customer $customer = null,
        array $media = [],
        ?string $toNumber = null,
        array $metadata = [],
    ): ConversationMessage {
        $conversation = $customer instanceof Customer
            ? $this->resolver->forCustomer($customer)
            : $this->resolver->forContactKey(ConversationContactSurface::Phone, $normalizedPhone);

        if ($customer) {
            $this->linker->link($conversation, $customer);
        }

        $participant = $this->participants->customer(
            $conversation,
            $customer,
            displayName: $customer?->name,
        );

        $messageBody = trim($body) === '' ? '' : $body;

        if ($messageBody === '' && $media !== []) {
            $messageBody = '(attachment)';
        }

        $repairOrderId = isset($metadata['repair_order_id']) ? (int) $metadata['repair_order_id'] : null;
        if ($repairOrderId) {
            $repairOrder = RepairOrder::query()->with(['customer', 'vehicle'])->find($repairOrderId);
            if ($repairOrder instanceof RepairOrder) {
                $this->linker->linkRepairOrderContext($conversation, $repairOrder);
            }
        }

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            $messageBody,
            metadata: array_filter(array_merge([
                'provider_message_id' => $providerMessageSid,
                'twilio_message_sid' => $providerMessageSid,
                'to_number' => $toNumber,
                'media_count' => $media !== [] ? count($media) : null,
            ], $metadata), fn (mixed $value): bool => $value !== null && $value !== []),
            keepBodyAsReceived: true,
        );
    }

    public function recordInboundMessenger(
        string $psid,
        string $body,
        string $providerMessageId,
        ?Customer $customer = null,
        ?string $displayName = null,
        ?int $mediaCount = null,
        ?string $pageId = null,
    ): ConversationMessage {
        $contactKey = $this->messengerContactKey($psid, $pageId, $customer);

        $conversation = $customer instanceof Customer
            ? $this->resolver->forCustomer($customer)
            : $this->resolver->forContactKey(ConversationContactSurface::Messenger, $contactKey);

        if ($customer) {
            $this->linker->link($conversation, $customer);
        }

        $participant = $this->participants->customer(
            $conversation,
            $customer,
            displayName: $displayName ?: ($customer?->name ?: 'Messenger user'),
        );

        $messageBody = trim($body);

        if ($messageBody === '' && ($mediaCount ?? 0) > 0) {
            $messageBody = '(attachment)';
        }

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Messenger,
            OperationalCommunicationDirection::Inbound,
            $messageBody,
            metadata: array_filter([
                'provider_message_id' => $providerMessageId,
                'meta_message_id' => $providerMessageId,
                'media_count' => $mediaCount,
                'page_id' => filled($pageId) ? trim($pageId) : null,
                'psid' => trim($psid),
                'messenger_contact' => $contactKey,
            ]),
        );
    }

    public function recordOutboundMessenger(
        Customer $customer,
        User $actor,
        string $body,
        string $providerMessageId,
        ?RepairOrder $repairOrder = null,
        array $metadata = [],
    ): ConversationMessage {
        $psid = trim((string) $customer->messenger_psid);

        abort_if($psid === '', 422, 'Customer does not have a linked Messenger profile.');

        $pageId = filled($metadata['page_id'] ?? null)
            ? trim((string) $metadata['page_id'])
            : trim((string) ($customer->messenger_page_id ?? ''));
        $contactKey = $this->messengerContactKey($psid, $pageId !== '' ? $pageId : null, $customer);

        $conversation = $this->resolver->forContactKey(ConversationContactSurface::Messenger, $contactKey);
        $this->linker->link($conversation, $customer);

        if ($repairOrder) {
            $this->linker->linkRepairOrderContext($conversation, $repairOrder);
        }

        $participant = $this->participants->advisor($conversation, $actor);

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Messenger,
            OperationalCommunicationDirection::Outbound,
            trim($body),
            metadata: array_filter(array_merge([
                'provider_message_id' => $providerMessageId,
                'meta_message_id' => $providerMessageId,
                'actor_user_id' => $actor->id,
                'repair_order_id' => $repairOrder?->id,
            ], $metadata)),
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordOutboundSmsToConversation(
        Conversation $conversation,
        User $actor,
        string $body,
        string $providerMessageSid,
        ?RepairOrder $repairOrder = null,
        array $metadata = [],
        bool $applyPosture = true,
    ): ConversationMessage {
        abort_unless(
            in_array($conversation->contact_surface, [
                ConversationContactSurface::Phone,
                ConversationContactSurface::Customer,
            ], true),
            422,
            'Only phone or customer conversations can receive SMS replies.',
        );

        $participant = $this->participants->advisor($conversation, $actor);

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Outbound,
            trim($body),
            metadata: array_filter(array_merge([
                'twilio_message_sid' => filled($providerMessageSid) ? $providerMessageSid : null,
                'actor_user_id' => $actor->id,
                'repair_order_id' => $repairOrder?->id,
            ], $metadata), fn (mixed $value): bool => $value !== null && $value !== []),
            applyPosture: $applyPosture,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordSystemOutboundSms(
        Conversation $conversation,
        string $body,
        string $providerMessageSid,
        array $metadata = [],
    ): ConversationMessage {
        abort_unless(
            in_array($conversation->contact_surface, [
                ConversationContactSurface::Phone,
                ConversationContactSurface::Customer,
            ], true),
            422,
            'Only phone or customer conversations can receive SMS replies.',
        );

        $participant = $this->participants->system($conversation, displayName: 'Shop');

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Outbound,
            trim($body),
            metadata: array_filter(array_merge([
                'twilio_message_sid' => filled($providerMessageSid) ? $providerMessageSid : null,
            ], $metadata)),
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordSystemEmail(
        Conversation $conversation,
        string $recipientEmail,
        string $body,
        array $metadata = [],
    ): ConversationMessage {
        $participant = $this->participants->system($conversation, displayName: 'Shop');

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Email,
            OperationalCommunicationDirection::Outbound,
            trim($body),
            metadata: array_filter(array_merge([
                'recipient_email' => $recipientEmail,
            ], $metadata)),
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordOutboundSms(
        Customer $customer,
        User $actor,
        string $body,
        string $providerMessageSid,
        ?RepairOrder $repairOrder = null,
        array $metadata = [],
        bool $applyPosture = true,
    ): ConversationMessage {
        $conversation = $this->resolver->forCustomer($customer);

        if ($repairOrder) {
            $this->linker->linkRepairOrderContext($conversation, $repairOrder);
        } else {
            $this->linker->link($conversation, $customer);
        }

        $participant = $this->participants->advisor($conversation, $actor);

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Outbound,
            trim($body),
            metadata: array_filter(array_merge([
                'twilio_message_sid' => filled($providerMessageSid) ? $providerMessageSid : null,
                'actor_user_id' => $actor->id,
                'repair_order_id' => $repairOrder?->id,
            ], $metadata), fn (mixed $value): bool => $value !== null && $value !== []),
            applyPosture: $applyPosture,
        );
    }

    public function recordPortalEstimateView(RepairOrder $repairOrder, string $body): ConversationMessage
    {
        $repairOrder->loadMissing('customer');

        $conversation = $this->resolver->forCustomer($repairOrder->customer);
        $this->linker->linkRepairOrderContext($conversation, $repairOrder);

        $participant = $this->participants->customer(
            $conversation,
            $repairOrder->customer,
        );

        $message = $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Website,
            OperationalCommunicationDirection::Inbound,
            $body,
            metadata: [
                'repair_order_id' => $repairOrder->id,
                'portal_estimate_view' => true,
            ],
        );
        $this->leaveShopHistoryWaiting($conversation);

        return $message;
    }

    /**
     * A document send is history, not work. A thread the send opened is filed as resolved, so it neither waits nor
     * asks for attention; a thread that already existed keeps its posture. A reply reopens the thread as usual, and
     * staff can still set a follow-up on it.
     */
    public function fileDocumentSend(Conversation $conversation, bool $opened): void
    {
        if (! $opened) {
            return;
        }

        $conversation->forceFill([
            'status' => ConversationStatus::Resolved,
            'waiting_on' => ConversationWaitingOn::Customer,
            'resolved_at' => now(),
            'follow_up_due_at' => null,
            'posture_changed_at' => now(),
        ])->save();
    }

    /**
     * An estimate, invoice, review request, or portal open is shop history.
     * It does not clear a real customer question, and it does not create one.
     */
    private function leaveShopHistoryWaiting(Conversation $conversation): void
    {
        $fresh = $conversation->fresh();
        if (! $fresh instanceof Conversation || $fresh->status === ConversationStatus::Resolved) {
            return;
        }

        if ($fresh->waiting_on === ConversationWaitingOn::Customer) {
            return;
        }

        if (app(ConversationTurnPrecedence::class)->newestUnresolvedInboundOccurredAt($fresh) !== null) {
            return;
        }

        $this->posture->waitOnCustomer($fresh);
    }

    public function recordWebsiteLead(
        ?User $actor,
        string $body,
        ?string $phone = null,
        ?string $callbackName = null,
        ?string $referralSource = null,
    ): ConversationMessage {
        $conversation = $this->resolver->forWebsiteLead($phone);

        $displayName = filled($callbackName)
            ? trim((string) $callbackName)
            : 'Website visitor';

        $participant = $this->participants->customer(
            $conversation,
            displayName: $displayName,
        );

        $message = $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Website,
            OperationalCommunicationDirection::Inbound,
            $body,
            metadata: array_filter([
                'website_lead' => true,
                'referral_source' => $referralSource,
                'created_by_user_id' => $actor?->id,
            ]),
        );

        $this->posture->recordInbound($conversation->fresh());

        return $message;
    }

    /**
     * @param  array<int, mixed>  $mentionedUserIds  Staff to @mention; narrowed to active staff who can collaborate.
     * @param  int|null  $repairOrderId  When set (RO Team composer), tags the note for RO timeline attribution.
     */
    public function recordInternalNote(
        Conversation $conversation,
        User $actor,
        string $body,
        array $mentionedUserIds = [],
        ?int $repairOrderId = null,
    ): ConversationMessage {
        $participant = $this->participants->advisor($conversation, $actor);
        $mentioned = $this->mentions->resolveMentionedUsers($actor, $mentionedUserIds);

        $message = $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Internal,
            OperationalCommunicationDirection::Internal,
            trim($body),
            metadata: array_filter([
                'actor_user_id' => $actor->id,
                'advisor_note' => true,
                'repair_order_id' => $repairOrderId !== null && $repairOrderId > 0 ? $repairOrderId : null,
                'mentions' => $mentioned->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                ])->all(),
            ]),
        );

        $this->audit->record($conversation, 'internal_note', $actor, $message);
        $this->mentions->recordForNote($conversation, $message, $actor, $mentioned);

        return $message;
    }

    public function recordCallNote(Conversation $conversation, User $actor, string $body, int $callSessionId): ConversationMessage
    {
        $participant = $this->participants->advisor($conversation, $actor);

        return $this->record(
            $conversation,
            $participant,
            OperationalCommunicationChannel::Phone,
            OperationalCommunicationDirection::Internal,
            trim($body),
            metadata: [
                'actor_user_id' => $actor->id,
                'call_session_id' => $callSessionId,
                'call_note' => true,
            ],
        );
    }

    private function messengerContactKey(string $psid, ?string $pageId, ?Customer $customer = null): string
    {
        $page = filled($pageId)
            ? trim((string) $pageId)
            : trim((string) ($customer?->messenger_page_id ?? ''));

        $address = MessengerContactAddress::fromParts($page, $psid);
        if ($address instanceof MessengerContactAddress) {
            return $address->encoded();
        }

        return trim($psid);
    }
}
