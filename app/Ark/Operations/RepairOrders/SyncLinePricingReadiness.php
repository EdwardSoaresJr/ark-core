<?php

namespace App\Ark\Operations\RepairOrders;

/**
 * Keep machine-checkable readiness bases aligned after ordinary line edits (I0).
 *
 * Policy:
 * - Missing cost → unknown (never intentional zero).
 * - Explicit $0 cost → intentional zero.
 * - Positive cost → verified (estimated only when caller opts in).
 * - Unknown-cost acknowledgment is cleared when cost classification changes or material
 *   sell / quantity / part identity / description changes while acknowledgment is active.
 * - Unresolved $0 sell stays unresolved unless advisor marks intentional zero.
 * - New-part explicit $0 without intentionalZeroSell stays unresolved (never silent intentional).
 * - Customer-supplied $0 sell is intentional zero: the shop is not charging for that part.
 * - Material part identity change clears fitment confirmation.
 */
final class SyncLinePricingReadiness
{
    public static function intentionalZeroSellForPart(
        mixed $partSource,
        int $unitPriceCents,
        bool $requestedIntentionalZero,
    ): bool {
        if ($unitPriceCents !== 0) {
            return false;
        }

        if ($requestedIntentionalZero) {
            return true;
        }

        $source = $partSource instanceof PartLineSource
            ? $partSource
            : PartLineSource::fromStored(is_string($partSource) ? $partSource : null);

        return $source === PartLineSource::CustomerSupplied;
    }

    /**
     * @param  array{
     *     previous_quantity?: float|string|null,
     *     new_quantity?: float|string|null,
     *     previous_unit_price_cents?: int|null,
     *     previous_part_number?: string|null,
     *     new_part_number?: string|null,
     *     previous_description?: string|null,
     *     new_description?: string|null
     * }  $prior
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
        bool $intentionalZeroSell = false,
        bool $costIsEstimated = false,
        array $prior = [],
    ): array {
        $acquisition = match (true) {
            $partCostCents === null => AcquisitionCostBasis::Unknown->value,
            $partCostCents === 0 => AcquisitionCostBasis::IntentionalZero->value,
            $costIsEstimated => AcquisitionCostBasis::Estimated->value,
            default => AcquisitionCostBasis::Verified->value,
        };

        $priorSell = $line->selling_price_basis;

        $selling = match (true) {
            $intentionalZeroSell && $unitPriceCents === 0 => SellingPriceBasis::IntentionalZero->value,
            $unitPriceCents > 0 => SellingPriceBasis::Established->value,
            $unitPriceCents === 0 && $priorSell === SellingPriceBasis::IntentionalZero => SellingPriceBasis::IntentionalZero->value,
            $unitPriceCents === 0 && $priorSell === SellingPriceBasis::Unresolved => SellingPriceBasis::Unresolved->value,
            // Legacy null sell + $0 without intentional flag stays unresolved (not silent intentional).
            $unitPriceCents === 0 && $priorSell === null => SellingPriceBasis::Unresolved->value,
            default => SellingPriceBasis::Unresolved->value,
        };

        $identityChanged = $this->partIdentityChanged($prior);
        $fitment = match (true) {
            $confirmFitment => FitmentStatus::Confirmed->value,
            $identityChanged => FitmentStatus::Unknown->value,
            default => $line->fitment_status?->value ?? FitmentStatus::Unknown->value,
        };

        $ackAt = $line->unknown_cost_acknowledged_at;
        $ackBy = $line->unknown_cost_acknowledged_by_user_id;

        if ($acquisition !== AcquisitionCostBasis::Unknown->value
            || $this->acknowledgmentMateriallyChanged($line, $unitPriceCents, $prior)) {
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

    /**
     * Initial readiness for a newly authored part line.
     *
     * @return array{
     *     acquisition_cost_basis: string,
     *     selling_price_basis: string,
     *     fitment_status: string,
     *     unknown_cost_acknowledged_at: null,
     *     unknown_cost_acknowledged_by_user_id: null
     * }
     */
    public function attributesForNewPart(
        ?int $partCostCents,
        ?int $unitPriceCents,
        bool $intentionalZeroSell = false,
        bool $costIsEstimated = false,
    ): array {
        $acquisition = match (true) {
            $partCostCents === null => AcquisitionCostBasis::Unknown->value,
            $partCostCents === 0 => AcquisitionCostBasis::IntentionalZero->value,
            $costIsEstimated => AcquisitionCostBasis::Estimated->value,
            default => AcquisitionCostBasis::Verified->value,
        };

        $sellCents = $unitPriceCents ?? 0;
        $selling = match (true) {
            $intentionalZeroSell && $sellCents === 0 => SellingPriceBasis::IntentionalZero->value,
            $unitPriceCents === null => SellingPriceBasis::Unresolved->value,
            $sellCents > 0 => SellingPriceBasis::Established->value,
            // Explicit $0 without intentionalZeroSell is unresolved, not complimentary.
            $sellCents === 0 => SellingPriceBasis::Unresolved->value,
            default => SellingPriceBasis::Unresolved->value,
        };

        return [
            'acquisition_cost_basis' => $acquisition,
            'selling_price_basis' => $selling,
            'fitment_status' => FitmentStatus::Unknown->value,
            'unknown_cost_acknowledged_at' => null,
            'unknown_cost_acknowledged_by_user_id' => null,
        ];
    }

    /**
     * @param  array{
     *     previous_quantity?: float|string|null,
     *     previous_unit_price_cents?: int|null,
     *     previous_part_number?: string|null,
     *     previous_description?: string|null
     * }  $prior
     */
    private function acknowledgmentMateriallyChanged(
        RepairOrderLine $line,
        int $newUnitPriceCents,
        array $prior,
    ): bool {
        if ($line->unknown_cost_acknowledged_at === null) {
            return false;
        }

        $previousUnit = array_key_exists('previous_unit_price_cents', $prior)
            ? (int) $prior['previous_unit_price_cents']
            : (int) $line->unit_price_cents;

        if ($previousUnit !== $newUnitPriceCents) {
            return true;
        }

        if (array_key_exists('previous_quantity', $prior)
            && array_key_exists('new_quantity', $prior)
            && $prior['previous_quantity'] !== null
            && $prior['new_quantity'] !== null
            && abs((float) $prior['previous_quantity'] - (float) $prior['new_quantity']) >= 0.005) {
            return true;
        }

        if ($this->partIdentityChanged($prior)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{
     *     previous_part_number?: string|null,
     *     new_part_number?: string|null,
     *     previous_description?: string|null,
     *     new_description?: string|null
     * }  $prior
     */
    private function partIdentityChanged(array $prior): bool
    {
        if (array_key_exists('previous_part_number', $prior)
            && array_key_exists('new_part_number', $prior)
            && trim((string) ($prior['previous_part_number'] ?? '')) !== trim((string) ($prior['new_part_number'] ?? ''))) {
            return true;
        }

        if (array_key_exists('previous_description', $prior)
            && array_key_exists('new_description', $prior)
            && trim((string) ($prior['previous_description'] ?? '')) !== trim((string) ($prior['new_description'] ?? ''))) {
            return true;
        }

        return false;
    }
}
