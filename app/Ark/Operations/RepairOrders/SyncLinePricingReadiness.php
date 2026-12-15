<?php

namespace App\Ark\Operations\RepairOrders;

/**
 * Keep machine-checkable readiness bases aligned after ordinary line edits (I0).
 */
final class SyncLinePricingReadiness
{
    /**
     * @return array{
     *     acquisition_cost_basis: string|null,
     *     selling_price_basis: string|null,
     *     fitment_status: string|null,
     *     unknown_cost_acknowledged_at: mixed,
     *     unknown_cost_acknowledged_by_user_id: int|null
     * }
     */
    public function attributesForUpdatedPart(
        RepairOrderLine $line,
        ?int $partCostCents,
        int $unitPriceCents,
        bool $confirmFitment = false,
    ): array {
        $acquisition = match (true) {
            $partCostCents === null => AcquisitionCostBasis::Unknown->value,
            $partCostCents === 0 => AcquisitionCostBasis::IntentionalZero->value,
            default => AcquisitionCostBasis::Verified->value,
        };

        $selling = match (true) {
            $unitPriceCents === 0 && $line->selling_price_basis === SellingPriceBasis::IntentionalZero => SellingPriceBasis::IntentionalZero->value,
            $unitPriceCents === 0 && $line->selling_price_basis === SellingPriceBasis::Unresolved => SellingPriceBasis::Unresolved->value,
            $unitPriceCents > 0 => SellingPriceBasis::Established->value,
            $line->selling_price_basis === SellingPriceBasis::Unresolved => SellingPriceBasis::Unresolved->value,
            default => SellingPriceBasis::IntentionalZero->value,
        };

        // Editing an unresolved $0 sell with an explicit positive price establishes sell.
        if ($unitPriceCents > 0) {
            $selling = SellingPriceBasis::Established->value;
        }

        $fitment = $confirmFitment
            ? FitmentStatus::Confirmed->value
            : ($line->fitment_status?->value ?? FitmentStatus::Unknown->value);

        $ackAt = $line->unknown_cost_acknowledged_at;
        $ackBy = $line->unknown_cost_acknowledged_by_user_id;
        if ($acquisition !== AcquisitionCostBasis::Unknown->value) {
            $ackAt = null;
            $ackBy = null;
        }

        return [
            'acquisition_cost_basis' => $acquisition,
            'selling_price_basis' => $selling,
            'fitment_status' => $fitment,
            'unknown_cost_acknowledged_at' => $ackAt,
            'unknown_cost_acknowledged_by_user_id' => $ackBy,
        ];
    }
}
