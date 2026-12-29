<?php

namespace App\Ark\Operations\Documents;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\FinancialPositionCalculator;
use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\ManualPaymentMethods;
use App\Ark\Operations\Financial\RepairOrderCollectionDisposition;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use Brick\Money\Money;

final class InvoicePdfFinancialSnapshot
{
    public function __construct(
        private readonly BalanceDueCalculator $balanceDue,
        private readonly FinancialPositionCalculator $financialPosition,
    ) {}

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function append(EstimateDocument $document, array $snapshot): array
    {
        $document->loadMissing('repairOrder');

        $repairOrder = $document->repairOrder;

        if ($repairOrder === null) {
            return $snapshot;
        }

        $entries = RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->active()
            ->whereIn('entry_type', [
                LedgerEntryType::Deposit,
                LedgerEntryType::Payment,
                LedgerEntryType::Refund,
                LedgerEntryType::Adjustment,
                LedgerEntryType::WriteOff,
                LedgerEntryType::StoreCreditApplication,
            ])
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get();

        if ($document->isInvoice()) {
            $balance = $this->balanceDue->forRepairOrder($repairOrder);

            if (! $balance->hasIssuedInvoice) {
                return $snapshot;
            }

            $snapshot['financial'] = [
                'deposits_applied' => $this->formatCents($balance->depositsAppliedCents),
                'deposits_applied_cents' => $balance->depositsAppliedCents,
                'payments_applied' => $this->formatCents($balance->paymentsAppliedCents),
                'payments_applied_cents' => $balance->paymentsAppliedCents,
                'refunds_applied' => $this->formatCents($balance->refundsAppliedCents),
                'refunds_applied_cents' => $balance->refundsAppliedCents,
                'credits_applied' => $this->formatCents($balance->creditsAppliedCents),
                'credits_applied_cents' => $balance->creditsAppliedCents,
                'adjustments' => $this->formatCents($balance->adjustmentsCents),
                'adjustments_cents' => $balance->adjustmentsCents,
                'write_offs' => $this->formatCents($balance->writeOffsCents),
                'write_offs_cents' => $balance->writeOffsCents,
                'balance_due' => $this->formatCents($balance->balanceDueCents),
                'balance_due_cents' => $balance->balanceDueCents,
                'overpaid' => $this->formatCents($balance->overpaidCents),
                'overpaid_cents' => $balance->overpaidCents,
                'invoice_status' => $balance->invoiceStatus->value,
                'collection_disposition' => RepairOrderCollectionDisposition::tryFromMixed($repairOrder->collection_disposition)->value,
                'collection_waiver_label' => RepairOrderCollectionDisposition::tryFromMixed($repairOrder->collection_disposition)->waiverCustomerLabel(),
                'entries' => $this->mapEntries($entries),
            ];

            return $snapshot;
        }

        // Estimates: only attach financial presentation when money has already moved.
        if ($entries->isEmpty()) {
            return $snapshot;
        }

        $position = $this->financialPosition->for($repairOrder);
        $refundsCents = (int) $entries
            ->filter(fn (RepairOrderLedgerEntry $entry): bool => $entry->entry_type === LedgerEntryType::Refund)
            ->sum('amount_cents');

        $snapshot['financial'] = [
            'deposits_applied' => $this->formatCents($position->depositsCents),
            'deposits_applied_cents' => $position->depositsCents,
            'payments_applied' => $this->formatCents($position->paymentsCents),
            'payments_applied_cents' => $position->paymentsCents,
            'refunds_applied' => $this->formatCents($refundsCents),
            'refunds_applied_cents' => $refundsCents,
            'credits_applied' => $this->formatCents($position->creditsCents),
            'credits_applied_cents' => $position->creditsCents,
            'adjustments' => $this->formatCents(0),
            'adjustments_cents' => 0,
            'write_offs' => $this->formatCents(0),
            'write_offs_cents' => 0,
            'balance_due' => $this->formatCents($position->customerOwesTodayCents),
            'balance_due_cents' => $position->customerOwesTodayCents,
            'overpaid' => $this->formatCents(0),
            'overpaid_cents' => 0,
            'invoice_status' => null,
            'collection_disposition' => RepairOrderCollectionDisposition::tryFromMixed($repairOrder->collection_disposition)->value,
            'collection_waiver_label' => RepairOrderCollectionDisposition::tryFromMixed($repairOrder->collection_disposition)->waiverCustomerLabel(),
            'entries' => $this->mapEntries($entries),
            'estimate_remaining' => true,
        ];

        return $snapshot;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, RepairOrderLedgerEntry>  $entries
     * @return list<array<string, mixed>>
     */
    private function mapEntries($entries): array
    {
        return $entries
            ->map(fn (RepairOrderLedgerEntry $entry): array => [
                'type_label' => $this->typeLabel($entry->entry_type),
                'method_label' => ManualPaymentMethods::label($entry->payment_method),
                'amount' => $this->formatCents($entry->amount_cents),
                'amount_cents' => $entry->amount_cents,
                'reduces_balance' => $entry->entry_type->reducesBalanceDue(),
                'recorded_at_display' => $entry->recorded_at?->timezone(config('app.display_timezone'))->format('M j, Y'),
                'reference' => filled($entry->reference) ? (string) $entry->reference : null,
            ])
            ->values()
            ->all();
    }

    private function typeLabel(LedgerEntryType $type): string
    {
        return match ($type) {
            LedgerEntryType::Deposit => 'Deposit',
            LedgerEntryType::Payment => 'Payment',
            LedgerEntryType::Refund => 'Refund',
            LedgerEntryType::Adjustment => 'Adjustment',
            LedgerEntryType::WriteOff => 'Write-off',
            LedgerEntryType::StoreCreditApplication => 'Store credit applied',
        };
    }

    private function formatCents(int $cents): string
    {
        return '$'.Money::ofMinor($cents, 'USD')
            ->getAmount()
            ->toScale(2)
            ->__toString();
    }
}
