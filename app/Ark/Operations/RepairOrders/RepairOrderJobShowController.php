<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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
        BalanceDueCalculator $balanceDue,
        RepairOrderStatusCatalog $statusCatalog,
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
        $canCloseout = (bool) $request->user()?->can(ArkCapability::RepairOrdersCloseout->value);
        $balance = $balanceDue->forRepairOrder($repairOrder);

        return view('operations.repair-orders.job', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'lines' => $lines,
            'totals' => $totals,
            'laborCents' => $laborCents,
            'partsCents' => $partsCents,
            'jobSubtotalCents' => $totals->concernSubtotalCents($concern->id),
            'canEdit' => $canEdit,
            'canCloseout' => $canCloseout,
            'balance' => $balance,
            'lifecycleOptions' => $repairOrder->isTerminal()
                ? []
                : $statusCatalog->allowedTargetSlugs($repairOrder->status->value, $request->user()),
            'closeVariants' => $repairOrder->isTerminal()
                ? []
                : $statusCatalog->allowedCloseVariants($repairOrder->status, $request->user()),
            'financialIntent' => (string) Str::uuid(),
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
            'editing' => $canEdit && $request->boolean('edit'),
        ]);
    }
}
