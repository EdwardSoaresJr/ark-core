<?php

namespace App\Ark\Operations\Payments\Capture;

use App\Ark\Operations\Financial\AllocateCustomerPaymentAction;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\OverpaymentDisposition;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordRepairOrderCustomerPaymentReceiptAction;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Repair-order capture reconciliation. This is not Accounts Receivable allocation.
 * Confirmed processor evidence is required. Unknown outcomes keep the reservation.
 * Never charges or refunds again from this path.
 */
final class ReconcileRepairOrderCaptureAction
{
    public function __construct(
        private readonly InitiatePaymentCaptureAction $initiate,
        private readonly ApplyPaymentCaptureResultAction $applyResult,
        private readonly RecordRepairOrderCustomerPaymentReceiptAction $repairOrderReceipts,
        private readonly AllocateCustomerPaymentAction $allocateCustomerPayment,
        private readonly BalanceDueCalculator $balanceDue,
        private readonly RepairOrderCollectionReservation $reservation,
    ) {}

    /**
     * @param  array{disposition?: ?string}  $input
     */
    public function execute(PaymentCaptureAttempt $attempt, User $actor, array $input = []): PaymentCaptureAttempt
    {
        if (! in_array($attempt->context_kind, [PaymentCaptureContextKind::Deposit, PaymentCaptureContextKind::Payment], true)) {
            throw ValidationException::withMessages([
                'capture' => 'Repair-order reconciliation covers deposits and invoice payments only.',
            ]);
        }

        return $this->reservation->transaction(function () use ($attempt, $actor, $input): PaymentCaptureAttempt {
            $repairOrder = RepairOrder::query()->findOrFail($attempt->repair_order_id);
            $this->reservation->lock($repairOrder);

            /** @var PaymentCaptureAttempt $locked */
            $locked = PaymentCaptureAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->hasLedgerEntry() || $locked->customer_payment_receipt_id !== null) {
                return $this->applyResult->apply($locked, [
                    'status' => PaymentCaptureAttemptStatus::Succeeded->value,
                    'provider' => $locked->provider,
                    'provider_payment_id' => $locked->provider_payment_id,
                ]);
            }

            $refreshed = $this->initiate->refreshFromCloud($locked);
            $locked = $refreshed->fresh() ?? $refreshed;

            if ($locked->hasLedgerEntry() || $locked->customer_payment_receipt_id !== null) {
                return $locked;
            }

            if (in_array($locked->status, [PaymentCaptureAttemptStatus::Failed, PaymentCaptureAttemptStatus::Cancelled], true)
                && $this->confirmedNonCharge($locked)) {
                return $locked;
            }

            if (! $this->confirmedCharge($locked)) {
                $locked->status = PaymentCaptureAttemptStatus::ReconciliationRequired;
                $locked->failure_reason = $locked->failure_reason ?: 'outcome_unknown';
                $locked->completed_at = null;
                $locked->save();

                return $locked->fresh();
            }

            $repairOrder = $repairOrder->fresh() ?? $repairOrder;
            $remaining = $this->remainingCollectible($repairOrder, $locked);
            if ($locked->amount_cents <= $remaining) {
                return $this->applyResult->apply($locked, [
                    'status' => PaymentCaptureAttemptStatus::Succeeded->value,
                    'provider' => $locked->provider,
                    'provider_payment_id' => $locked->provider_payment_id,
                    'provider_refs' => $locked->provider_refs,
                    'amount_cents' => $locked->amount_cents,
                ]);
            }

            return $this->recordOverCollection($locked, $repairOrder, $actor, $input);
        });
    }

    private function confirmedCharge(PaymentCaptureAttempt $attempt): bool
    {
        $provider = strtolower(trim((string) $attempt->provider));
        $paymentId = trim((string) $attempt->provider_payment_id);

        return $attempt->status === PaymentCaptureAttemptStatus::Succeeded
            || (
                $attempt->status === PaymentCaptureAttemptStatus::ReconciliationRequired
                && $provider !== ''
                && $provider !== 'record'
                && $paymentId !== ''
                && preg_match('/^capture-\d+$/', $paymentId) !== 1
            );
    }

    private function confirmedNonCharge(PaymentCaptureAttempt $attempt): bool
    {
        return trim((string) $attempt->provider_payment_id) === ''
            && in_array($attempt->status, [PaymentCaptureAttemptStatus::Failed, PaymentCaptureAttemptStatus::Cancelled], true);
    }

    private function remainingCollectible(RepairOrder $repairOrder, PaymentCaptureAttempt $attempt): int
    {
        return $this->reservation->availableCents($repairOrder, $attempt->context_kind, [$attempt->id]);
    }

    /**
     * @param  array{disposition?: ?string}  $input
     */
    private function recordOverCollection(
        PaymentCaptureAttempt $locked,
        RepairOrder $repairOrder,
        User $actor,
        array $input,
    ): PaymentCaptureAttempt {
        $remaining = max(0, $this->remainingCollectible($repairOrder, $locked));
        if ($remaining < 1) {
            $locked->status = PaymentCaptureAttemptStatus::ReconciliationRequired;
            $locked->failure_reason = 'over_collection_pending_review';
            $locked->completed_at = null;
            $locked->save();

            return $locked->fresh();
        }

        $disposition = OverpaymentDisposition::tryFrom((string) ($input['disposition'] ?? ''))
            ?? OverpaymentDisposition::KeepCredit;
        if (! in_array($disposition, [OverpaymentDisposition::KeepCredit, OverpaymentDisposition::Refund], true)) {
            throw ValidationException::withMessages([
                'disposition' => 'Choose account credit or a pending refund for the excess.',
            ]);
        }

        $invoice = $this->balanceDue->issuedInvoice($repairOrder);
        $mode = $locked->context_kind === PaymentCaptureContextKind::Deposit ? 'deposit' : 'payment';

        if ($mode === 'payment' && $invoice !== null && $remaining > 0) {
            $receipt = $this->allocateCustomerPayment->execute(
                $repairOrder->customer,
                (int) $locked->amount_cents,
                PaymentMethod::Card,
                [['invoice_id' => (int) $invoice->id, 'amount_cents' => $remaining]],
                (string) $locked->public_id,
                $actor,
                'capture:'.$locked->public_id,
                null,
                $disposition,
            );
            $ledgerEntryId = (int) $receipt->ledgerEntries()
                ->where('entry_type', \App\Ark\Operations\Financial\LedgerEntryType::Payment)
                ->orderBy('id')
                ->value('id');
        } else {
            $settled = $this->repairOrderReceipts->execute(
                $repairOrder,
                (int) $locked->amount_cents,
                PaymentMethod::Card,
                (string) $locked->public_id,
                $mode === 'deposit' && $remaining > 0 ? 'deposit' : 'payment',
                $actor,
                'capture:'.$locked->public_id,
            );
            $receipt = $settled['receipt'];
            $ledgerEntryId = $settled['ledger_entry_id'];
        }

        $locked->customer_payment_receipt_id = $receipt->id;
        $locked->ledger_entry_id = $ledgerEntryId > 0 ? $ledgerEntryId : $locked->ledger_entry_id;
        $locked->status = PaymentCaptureAttemptStatus::Succeeded;
        $locked->completed_at = now();
        $locked->failure_reason = null;
        $refs = is_array($locked->provider_refs) ? $locked->provider_refs : [];
        $refs['reconciliation'] = [
            'kind' => 'over_collection',
            'disposition' => $disposition->value,
            'excess_cents' => max(0, (int) $locked->amount_cents - $remaining),
            'processor' => $locked->provider,
        ];
        $locked->provider_refs = $refs;
        $locked->save();

        return $locked->fresh();
    }
}
