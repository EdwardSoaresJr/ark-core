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
        string $evidence = '',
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

        if ($actor === null) {
            throw new RuntimeException('Recovery requires an identifiable operator.');
        }

        if (trim($evidence) === '' || trim($reason) === '') {
            throw new RuntimeException('Recovery requires recorded evidence and a reason.');
        }

        if (! $classified['releasable']) {
            return $result;
        }

        $repairOrder = RepairOrder::query()->findOrFail($attempt->repair_order_id);

        $this->reservation->transaction(function () use ($repairOrder, $attempt, $actor, $reason, $evidence, &$result): void {
            $this->reservation->lock($repairOrder);
            $fresh = PaymentGatewayAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $classified = $this->classifier->classify($fresh);
            if (! $classified['releasable']) {
                throw new RuntimeException($classified['reason']);
            }

            $previous = $fresh->status->value;
            $updated = PaymentGatewayAttempt::query()
                ->whereKey($fresh->id)
                ->where('status', PaymentGatewayAttemptStatus::Pending)
                ->where('submission_state', 'initiated')
                ->whereNull('submitted_at')
                ->whereNull('square_payment_id')
                ->whereNull('square_checkout_id')
                ->update([
                    'status' => PaymentGatewayAttemptStatus::Canceled,
                    'failure_reason' => $reason,
                    'completed_at' => now(),
                    'recovered_by' => $actor->id,
                    'recovered_at' => now(),
                    'recovery_reason' => $reason,
                    'recovery_evidence' => $evidence,
                    'recovery_previous_status' => $previous,
                    'recovery_resulting_status' => PaymentGatewayAttemptStatus::Canceled->value,
                ]);

            if ($updated !== 1) {
                throw new RuntimeException('The attempt changed before recovery could release it.');
            }

            $result['released'] = true;
            $result['classification'] = PortalPaymentAttemptClassifier::Released;
            $result['reason'] = $reason;
        });

        return $result;
    }
}
