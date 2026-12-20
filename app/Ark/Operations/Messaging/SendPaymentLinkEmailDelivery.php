<?php

namespace App\Ark\Operations\Messaging;

use App\Ark\Operations\Communications\CommunicationEventRecorder;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\OperationalCommunicationType;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Mail\EmailIntent;
use App\Ark\Platform\Mail\ArkMailClient;
use App\Ark\Platform\Mail\ManagedMailGate;
use App\Models\User;
use RuntimeException;

final class SendPaymentLinkEmailDelivery
{
    public function __construct(
        private readonly PaymentPortalLinkContext $paymentLink,
        private readonly ConversationRecorder $conversations,
        private readonly CommunicationEventRecorder $communicationEvents,
        private readonly ArkMailClient $mail,
    ) {}

    public function send(RepairOrder $repairOrder, User $actor, string $recipientEmail): ConversationMessage
    {
        $context = $this->paymentLink->forRepairOrder($repairOrder);
        $settings = ShopSettings::current();
        $shopName = $settings->shop_name ?: config('app.name', 'ARK-SMS');
        if (! ManagedMailGate::platformSend()) {
            throw new RuntimeException("Email isn't configured yet.");
        }

        $repairOrder->loadMissing('vehicle');

        $this->sendViaPlatform($repairOrder, $recipientEmail, [
            'shop_name' => $shopName,
            'vehicle' => (string) ($repairOrder->vehicle?->display_name ?? 'vehicle'),
            'repair_order_number' => (string) $repairOrder->repair_order_id,
            'balance_due' => (string) $context['balance_due_display'],
            'pay_url' => (string) $context['url'],
        ], (string) $context['token']->token->id);

        $summary = 'Payment link emailed to '.$recipientEmail.'. Balance due '.$context['balance_due_display'].'.';

        $message = $this->conversations->recordRepairOrderEmail(
            $repairOrder,
            $actor,
            $recipientEmail,
            $summary,
        );

        $this->communicationEvents->record(
            $repairOrder,
            OperationalCommunicationType::InvoiceSent,
            OperationalCommunicationChannel::Email,
            OperationalCommunicationDirection::Outbound,
            $summary,
            actor: $actor,
            message: $message,
        );

        return $message;
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function sendViaPlatform(
        RepairOrder $repairOrder,
        string $recipientEmail,
        array $variables,
        string $tokenId,
    ): void {
        $result = $this->mail->sendTransactional(EmailIntent::payload(
            operation: 'payment_link.send',
            to: $recipientEmail,
            variables: $variables,
            idempotencyKey: 'payment-link-email:'.$tokenId,
            domainObjectType: 'repair_order',
            domainObjectId: (string) $repairOrder->id,
            metadata: [
                'repair_order_id' => $repairOrder->id,
            ],
        ));

        if (($result['ok'] ?? false) !== true) {
            throw new RuntimeException(
                is_string($result['message'] ?? null)
                    ? $result['message']
                    : 'Payment link email could not be sent.',
            );
        }
    }
}
