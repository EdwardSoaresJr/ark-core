<?php

namespace App\Ark\Operations\Messaging;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\MessengerCustomerResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\Messenger\MessengerContactAddress;
use App\Ark\Operations\Messaging\Messenger\MessengerResponseWindow;
use App\Ark\Operations\Messaging\Messenger\MessengerShopConnection;
use App\Ark\Operations\Messaging\Messenger\MetaMessengerMessageTag;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class SendOutboundMessengerAction
{
    public function __construct(
        private readonly \App\Ark\Operations\Communications\CommunicationsDeliveryResolver $delivery,
        private readonly ConversationRecorder $recorder,
        private readonly ConversationResolver $resolver,
        private readonly ConversationCanonical $canonical,
        private readonly MessengerResponseWindow $window,
        private readonly MessengerCustomerResolver $customers,
    ) {}

    /**
     * @return array{message: ConversationMessage, provider_message_id: string}
     */
    public function execute(
        Customer $customer,
        User $actor,
        string $body,
        ?RepairOrder $repairOrder = null,
        ?MetaMessengerMessageTag $messageTag = null,
        ?UploadedFile $attachment = null,
        ?string $idempotencyKey = null,
    ): array {
        $transport = $this->delivery->messengerTransport();
        if (! $transport->isConfigured()) {
            throw new RuntimeException('Messenger outbound is not configured.');
        }
        $idempotencyKey = trim((string) $idempotencyKey);
        if ($idempotencyKey === '') {
            throw new RuntimeException('Messenger send requires a stable idempotency key.');
        }

        $useHumanAgent = $messageTag instanceof MetaMessengerMessageTag && $messageTag->isHumanAgent();
        if ($messageTag instanceof MetaMessengerMessageTag) {
            // Policy tags are not a generic reopen. Human Agent stays gated for separate Meta approval.
            if (! $useHumanAgent || ! (bool) config('services.meta.messenger.human_agent_enabled', false)) {
                throw new RuntimeException('Messenger message tags are not available for ordinary replies.');
            }
        }

        $shop = MessengerShopConnection::current();
        $pageId = trim((string) ($shop->pageId() ?? $customer->messenger_page_id ?? ''));
        $psid = trim((string) ($customer->messenger_psid ?? ''));

        if ($pageId === '' || $psid === '') {
            throw new RuntimeException('Customer does not have a linked Messenger profile for this Page.');
        }

        if (filled($customer->messenger_page_id) && (string) $customer->messenger_page_id !== $pageId) {
            throw new RuntimeException('This Messenger profile belongs to a different Facebook Page. Connect that Page or link the customer again.');
        }

        $address = MessengerContactAddress::fromParts($pageId, $psid)
            ?? throw new RuntimeException('Customer does not have a linked Messenger profile for this Page.');

        $conversation = $this->resolver->forContactKey(ConversationContactSurface::Messenger, $address->encoded());
        $authority = $this->canonical->resolve($conversation);

        if ($useHumanAgent) {
            if (! $this->window->isHumanAgentOpen($authority)) {
                throw new RuntimeException('Human Agent replies are only allowed after the 24-hour window closes and within seven days of the customer’s last message.');
            }
        } elseif (! $this->window->isOpen($authority)) {
            throw new RuntimeException('The Messenger reply window is closed. The customer must message the Page again before you can reply.');
        }

        $mediaUrls = [];
        if ($attachment instanceof UploadedFile) {
            $stored = app(OutboundAttachmentStore::class)->store($attachment);
            $mediaUrls[] = $stored['public_url'];
        }

        $idempotency = 'messenger:'.$customer->id.':'.$idempotencyKey;
        $context = [
            ['type' => 'idempotency_key', 'id' => $idempotency],
            ['type' => 'customer_id', 'id' => (string) $customer->id],
            ['type' => 'conversation_id', 'id' => (string) $authority->id],
        ];

        $delivered = app(OutboundMessengerLifecycle::class)->deliver(
            idempotencyKey: $idempotency,
            recordPending: fn () => $this->recorder->recordOutboundMessenger(
                $customer,
                $actor,
                $body,
                '',
                $repairOrder,
                [
                    'page_id' => $address->pageId,
                    'psid' => $address->psid,
                    'messenger_contact' => $address->encoded(),
                    'idempotency_key' => $idempotency,
                    'delivery_status' => OutboundMessengerLifecycle::PENDING,
                    'delivery' => OutboundMessengerLifecycle::PENDING,
                ],
            ),
            send: fn (): OutboundMessengerResult => $transport->send(
                $address->pageId,
                $address->psid,
                $body,
                $mediaUrls,
                $context,
            ),
            afterAccepted: function (): void {},
        );

        return [
            'message' => $delivered['message'],
            'provider_message_id' => $delivered['provider_message_id'],
        ];
    }
}
