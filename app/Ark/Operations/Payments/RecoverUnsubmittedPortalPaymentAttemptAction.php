<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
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
    public function execute(
        PaymentGatewayAttempt $attempt,
        bool $execute,
        bool $confirmUnsubmitted = false,
        ?User $actor = null,
        string $reason = 'Released unsubmitted portal reservation after explicit recovery.',
    ): array {
        $classified = $this->classifier->classify($attempt);
        $result = [
            'attempt_id' => (int) $attempt->id,
            'repair_order_id' => (int) $attempt->repair_order_id,
            'amount_cents' => (int) $attempt->amount_cents,
            'classification' => $classified['classification'],
            'reason' => $classified['reason'],
            'released' => false,
        ];

        if (! $execute) {
            return $result;
        }

        if (! $classified['releasable'] && ! ($confirmUnsubmitted && $this->classifier->canReleaseWithConfirmation($attempt))) {
            return $result;
        }

        $repairOrder = RepairOrder::query()->findOrFail($attempt->repair_order_id);

        $this->reservation->transaction(function () use ($repairOrder, $attempt, $confirmUnsubmitted, $actor, $reason, &$result): void {
            $this->reservation->lock($repairOrder);
            $fresh = PaymentGatewayAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $classified = $this->classifier->classify($fresh);
            $allowed = $classified['releasable']
                || ($confirmUnsubmitted && $this->classifier->canReleaseWithConfirmation($fresh));
            if (! $allowed) {
                throw new RuntimeException($classified['reason']);
            }

            $previous = $fresh->status->value;
            $fresh->update([
                'status' => PaymentGatewayAttemptStatus::Canceled,
                'failure_reason' => $reason,
                'completed_at' => now(),
                'recovered_by' => $actor?->id,
                'recovered_at' => now(),
                'recovery_reason' => $reason,
                'recovery_previous_status' => $previous,
                'recovery_resulting_status' => PaymentGatewayAttemptStatus::Canceled->value,
            ]);
            $result['released'] = true;
            $result['classification'] = PortalPaymentAttemptClassifier::Released;
            $result['reason'] = $reason;
        });

        return $result;
    }
}
