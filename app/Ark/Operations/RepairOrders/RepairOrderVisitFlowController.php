<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\ManualPaymentMethods;
use App\Ark\Operations\Inspections\InspectionFindingCardProjection;
use App\Ark\Operations\Inspections\InspectionItem;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class RepairOrderVisitFlowController
{
    public function diagnosis(Request $request, RepairOrder $repairOrder, EstimateTotalsCalculator $calculator): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'concerns.lines', 'lines', 'appointments.serviceTruck', 'appointments.workstation']);
        $findings = InspectionItem::query()
            ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
            ->with(['measurements', 'photos'])
            ->orderBy('id')
            ->get()
            ->filter(fn (InspectionItem $item): bool => InspectionFindingCardProjection::isRecorded($item))
            ->map(fn (InspectionItem $item): array => InspectionFindingCardProjection::forItem($item, $repairOrder))
            ->values();
        $totals = $calculator->totalsFor($repairOrder);

        return view('operations.repair-orders.visit-diagnosis', [
            'repairOrder' => $repairOrder,
            'findings' => $findings,
            'concern' => $repairOrder->concerns->sortBy('position')->first(),
            'totals' => $totals,
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
        ]);
    }

    public function supplement(Request $request, RepairOrder $repairOrder, ApprovalForecastProjection $forecast, EstimateTotalsCalculator $calculator): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'concerns.lines']);

        return view('operations.repair-orders.visit-supplement', [
            'repairOrder' => $repairOrder,
            'forecast' => $forecast->for($repairOrder),
            'totals' => $calculator->totalsFor($repairOrder),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
            'canViewEstimates' => (bool) $request->user()?->can(ArkCapability::EstimatesView->value),
            'canManageRepairOrder' => (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value),
            'recommended' => $repairOrder->concerns
                ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Recommended)
                ->sortBy('position'),
        ]);
    }

    public function approved(Request $request, RepairOrder $repairOrder, EstimateTotalsCalculator $calculator, RepairOrderConcurrency $concurrency): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'concerns.lines', 'approvalEvents']);
        $approved = $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved)
            ->sortBy('position');

        return view('operations.repair-orders.visit-approved', [
            'repairOrder' => $repairOrder,
            'approved' => $approved,
            'approvedTotals' => $calculator->approvedTotalsForRead($repairOrder),
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
            'startConcern' => $approved->first(fn (RepairOrderConcern $concern): bool => $concern->productionStatus() === ScopeProductionStatus::Pending),
            'canStartWork' => ! $repairOrder->isTerminal()
                && ((bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value) || (bool) $request->user()?->can(ArkCapability::ProductionAccess->value)),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
        ]);
    }

    public function payment(Request $request, RepairOrder $repairOrder, BalanceDueCalculator $balanceDue, RepairOrderConcurrency $concurrency, EstimateTotalsCalculator $calculator): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'concerns.lines', 'lines', 'estimateDocuments']);
        $balance = $balanceDue->forRepairOrder($repairOrder);
        $totals = $calculator->totalsFor($repairOrder);

        return view('operations.repair-orders.visit-payment', [
            'repairOrder' => $repairOrder,
            'balance' => $balance,
            'totals' => $totals,
            'approvedTotals' => $calculator->approvedTotalsForRead($repairOrder),
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
            'financialIntent' => (string) Str::uuid(),
            'methods' => array_merge(
                [['key' => 'cash', 'label' => 'Cash']],
                ManualPaymentMethods::current(),
            ),
            'canRecordPayment' => (bool) $request->user()?->can(ArkCapability::RepairOrdersCloseout->value),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
        ]);
    }

    public function complete(Request $request, RepairOrder $repairOrder, BalanceDueCalculator $balanceDue): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'concerns', 'estimateDocuments', 'appointments.serviceTruck', 'appointments.technician', 'appointments.workstation']);
        $balance = $balanceDue->forRepairOrder($repairOrder);
        $issuedInvoice = $repairOrder->estimateDocuments
            ->first(fn (EstimateDocument $document): bool => $document->isIssuedInvoice());
        $jobs = $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved);
        $verified = $jobs->isNotEmpty() && $jobs->every(fn (RepairOrderConcern $concern): bool => $concern->productionStatus() === ScopeProductionStatus::Completed);

        return view('operations.repair-orders.visit-complete', [
            'repairOrder' => $repairOrder,
            'balance' => $balance,
            'issuedInvoice' => $issuedInvoice,
            'verified' => $verified,
            'appointment' => $repairOrder->appointments->first(),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
            'canViewEstimates' => (bool) $request->user()?->can(ArkCapability::EstimatesView->value),
        ]);
    }
}
