<?php

namespace App\Ark\Operations\RepairOrders;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Explicit advisor acknowledgment for known sell + unknown shop-supplied acquisition cost (I0).
 *
 * Acknowledgment does not establish acquisition cost and does not make gross profit known.
 * It only permits customer presentation of an established sell while cost remains unknown.
 */
final class AcknowledgeUnknownPartCostController
{
    public function __invoke(Request $request, RepairOrder $repairOrder, RepairOrderLine $line): RedirectResponse
    {
        $repairOrder->ensureOpenForEditing();
        abort_unless((int) $line->repair_order_id === (int) $repairOrder->id, 404);

        $this->assertEligible($line);

        $actorId = $request->user()?->id;
        abort_unless($actorId !== null, 403);

        // Repeated acknowledgment refreshes actor/timestamp only when still eligible.
        $line->forceFill([
            'unknown_cost_acknowledged_at' => now(),
            'unknown_cost_acknowledged_by_user_id' => $actorId,
        ])->save();

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('line-'.$line->id)
            ->with('status', 'Unknown acquisition cost acknowledged for customer presentation. Gross profit remains unknown until cost is entered.');
    }

    private function assertEligible(RepairOrderLine $line): void
    {
        if (! $line->isPart()) {
            throw ValidationException::withMessages([
                'line' => 'Only part lines can acknowledge unknown acquisition cost.',
            ]);
        }

        if ($line->isCustomerSupplied()) {
            throw ValidationException::withMessages([
                'line' => 'Customer-supplied parts do not use unknown-cost acknowledgment.',
            ]);
        }

        if ($line->part_cost_cents !== null) {
            throw ValidationException::withMessages([
                'line' => 'This part already has an acquisition cost. Acknowledgment applies only while cost is unknown.',
            ]);
        }

        $basis = $line->acquisition_cost_basis;
        if (! $basis instanceof AcquisitionCostBasis || ! $basis->isUnknown()) {
            throw ValidationException::withMessages([
                'line' => 'Acknowledgment requires an explicitly unknown shop-supplied acquisition cost. Legacy unclassified lines must be classified first.',
            ]);
        }

        if (in_array($basis, [
            AcquisitionCostBasis::Verified,
            AcquisitionCostBasis::Estimated,
            AcquisitionCostBasis::IntentionalZero,
            AcquisitionCostBasis::NotApplicable,
        ], true)) {
            throw ValidationException::withMessages([
                'line' => 'Acknowledgment is not available for this acquisition-cost classification.',
            ]);
        }

        $sell = $line->selling_price_basis;
        if ($sell === SellingPriceBasis::Unresolved) {
            throw ValidationException::withMessages([
                'line' => 'Establish the customer selling price before acknowledging unknown acquisition cost.',
            ]);
        }

        if ($sell === SellingPriceBasis::IntentionalZero) {
            // Intentional free part with unknown cost still needs honesty — allow ack.
            return;
        }

        if ($sell !== null && $sell !== SellingPriceBasis::Established) {
            throw ValidationException::withMessages([
                'line' => 'Acknowledgment applies when the customer selling price is established.',
            ]);
        }

        // Legacy null sell basis with positive price is grandfathered as established.
        if ($sell === null && (int) $line->unit_price_cents <= 0) {
            throw ValidationException::withMessages([
                'line' => 'Establish the customer selling price before acknowledging unknown acquisition cost.',
            ]);
        }
    }
}
