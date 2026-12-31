<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\RepairOrders\RepairOrder;
use RuntimeException;

final class RecoverUnsubmittedPortalPaymentAttemptAction
{
    public function __construct(
        private readonly PortalPaymentAttemptClassifier $classifier,
        private readonly RepairOrderCollectionReservation $reservation,
    ) {}

    /**
     * @return array{attempt_id: int, repair_order_id: int, amount_cents: int, classification: string, reason: string, released: bool}
     */
    public function execute(PaymentGatewayAttempt $attempt, bool $execute): array
    {
        $classified = $this->classifier->classify($attempt);
        $result = [
            'attempt_id' => (int) $attempt->id,
            'repair_order_id' => (int) $attempt->repair_order_id,
            'amount_cents' => (int) $attempt->amount_cents,
            'classification' => $classified['classification'],
            'reason' => $classified['reason'],
            'released' => false,
        ];

        if (! $execute || ! $classified['releasable']) {
            return $result;
        }

        $repairOrder = RepairOrder::query()->findOrFail($attempt->repair_order_id);

        $this->reservation->transaction(function () use ($repairOrder, $attempt, &$result): void {
            $this->reservation->lock($repairOrder);
            $fresh = PaymentGatewayAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $classified = $this->classifier->classify($fresh);
            if (! $classified['releasable']) {
                throw new RuntimeException($classified['reason']);
            }

            $fresh->update([
                'status' => PaymentGatewayAttemptStatus::Canceled,
                'failure_reason' => 'Released unsubmitted portal reservation after explicit recovery.',
                'completed_at' => now(),
            ]);
            $result['released'] = true;
            $result['classification'] = PortalPaymentAttemptClassifier::Released;
            $result['reason'] = 'Released unsubmitted portal reservation after explicit recovery.';
        });

        return $result;
    }
}
