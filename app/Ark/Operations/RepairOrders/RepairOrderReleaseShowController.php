<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Focused vehicle release for one repair order. Reuses existing closeout,
 * invoice, mileage, and job records. Payment and repair-order closure stay separate.
 */
final class RepairOrderReleaseShowController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        BalanceDueCalculator $balanceDue,
        RepairOrderStatusCatalog $statusCatalog,
        RepairOrderConcurrency $concurrency,
        RepairOrderLifecycleTransition $lifecycle,
    ): View {
        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'concerns', 'estimateDocuments']);
        $balance = $balanceDue->forRepairOrder($repairOrder);
        $issuedInvoice = $repairOrder->estimateDocuments
            ->first(fn (EstimateDocument $document): bool => $document->isIssuedInvoice());
        $closeVariants = $repairOrder->isTerminal()
            ? []
            : $statusCatalog->allowedCloseVariants($repairOrder->status, $request->user());
        $closeBlockers = [];

        foreach ($closeVariants as $variant) {
            $closeBlockers[$variant->variant_key] = $lifecycle->blockingReason(
                $repairOrder,
                RepairOrderStatus::Closed,
                $request->user(),
                $variant->variant_key,
            );
        }

        return view('operations.repair-orders.release', [
            'repairOrder' => $repairOrder,
            'balance' => $balance,
            'issuedInvoice' => $issuedInvoice,
            'advisorName' => $repairOrder->serviceAdvisorName(),
            'canCloseout' => (bool) $request->user()?->can(ArkCapability::RepairOrdersCloseout->value),
            'canManageMileage' => (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
            'closeVariants' => $closeVariants,
            'closeBlockers' => $closeBlockers,
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
        ]);
    }
}
