<?php

namespace App\Ark\Operations\Recommendations;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Inspections\InspectionFindingCardProjection;
use App\Ark\Operations\Inspections\InspectionItem;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use App\Ark\Operations\WorkTemplates\AppliedCannedJobDuplicates;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateApplyFingerprint;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Focused recommendation, preview, approval, and verification screens.
 * Reuses existing recommendation, estimate, portal, and production records.
 */
final class RepairOrderRecommendationFlowController
{
    public function add(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        RepairOrderConcurrency $concurrency,
        AppliedCannedJobDuplicates $cannedDuplicates,
    ): View {
        abort_unless((int) $concern->repair_order_id === (int) $repairOrder->id, 404);
        $repairOrder->loadMissing(['customer', 'vehicle']);

        $findings = InspectionItem::query()
            ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
            ->with(['measurements', 'photos', 'recommendations'])
            ->orderBy('id')
            ->get()
            ->filter(fn (InspectionItem $item): bool => InspectionFindingCardProjection::isRecorded($item))
            ->map(function (InspectionItem $item) use ($repairOrder): array {
                $card = InspectionFindingCardProjection::forItem($item, $repairOrder);
                $existing = $item->recommendations
                    ->first(fn (Recommendation $recommendation): bool => $recommendation->isOpen());
                $card['existing_recommendation_id'] = $existing?->id;
                $card['existing_recommendation_title'] = $existing?->title;

                return $card;
            })
            ->values();

        $workspace = RepairOrderRecommendationsWorkspaceProjection::for($repairOrder, $request->user());
        $deferred = collect($workspace['recommendations'])
            ->filter(fn (array $row): bool => ($row['last_decision_type'] ?? null) === 'deferred')
            ->values();

        $canEdit = ! $repairOrder->isTerminal()
            && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value);
        $cannedJobs = collect();
        $cannedPreview = null;
        if ($canEdit) {
            $cannedJobs = WorkTemplate::query()
                ->active()
                ->orderBy('position')
                ->orderBy('title')
                ->limit(12)
                ->get(['id', 'title', 'description', 'lock_version']);
            if ($request->filled('canned')) {
                $template = WorkTemplate::query()->active()->with('lines')->find($request->integer('canned'));
                if ($template instanceof WorkTemplate) {
                    $cannedPreview = [
                        'template' => $template,
                        'lock_version' => (int) ($template->lock_version ?? 0),
                        'preview_fingerprint' => WorkTemplateApplyFingerprint::for($template),
                        'duplicates' => $cannedDuplicates->preview($repairOrder, $template),
                    ];
                }
            }
        }

        return view('operations.repair-orders.recommendation-add', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'findings' => $findings,
            'recommendations' => $workspace['recommendations'],
            'deferred' => $deferred,
            'cannedJobs' => $cannedJobs,
            'cannedPreview' => $cannedPreview,
            'canEdit' => $canEdit,
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
            'advisorName' => $repairOrder->serviceAdvisorName(),
        ]);
    }

    public function finding(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        InspectionItem $item,
    ): View {
        abort_unless((int) $concern->repair_order_id === (int) $repairOrder->id, 404);
        $item->loadMissing(['inspection', 'measurements', 'photos', 'recommendations']);
        abort_unless((int) $item->inspection?->repair_order_id === (int) $repairOrder->id, 404);

        $repairOrder->loadMissing(['customer', 'vehicle']);
        $card = InspectionFindingCardProjection::forItem($item, $repairOrder);
        $existing = $item->recommendations
            ->first(fn (Recommendation $recommendation): bool => $recommendation->isOpen());

        return view('operations.repair-orders.recommendation-finding', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'item' => $item,
            'finding' => $card,
            'existing' => $existing,
            'canEdit' => ! $repairOrder->isTerminal()
                && (
                    (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value)
                    || (bool) $request->user()?->can(ArkCapability::RepairOrdersLifecycle->value)
                ),
            'advisorName' => $repairOrder->serviceAdvisorName(),
            'urgencies' => RecommendationUrgency::cases(),
        ]);
    }

    public function review(Request $request, RepairOrder $repairOrder, Recommendation $recommendation): View
    {
        $this->abortUnlessOnRepairOrder($repairOrder, $recommendation);
        $repairOrder->loadMissing(['customer', 'vehicle']);
        $recommendation->loadMissing(['originatingInspectionItem.photos', 'originatingInspectionItem.measurements', 'followUpOwner']);
        $concern = RepairOrderRecommendationReturn::concern($request, $repairOrder);
        $row = RepairOrderRecommendationsWorkspaceProjection::row(
            $recommendation,
            $repairOrder,
            $repairOrder->resolvedMileageIn(),
        );

        return view('operations.repair-orders.recommendation-review', [
            'repairOrder' => $repairOrder,
            'recommendation' => $recommendation,
            'row' => $row,
            'concern' => $concern,
            'advisorName' => $repairOrder->serviceAdvisorName(),
            'canEdit' => ! $repairOrder->isTerminal()
                && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value),
        ]);
    }

    public function advisor(Request $request, RepairOrder $repairOrder, Recommendation $recommendation): View
    {
        $this->abortUnlessOnRepairOrder($repairOrder, $recommendation);
        $repairOrder->loadMissing(['customer', 'vehicle']);
        $recommendation->loadMissing(['originatingInspectionItem.photos', 'originatingInspectionItem.measurements']);
        $row = RepairOrderRecommendationsWorkspaceProjection::row(
            $recommendation,
            $repairOrder,
            $repairOrder->resolvedMileageIn(),
        );

        return view('operations.repair-orders.recommendation-advisor', [
            'repairOrder' => $repairOrder,
            'recommendation' => $recommendation,
            'row' => $row,
            'concern' => RepairOrderRecommendationReturn::concern($request, $repairOrder),
            'canEdit' => ! $repairOrder->isTerminal()
                && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value),
        ]);
    }

    public function addon(
        Request $request,
        RepairOrder $repairOrder,
        Recommendation $recommendation,
        EstimateTotalsCalculator $calculator,
    ): View {
        $this->abortUnlessOnRepairOrder($repairOrder, $recommendation);
        $repairOrder->loadMissing(['customer', 'vehicle', 'concerns.lines']);
        $recommendation->loadMissing(['estimateLinks', 'originatingConcern.lines']);
        $totals = $calculator->totalsFor($repairOrder);
        $approvedTotals = $calculator->approvedTotalsForRead($repairOrder);
        $row = RepairOrderRecommendationsWorkspaceProjection::row(
            $recommendation,
            $repairOrder,
            $repairOrder->resolvedMileageIn(),
        );
        $proposedConcern = null;
        if (filled($row['current_concern_id'] ?? null)) {
            $proposedConcern = $repairOrder->concerns->firstWhere('id', (int) $row['current_concern_id']);
        }

        return view('operations.repair-orders.recommendation-addon', [
            'repairOrder' => $repairOrder,
            'recommendation' => $recommendation,
            'row' => $row,
            'concern' => RepairOrderRecommendationReturn::concern($request, $repairOrder),
            'proposedConcern' => $proposedConcern,
            'totals' => $totals,
            'approvedTotals' => $approvedTotals,
            'canEdit' => ! $repairOrder->isTerminal()
                && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
        ]);
    }

    public function followUp(Request $request, RepairOrder $repairOrder, Recommendation $recommendation, EstimateTotalsCalculator $calculator): View
    {
        $this->abortUnlessOnRepairOrder($repairOrder, $recommendation);
        $repairOrder->loadMissing(['customer', 'vehicle']);
        $row = RepairOrderRecommendationsWorkspaceProjection::row(
            $recommendation,
            $repairOrder,
            $repairOrder->resolvedMileageIn(),
        );
        $concern = ! empty($row['current_concern_id'])
            ? RepairOrderConcern::query()->find($row['current_concern_id'])
            : null;
        $recordedStatus = $row['last_decision']
            ?? $concern?->disposition?->label()
            ?? $recommendation->lifecycle->label();

        return view('operations.repair-orders.recommendation-follow-up', [
            'repairOrder' => $repairOrder,
            'recommendation' => $recommendation,
            'row' => $row,
            'recordedStatus' => $recordedStatus,
            'approvedTotals' => $calculator->approvedTotalsForRead($repairOrder),
            'canEdit' => ! $repairOrder->isTerminal()
                && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
        ]);
    }

    public function customerPreview(Request $request, RepairOrder $repairOrder, EstimateTotalsCalculator $calculator): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'concerns.lines']);
        $totals = $calculator->totalsFor($repairOrder);
        $approvedTotals = $calculator->approvedTotalsForRead($repairOrder);
        $approved = $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved)
            ->sortBy('position');
        $proposed = $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => in_array($concern->disposition, [
                RepairOrderConcernDisposition::Recommended,
                RepairOrderConcernDisposition::Draft,
            ], true))
            ->sortBy('position');

        return view('operations.repair-orders.customer-preview', [
            'repairOrder' => $repairOrder,
            'approved' => $approved,
            'proposed' => $proposed,
            'totals' => $totals,
            'approvedTotals' => $approvedTotals,
            'hasLines' => $repairOrder->lines()->exists(),
        ]);
    }

    public function approved(Request $request, RepairOrder $repairOrder, RepairOrderConcern $concern, EstimateTotalsCalculator $calculator): View
    {
        abort_unless((int) $concern->repair_order_id === (int) $repairOrder->id, 404);
        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'approvalEvents', 'concerns', 'appointments.workstation']);
        $concern->load('lines');

        return view('operations.repair-orders.job-approved', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'totals' => $calculator->totalsFor($repairOrder),
            'approvedTotals' => $calculator->approvedTotalsForRead($repairOrder),
            'canSeeFinancials' => (bool) $request->user()?->can(ArkCapability::FinancialView->value),
        ]);
    }

    public function verification(Request $request, RepairOrder $repairOrder): View
    {
        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'appointments.workstation', 'appointments.serviceTruck', 'concerns.lines']);
        $findings = InspectionItem::query()
            ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
            ->with(['measurements', 'photos'])
            ->orderBy('id')
            ->get()
            ->filter(fn (InspectionItem $item): bool => InspectionFindingCardProjection::isRecorded($item))
            ->map(fn (InspectionItem $item): array => InspectionFindingCardProjection::forItem($item, $repairOrder))
            ->values();

        $jobs = $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved)
            ->sortBy('position');
        if ($jobs->isEmpty()) {
            $jobs = $repairOrder->concerns->sortBy('position');
        }

        return view('operations.repair-orders.repair-verification', [
            'repairOrder' => $repairOrder,
            'jobs' => $jobs,
            'findings' => $findings,
        ]);
    }

    private function abortUnlessOnRepairOrder(RepairOrder $repairOrder, Recommendation $recommendation): void
    {
        abort_unless(
            (int) $recommendation->vehicle_id === (int) $repairOrder->vehicle_id
            && (int) $recommendation->customer_id === (int) $repairOrder->customer_id,
            404,
        );
    }
}
