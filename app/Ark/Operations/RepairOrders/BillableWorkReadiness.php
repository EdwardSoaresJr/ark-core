<?php

namespace App\Ark\Operations\RepairOrders;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Server-side readiness for customer-facing and finalization gates (I0).
 * Legacy null bases are grandfathered as established/complete.
 */
final class BillableWorkReadiness
{
    /**
     * @return list<string>
     */
    public function blockingReasonsForLine(RepairOrderLine $line): array
    {
        if (! $this->lineParticipatesInCustomerBillableScope($line)) {
            return [];
        }

        $reasons = [];

        $sell = $line->selling_price_basis;
        if ($sell instanceof SellingPriceBasis && $sell->blocksCustomerFacingSell()) {
            $reasons[] = 'Selling price is unresolved for “'.$line->description.'”.';
        }

        if ($line->isPart() && ! $line->isCustomerSupplied()) {
            $fitment = $line->fitment_status;
            if ($fitment instanceof FitmentStatus && $fitment->blocksCustomerFacingFitment()) {
                $reasons[] = 'Required fitment is not confirmed for “'.$line->description.'”.';
            }

            $cost = $line->acquisition_cost_basis;
            if ($cost instanceof AcquisitionCostBasis && $cost->isUnknown()) {
                $sellEstablished = $sell === null || $sell === SellingPriceBasis::Established;
                if ($sellEstablished && $line->unknown_cost_acknowledged_at === null) {
                    $reasons[] = 'Acquisition cost is unknown for “'.$line->description.'” — acknowledge before customer presentation.';
                }
            }
        }

        return $reasons;
    }

    public function lineBlocksCustomerFacing(RepairOrderLine $line): bool
    {
        return $this->blockingReasonsForLine($line) !== [];
    }

    /**
     * @param  Collection<int, RepairOrderLine>|iterable<RepairOrderLine>  $lines
     * @return list<string>
     */
    public function blockingReasonsForLines(iterable $lines): array
    {
        $reasons = [];
        foreach ($lines as $line) {
            foreach ($this->blockingReasonsForLine($line) as $reason) {
                $reasons[] = $reason;
            }
        }

        return array_values(array_unique($reasons));
    }

    public function assertRepairOrderReadyForCustomerEstimate(RepairOrder $repairOrder): void
    {
        $repairOrder->loadMissing('lines');
        $reasons = $this->blockingReasonsForLines($repairOrder->lines);
        if ($reasons !== []) {
            throw ValidationException::withMessages([
                'estimate' => $reasons[0],
                'unresolved_work' => $reasons,
            ]);
        }
    }

    public function assertConcernReadyForAuthorization(RepairOrderConcern $concern): void
    {
        $concern->loadMissing('lines');
        $reasons = $this->blockingReasonsForLines($concern->lines);
        if ($reasons !== []) {
            throw ValidationException::withMessages([
                'authorization' => $reasons[0],
                'unresolved_work' => $reasons,
            ]);
        }
    }

    public function assertRepairOrderReadyForFinalInvoice(RepairOrder $repairOrder): void
    {
        $repairOrder->loadMissing('lines');
        $reasons = $this->blockingReasonsForLines(
            $repairOrder->lines->filter(fn (RepairOrderLine $line): bool => $this->lineParticipatesInCustomerBillableScope($line))
        );
        if ($reasons !== []) {
            throw ValidationException::withMessages([
                'invoice' => $reasons[0],
                'unresolved_work' => $reasons,
            ]);
        }
    }

    public function profitabilityIsUnknown(RepairOrderLine $line): bool
    {
        if (! $line->isPart() || $line->isCustomerSupplied()) {
            return false;
        }

        if ($line->part_cost_cents === null) {
            return true;
        }

        $basis = $line->acquisition_cost_basis;

        return $basis instanceof AcquisitionCostBasis && $basis->isUnknown();
    }

    private function lineParticipatesInCustomerBillableScope(RepairOrderLine $line): bool
    {
        if ($line->type->isNote()) {
            return false;
        }

        // Specialized Testing Package $0 Package lines are intentional placeholders — not template unknown sell.
        if ($line->type === RepairOrderLineType::Package) {
            return false;
        }

        return true;
    }
}
