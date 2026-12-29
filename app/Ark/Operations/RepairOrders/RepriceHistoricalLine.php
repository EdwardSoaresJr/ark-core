<?php

namespace App\Ark\Operations\RepairOrders;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Copies a line from deferred or recommended work onto the current repair order without carrying its old
 * price. Labor and parts are priced again from the current shop rates and this order's matrices; anything
 * that cannot be priced today (a sublet quote, a package, a part with no cost) is left at $0 so staff must
 * enter a price. The historical amount stays visible in a private review note on the concern.
 */
final class RepriceHistoricalLine
{
    public function __construct(private readonly RepairOrderLinePricing $pricing) {}

    /**
     * @return array{line: RepairOrderLine, review_required: bool}
     */
    public function copy(
        RepairOrderLine $source,
        RepairOrderConcern $target,
        RepairOrder $repairOrder,
        ?int $workGroupId,
    ): array {
        $clone = $source->replicate([
            'legacy_arksms_line_id',
            'dealer_quote_line_id',
        ]);
        $clone->repair_order_id = $repairOrder->id;
        $clone->repair_order_concern_id = $target->id;
        $clone->repair_order_work_group_id = $workGroupId;
        $clone->procurement_state = PartProcurementState::None;
        $clone->dealer_quote_line_id = null;

        $reviewRequired = false;

        if ($this->isPriced($source)) {
            $repriced = $this->currentPricing($source, $target, $repairOrder);

            if ($repriced !== null) {
                $clone->forceFill($repriced);
            } else {
                $clone->forceFill(['unit_price_cents' => 0, 'is_overridden' => false, 'matrix_applied' => false]);
            }

            $reviewRequired = $repriced === null || (int) $clone->unit_price_cents <= 0;
        }

        $clone->save();

        return ['line' => $clone, 'review_required' => $reviewRequired];
    }

    /**
     * One private staff note per concern: the old amount and what staff must do before sending.
     */
    public function recordReview(
        RepairOrderConcern $target,
        RepairOrder $repairOrder,
        int $historicalCents,
        ?RepairOrder $sourceOrder,
        bool $unpricedLines,
    ): void {
        $origin = $sourceOrder !== null ? 'RO #'.($sourceOrder->repair_order_id ?? $sourceOrder->id) : 'a previous visit';
        $amount = '$'.number_format($historicalCents / 100, 2);
        $body = "Pricing review required. Prices were set from today's rates, not copied from {$origin} ({$amount} then).";

        if ($unpricedLines) {
            $body .= ' Some lines could not be priced automatically and are at $0 - enter current prices before sending.';
        }

        $repairOrder->lines()->create([
            'repair_order_concern_id' => $target->id,
            'type' => RepairOrderLineType::Note,
            'description' => $body,
            'quantity' => 1,
            'unit_price_cents' => 0,
            'part_cost_cents' => null,
            'subtotal_cents' => 0,
            ...NoteAudience::fromLegacyPrivate(true)->persistenceAttributes(),
            'is_overridden' => false,
        ]);
    }

    private function isPriced(RepairOrderLine $line): bool
    {
        return in_array($line->type, [
            RepairOrderLineType::Labor,
            RepairOrderLineType::Part,
            RepairOrderLineType::Sublet,
            RepairOrderLineType::Package,
        ], true);
    }

    /**
     * @return array<string, mixed>|null null when no current price can be determined
     */
    private function currentPricing(RepairOrderLine $source, RepairOrderConcern $target, RepairOrder $repairOrder): ?array
    {
        if (! in_array($source->type, [RepairOrderLineType::Labor, RepairOrderLineType::Part], true)) {
            return null;
        }

        $data = [
            'type' => $source->type->value,
            'repair_order_concern_id' => $target->id,
            'quantity' => (string) $source->quantity,
        ];

        if ($source->type === RepairOrderLineType::Labor) {
            $data['labor_category_key'] = $source->labor_category_key;
            $data['operation_id'] = $source->operation_id;
            $data['labor_entered_hours'] = (string) ($source->labor_entered_hours ?? $source->quantity);

            if ($source->labor_hours_overridden) {
                $data['labor_hours_overridden'] = true;
                $data['labor_override_reason'] = $source->labor_override_reason;
            }
        } else {
            if ($source->part_cost_cents === null || (int) $source->part_cost_cents <= 0) {
                return null;
            }

            $data['part_cost'] = number_format($source->part_cost_cents / 100, 2, '.', '');
            // Name-only: exact active directory matches may associate; inactive historical
            // suppliers stay as preserved text without failing inactive-id validation.
            $data['vendor_name'] = $source->vendor_name;
            $data['part_number'] = $source->part_number;
            $data['sourcing_notes'] = $source->sourcing_notes;
            $data['part_source'] = $source->part_source?->value ?? $source->part_source;
        }

        // The target concern was just created; make sure its billing class is what prices the line.
        $repairOrder->unsetRelation('concerns');

        try {
            return $this->pricing->attributesFor($data, $repairOrder);
        } catch (HttpException|HttpResponseException|ValidationException|RuntimeException) {
            return null;
        }
    }
}
