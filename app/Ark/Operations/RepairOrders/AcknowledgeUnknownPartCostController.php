<?php

namespace App\Ark\Operations\RepairOrders;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Explicit advisor acknowledgment for known sell + unknown acquisition cost (I0).
 */
final class AcknowledgeUnknownPartCostController
{
    public function __invoke(Request $request, RepairOrder $repairOrder, RepairOrderLine $line): RedirectResponse
    {
        $repairOrder->ensureOpenForEditing();
        abort_unless((int) $line->repair_order_id === (int) $repairOrder->id, 404);
        abort_unless($line->isPart(), 422, 'Only part lines can acknowledge unknown acquisition cost.');

        $line->forceFill([
            'unknown_cost_acknowledged_at' => now(),
            'unknown_cost_acknowledged_by_user_id' => $request->user()?->id,
            'acquisition_cost_basis' => $line->acquisition_cost_basis?->value
                ?? AcquisitionCostBasis::Unknown->value,
        ])->save();

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('line-'.$line->id)
            ->with('status', 'Unknown acquisition cost acknowledged for customer presentation.');
    }
}
