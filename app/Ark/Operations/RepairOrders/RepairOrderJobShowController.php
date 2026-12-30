<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Job detail for one repair-order concern. Uses the existing concern, line,
 * inspection and authorization records. Does not replace the RO workspace.
 */
final class RepairOrderJobShowController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        EstimateTotalsCalculator $calculator,
        RepairOrderConcurrency $concurrency,
    ): View {
        abort_unless($concern->repair_order_id === $repairOrder->id, 404);

        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'lines', 'concerns']);
        $concern->load(['lines']);
        $totals = $calculator->totalsFor($repairOrder);
        $lines = $concern->lines;
        $laborCents = (int) $lines->where('type', RepairOrderLineType::Labor)->sum('total_cents');
        $partsCents = (int) $lines->where('type', RepairOrderLineType::Part)->sum('total_cents');
        $canEdit = ! $repairOrder->isTerminal()
            && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value);

        return view('operations.repair-orders.job', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'lines' => $lines,
            'totals' => $totals,
            'laborCents' => $laborCents,
            'partsCents' => $partsCents,
            'jobSubtotalCents' => $totals->concernSubtotalCents($concern->id),
            'canEdit' => $canEdit,
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
            'editing' => $canEdit && $request->boolean('edit'),
        ]);
    }
}
