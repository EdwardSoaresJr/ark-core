<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creates one CustomerPaymentReceipt for a confirmed RO deposit or invoice payment.
 *
 * Processor-neutral: call only after settlement is confirmed. Idempotent on intent_key.
 * Invoice payments reuse AllocateCustomerPaymentAction (single-invoice allocation).
 * Deposits create a receipt shell and link the deposit ledger row.
 */
final class RecordRepairOrderCustomerPaymentReceiptAction
{
    public function __construct(
        private readonly AllocateCustomerPaymentAction $allocateCustomerPayment,
        private readonly RecordLedgerEntryAction $ledger,
        private readonly BalanceDueCalculator $balanceDue,
    ) {}

    /**
     * @return array{receipt: CustomerPaymentReceipt, ledger_entry_id: int}
     */
    public function execute(
        RepairOrder $repairOrder,
        int $amountCents,
        PaymentMethod|string $method,
        string $intentKey,
        string $mode,
        ?User $actor = null,
        ?string $reference = null,
        ?Carbon $recordedAt = null,
        ?int $invoiceId = null,
    ): array {
        if ($amountCents <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }

        if ($intentKey === '') {
            throw new RuntimeException('A durable payment intent key is required.');
        }

        $mode = strtolower($mode);
        if (! in_array($mode, ['payment', 'deposit'], true)) {
            throw new RuntimeException('Payment receipt mode must be payment or deposit.');
        }

        $repairOrder = $repairOrder->fresh(['customer']);
        $customer = $repairOrder->customer
            ?? Customer::query()->findOrFail((int) $repairOrder->customer_id);

        if ($mode === 'payment') {
            return $this->recordInvoicePayment(
                $repairOrder,
                $customer,
                $amountCents,
                $method,
                $intentKey,
                $actor,
                $reference,
                $recordedAt,
                $invoiceId,
            );
        }

        return $this->recordDeposit(
            $repairOrder,
            $customer,
            $amountCents,
            $method,
            $intentKey,
            $actor,
            $reference,
            $recordedAt,
        );
    }

    /**
     * @return array{receipt: CustomerPaymentReceipt, ledger_entry_id: int}
     */
    private function recordInvoicePayment(
        RepairOrder $repairOrder,
        Customer $customer,
        int $amountCents,
        PaymentMethod|string $method,
        string $intentKey,
        ?User $actor,
        ?string $reference,
        ?Carbon $recordedAt,
        ?int $invoiceId,
    ): array {
        $invoice = $invoiceId !== null
            ? EstimateDocument::query()->findOrFail($invoiceId)
            : $this->balanceDue->issuedInvoice($repairOrder);

        if ($invoice === null || $invoice->document_type !== FinancialDocumentType::Invoice) {
            throw new RuntimeException('Issue the final invoice before recording invoice payments.');
        }

        if ((int) $invoice->repair_order_id !== (int) $repairOrder->id) {
            throw new RuntimeException('Invoice does not belong to this repair order.');
        }

        $receipt = $this->allocateCustomerPayment->execute(
            $customer,
            $amountCents,
            $method,
            [['invoice_id' => (int) $invoice->id, 'amount_cents' => $amountCents]],
            $intentKey,
            $actor,
            $reference,
            $recordedAt,
            OverpaymentDisposition::KeepCredit,
        );

        $ledgerEntryId = (int) $receipt->ledgerEntries()
            ->where('entry_type', LedgerEntryType::Payment)
            ->orderBy('id')
            ->value('id');

        if ($ledgerEntryId <= 0) {
            throw new RuntimeException('Payment receipt is missing a ledger payment entry.');
        }

        return [
            'receipt' => $receipt,
            'ledger_entry_id' => $ledgerEntryId,
        ];
    }

    /**
     * @return array{receipt: CustomerPaymentReceipt, ledger_entry_id: int}
     */
    private function recordDeposit(
        RepairOrder $repairOrder,
        Customer $customer,
        int $amountCents,
        PaymentMethod|string $method,
        string $intentKey,
        ?User $actor,
        ?string $reference,
        ?Carbon $recordedAt,
    ): array {
        $methodValue = PaymentMethod::stored($method);
        $fingerprint = hash('sha256', json_encode([
            'amount_cents' => $amountCents,
            'customer_id' => (int) $customer->id,
            'mode' => 'deposit',
            'payment_method' => $methodValue,
            'reference' => $reference,
            'repair_order_id' => (int) $repairOrder->id,
        ], JSON_THROW_ON_ERROR));

        $existing = CustomerPaymentReceipt::query()->where('intent_key', $intentKey)->first();
        if ($existing !== null) {
            return $this->replayDeposit($existing, $customer, $fingerprint);
        }

        $recordedAt ??= now();

        try {
            return DB::transaction(function () use (
                $repairOrder,
                $customer,
                $amountCents,
                $methodValue,
                $intentKey,
                $fingerprint,
                $actor,
                $reference,
                $recordedAt,
            ): array {
                $locked = CustomerPaymentReceipt::query()
                    ->where('intent_key', $intentKey)
                    ->lockForUpdate()
                    ->first();

                if ($locked !== null) {
                    return $this->replayDeposit($locked, $customer, $fingerprint);
                }

                $receipt = CustomerPaymentReceipt::query()->create([
                    'customer_id' => $customer->id,
                    'intent_key' => $intentKey,
                    'payload_fingerprint' => $fingerprint,
                    'amount_cents' => $amountCents,
                    'allocated_cents' => $amountCents,
                    'unapplied_cents' => 0,
                    'change_cents' => 0,
                    'refund_pending_cents' => 0,
                    'payment_method' => $methodValue,
                    'reference' => $reference,
                    'recorded_at' => $recordedAt,
                    'recorded_by' => $actor?->id,
                ]);

                $entry = $this->ledger->recordDeposit(
                    $repairOrder->fresh(),
                    $amountCents,
                    $methodValue,
                    $actor,
                    $reference,
                    $recordedAt,
                    (int) $receipt->id,
                );

                return [
                    'receipt' => $receipt->fresh(['ledgerEntries']),
                    'ledger_entry_id' => (int) $entry->id,
                ];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = CustomerPaymentReceipt::query()->where('intent_key', $intentKey)->firstOrFail();

            return $this->replayDeposit($existing, $customer, $fingerprint);
        }
    }

    /**
     * @return array{receipt: CustomerPaymentReceipt, ledger_entry_id: int}
     */
    private function replayDeposit(
        CustomerPaymentReceipt $existing,
        Customer $customer,
        string $fingerprint,
    ): array {
        if ((int) $existing->customer_id !== (int) $customer->id) {
            throw new RuntimeException('Payment receipt intent key belongs to another customer.');
        }

        if ($existing->payload_fingerprint !== $fingerprint) {
            throw new RuntimeException('Payment receipt intent key was reused with a different payload.');
        }

        $ledgerEntryId = (int) $existing->ledgerEntries()
            ->where('entry_type', LedgerEntryType::Deposit)
            ->orderBy('id')
            ->value('id');

        if ($ledgerEntryId <= 0) {
            throw new RuntimeException('Deposit receipt is missing a ledger deposit entry.');
        }

        return [
            'receipt' => $existing->fresh(['ledgerEntries']),
            'ledger_entry_id' => $ledgerEntryId,
        ];
    }
}
