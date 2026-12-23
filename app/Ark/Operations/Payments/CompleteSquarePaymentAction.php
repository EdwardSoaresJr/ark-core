<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordRepairOrderCustomerPaymentReceiptAction;
use App\Ark\Operations\Portal\PortalCustomerActivityBroadcaster;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CompleteSquarePaymentAction
{
    public function __construct(
        private readonly RecordRepairOrderCustomerPaymentReceiptAction $repairOrderReceipts,
        private readonly PortalCustomerActivityBroadcaster $portalInterrupts,
    ) {}

    public function execute(
        PaymentGatewayAttempt $attempt,
        string $squarePaymentId,
        int $amountCents,
        ?int $processingFeeCents = null,
        ?User $actor = null,
        ?Carbon $recordedAt = null,
        ?string $provider = null,
        array $providerRefs = [],
    ): PaymentGatewayAttempt {
        if ($attempt->status === PaymentGatewayAttemptStatus::Completed) {
            return $attempt;
        }

        if ($attempt->status->isTerminal() && $attempt->status !== PaymentGatewayAttemptStatus::Completed) {
            throw new RuntimeException('This Square payment attempt is no longer collectible.');
        }

        if ($amountCents !== $attempt->amount_cents) {
            throw new RuntimeException('Square payment amount does not match the initiated attempt.');
        }

        return DB::transaction(function () use ($attempt, $squarePaymentId, $amountCents, $processingFeeCents, $actor, $recordedAt, $provider, $providerRefs): PaymentGatewayAttempt {
            $attempt = PaymentGatewayAttempt::query()
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($attempt->status === PaymentGatewayAttemptStatus::Completed) {
                return $attempt;
            }

            $repairOrder = $attempt->repairOrder()->firstOrFail();
            $reference = $attempt->gateway === PaymentGateway::Managed
                ? sprintf('Card %s', $squarePaymentId)
                : sprintf('Square %s', $squarePaymentId);

            $intentKey = filled($attempt->public_id)
                ? (string) $attempt->public_id
                : (string) $attempt->idempotency_key;

            $settled = $this->repairOrderReceipts->execute(
                $repairOrder,
                $amountCents,
                PaymentMethod::Card,
                $intentKey,
                'payment',
                $actor ?? $attempt->initiatedBy,
                $reference,
                $recordedAt,
                invoiceId: $attempt->financial_document_id !== null
                    ? (int) $attempt->financial_document_id
                    : null,
            );

            $attempt->forceFill([
                'square_payment_id' => $squarePaymentId,
                'status' => PaymentGatewayAttemptStatus::Completed,
                'processing_fee_cents' => $processingFeeCents,
                'ledger_entry_id' => $settled['ledger_entry_id'],
                'completed_at' => now(),
            ])->save();

            app(RecordIntegratedGatewayCaptureIdentityAction::class)->execute(
                $attempt->refresh(),
                $squarePaymentId,
                $provider,
                $providerRefs,
            );

            $this->portalInterrupts->broadcastPayment($repairOrder->fresh(), $attempt->refresh());

            return $attempt->refresh();
        });
    }
}
