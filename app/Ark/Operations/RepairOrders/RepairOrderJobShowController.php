<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog;
use App\Ark\Operations\EstimatePricing\EffectiveWarrantyResolver;
use App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Inspections\InspectionCoverageProjection;
use App\Ark\Operations\Inspections\InspectionFindingCardProjection;
use App\Ark\Operations\Inspections\InspectionItem;
use App\Ark\Operations\Inspections\InspectionSummaryProjection;
use App\Ark\Operations\Labor\TechnicianTimeClockProjection;
use App\Ark\Operations\Labor\TechnicianTimeSession;
use App\Ark\Operations\Recommendations\RepairOrderRecommendationsWorkspaceProjection;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Staff\SoloShopOperations;
use App\Ark\Operations\WorkTemplates\AppliedCannedJobDuplicates;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateApplyFingerprint;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\PricingAuthority;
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
        EffectiveWarrantyResolver $warrantyResolver,
        AppliedCannedJobDuplicates $cannedDuplicates,
        SoloShopOperations $soloShop,
    ): View {
        abort_unless($concern->repair_order_id === $repairOrder->id, 404);

        $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'lines', 'concerns', 'appointments', 'estimateDocuments', 'approvalEvents']);
        $concern->load(['lines']);
        $totals = $calculator->totalsFor($repairOrder);
        $approvedTotals = $calculator->approvedTotalsForRead($repairOrder);
        $lines = $concern->lines;
        $laborCents = (int) $lines->where('type', RepairOrderLineType::Labor)->sum('total_cents');
        $partsCents = (int) $lines->where('type', RepairOrderLineType::Part)->sum('total_cents');
        $canEdit = ! $repairOrder->isTerminal()
            && (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value);
        $canManageMileage = (bool) $request->user()?->can(ArkCapability::RepairOrdersManage->value);
        $canCloseout = (bool) $request->user()?->can(ArkCapability::RepairOrdersCloseout->value);
        $canSeeFinancials = (bool) $request->user()?->can(ArkCapability::FinancialView->value);
        $canDestroyLines = $canEdit
            && (bool) $request->user()?->can(ArkCapability::RepairOrdersDestructive->value);
        $balance = $balanceDue->forRepairOrder($repairOrder);
        $settings = ShopSettings::current();
        $mayCustomize = PricingAuthority::allows($request->user())
            || $request->user()?->can('settings.manage') === true;
        $partLines = $lines->where('type', RepairOrderLineType::Part);
        $unknownCost = $partLines->contains(fn (RepairOrderLine $line): bool => $line->profitabilityIsUnknown() || $line->part_cost_cents === null);
        $partsCostCents = $unknownCost
            ? null
            : (int) $partLines->sum(fn (RepairOrderLine $line): int => (int) round(((float) $line->quantity) * (int) $line->part_cost_cents));
        $partsMarginCents = $partsCostCents === null ? null : $partsCents - $partsCostCents;
        $issuedInvoice = $repairOrder->estimateDocuments
            ->first(fn (EstimateDocument $document): bool => $document->isIssuedInvoice());
        $recordedFindings = InspectionItem::query()
            ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
            ->with(['measurements', 'photos'])
            ->orderBy('id')
            ->get()
            ->filter(fn (InspectionItem $item): bool => InspectionFindingCardProjection::isRecorded($item))
            ->map(fn (InspectionItem $item): array => InspectionFindingCardProjection::forItem($item, $repairOrder))
            ->values();
        $concern->setRelation('repairOrder', $repairOrder);
        $effectiveWarranty = $warrantyResolver->forConcern($concern);
        $cannedQuery = trim((string) $request->query('canned_q', ''));
        $cannedJobs = collect();
        $cannedPreview = null;
        if ($canEdit) {
            $cannedJobs = WorkTemplate::query()
                ->active()
                ->librarySearch($cannedQuery)
                ->orderBy('position')
                ->orderBy('title')
                ->orderBy('id')
                ->limit(25)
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

        $findings = InspectionSummaryProjection::for($repairOrder)['findings'];
        $linkedFindings = $findings->where('concern_id', $concern->id)->values();

        return view('operations.repair-orders.job', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'lines' => $lines,
            'totals' => $totals,
            'laborCents' => $laborCents,
            'partsCents' => $partsCents,
            'jobSubtotalCents' => $totals->concernSubtotalCents($concern->id),
            'approvedTotals' => $approvedTotals,
            'canEdit' => $canEdit,
            'canManageMileage' => $canManageMileage,
            'canCloseout' => $canCloseout,
            'inspectionCoverage' => InspectionCoverageProjection::for($repairOrder, $request->user()),
            'recordedFindingCount' => $recordedFindings->count(),
            'recordedFindings' => $recordedFindings,
            'canUseTimeClock' => TechnicianTimeClockProjection::canAccess($request->user()),
            'jobClock' => $this->jobClock($request, $repairOrder),
            'jobFindings' => $linkedFindings->isNotEmpty() ? $linkedFindings : $findings,
            'issuedInvoice' => $issuedInvoice,
            'advisorName' => $repairOrder->serviceAdvisorName(),
            'canSeeFinancials' => $canSeeFinancials,
            'canDestroyLines' => $canDestroyLines,
            'partsCostCents' => $partsCostCents,
            'partsMarginCents' => $partsMarginCents,
            'unknownCost' => $unknownCost,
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
            'financialOptions' => app(LineFinancialOptionsPresenter::class)->forLine(
                $repairOrder,
                $concern,
                null,
                $settings,
                $mayCustomize,
            ),
            'billingOptions' => CanonicalBillingClassCatalog::selectableForConcerns($settings),
            'visitAppointment' => $repairOrder->appointments->first(),
            'effectiveWarranty' => $effectiveWarranty,
            'warrantyClaimReference' => trim((string) ($repairOrder->warranty_claim_reference ?? '')),
            'recommendationWorkspace' => RepairOrderRecommendationsWorkspaceProjection::for($repairOrder, $request->user()),
            'cannedQuery' => $cannedQuery,
            'cannedJobs' => $cannedJobs,
            'cannedPreview' => $cannedPreview,
            'laborCategories' => $settings->activeLaborCategories(),
            'defaultLaborCategoryKey' => $settings->defaultLaborCategory()['key'],
            'technicians' => $soloShop->assignableTechnicians(),
        ]);
    }

    /**
     * Time clock of the assigned technician when the viewer may see it, otherwise the viewer's own.
     *
     * @return array{url: string, label: string, seconds: ?int}|null
     */
    private function jobClock(Request $request, RepairOrder $repairOrder): ?array
    {
        $viewer = $request->user();
        if (! TechnicianTimeClockProjection::canAccess($viewer)) {
            return null;
        }

        $assigned = $repairOrder->assignedTechnician;
        $forStaff = $assigned !== null && $assigned->id !== $viewer->id
            && TechnicianTimeClockProjection::canBeClocked($assigned)
            && (TechnicianTimeClockProjection::canManage($viewer) || TechnicianTimeClockProjection::canPunchForStaff($viewer));
        $subject = $forStaff ? $assigned : $viewer;
        $session = TechnicianTimeSession::openForTechnician((int) $subject->id);

        return [
            'url' => $forStaff ? route('operations.time-clock.staff', $assigned) : route('operations.time-clock.index'),
            'label' => match (true) {
                $session === null => 'Clocked out',
                $session->isOpen() => 'Time clock',
                default => 'Needs review',
            },
            'seconds' => $session?->isOpen() ? $session->elapsedSeconds() : null,
        ];
    }
}
