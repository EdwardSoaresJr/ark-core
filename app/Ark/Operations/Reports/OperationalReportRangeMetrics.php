<?php

namespace App\Ark\Operations\Reports;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Labor\ShopOverheadSnapshot;
use App\Ark\Operations\RepairOrders\PartProcurementState;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Reports\Standards\ReportingStandardsV1;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\ShopExcellence\ShopExcellenceTargets;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OperationalReportRangeMetrics
{
    /** @var array<string, int>|null */
    private ?array $postedComponents = null;

    /** @var array{sales_cents: int, tax_cents: int, total_cents: int, lines_match: bool}|null */
    private ?array $postedInvoice = null;

    /** @var Collection<int, RepairOrder>|null */
    private ?Collection $unpaidReadyPickupRepairOrders = null;

    public function __construct(
        private readonly Carbon $from,
        private readonly Carbon $to,
    ) {}

    /**
     * @return list<array{label: string, value: string, hint: string, tone: 'good'|'warn'|null}>
     */
    public function kpis(): array
    {
        $targets = ShopExcellenceTargets::current();
        $postedCount = $this->postedCount();
        $components = $this->components();
        $invoice = $this->postedInvoice();
        $salesCents = $invoice['sales_cents'];
        $cashCollectedCents = $this->cashCollectedCents();
        $aroCents = ReportingStandardsV1::aroCents($salesCents, $postedCount);
        $unpaidPickupCount = $this->unpaidPickupCount();
        $unpaidPickupCents = $this->unpaidPickupCents();
        $laborSoldCents = $this->laborSoldCents();
        $laborHours = $this->laborHours();
        $partsGpCents = $this->partsGrossProfitCents();
        $partsSalesCents = $this->partsSalesCents();
        $feesSoldCents = $this->feesSoldCents();
        $partsComplete = $invoice['lines_match'] && $components['parts_sales_missing_cost_cents'] === 0;
        $laborComplete = $invoice['lines_match'] && $components['labor_sales_missing_cost_cents'] === 0;
        $partsMarginPercent = $partsComplete ? $this->marginPercent($partsGpCents, $partsSalesCents) : null;
        $laborCostCents = $this->laborCostCents();
        $laborGpCents = ($laborSoldCents - $components['labor_sales_missing_cost_cents']) - $laborCostCents;
        $laborMarginPercent = $laborComplete ? $this->marginPercent($laborGpCents, $laborSoldCents) : null;
        $effectiveLaborRateCents = $laborHours > 0 ? (int) round($laborSoldCents / $laborHours) : null;
        $laborRateComplete = ! ($laborSoldCents > 0 && $laborHours <= 0);
        $mix = $this->partsLaborMixLabel($laborSoldCents, $partsSalesCents);
        $laborMixPercent = $this->laborMixPercent($laborSoldCents, $partsSalesCents);
        $deferredCents = $this->deferredOpportunityCents();
        $elrFloor = $targets['effective_labor_rate_floor_cents'] ?? $targets['posted_labor_rate_cents'];

        return [
            $this->kpi('Posted invoice sales', $this->money($salesCents), 'Frozen invoice, before tax'),
            $this->kpi('Invoice total', $this->money($invoice['total_cents']), 'Frozen invoice sales plus tax'),
            $this->kpi('Write-offs', $this->money($this->writeOffCents()), 'Recorded write-offs. Not a reduction of posted invoice sales.'),
            $this->kpi('Cash Collected', $this->money($cashCollectedCents), 'Receipts minus refunds'),
            $this->kpi('Car count', (string) $postedCount, 'Posted repair orders'),
            $this->kpi(
                'ARO',
                $postedCount > 0 ? $this->money($aroCents) : 'n/a',
                'Posted invoice sales ÷ car count · target '.$this->money($targets['aro_target_cents']),
                ShopExcellenceTargets::toneForMinimum($postedCount > 0 ? $aroCents : null, $targets['aro_target_cents']),
            ),
            $this->kpi('Unpaid Pickups', $this->money($unpaidPickupCents), $unpaidPickupCount.' awaiting collection'),
            $this->kpi('Labor sales', $this->money($laborSoldCents), number_format($laborHours, 1).' billed hours'),
            $this->kpi('Parts sales', $this->money($partsSalesCents), 'Posted parts, before tax'),
            $this->kpi(
                'Effective labor rate',
                $laborRateComplete
                    ? ($effectiveLaborRateCents !== null ? $this->money($effectiveLaborRateCents).'/hr' : 'n/a')
                    : ReportingStandardsV1::INCOMPLETE_DATA,
                'Labor sales ÷ billed hours'.($elrFloor !== null ? ' · floor '.$this->money($elrFloor).'/hr' : ''),
                $laborRateComplete ? ShopExcellenceTargets::toneForMinimum($effectiveLaborRateCents, $elrFloor) : null,
            ),
            $this->kpi(
                'Parts gross profit margin',
                ReportingStandardsV1::percentOrIncomplete($partsComplete, $partsMarginPercent),
                $this->matchedCostHint(
                    $invoice['lines_match'],
                    $components['parts_sales_missing_cost_cents'],
                    'parts sales have no cost',
                    'Parts sales − parts cost · target '.$targets['parts_margin_target_percent'].'%',
                ),
                $partsComplete ? ShopExcellenceTargets::toneForMinimumPercent($partsMarginPercent, $targets['parts_margin_target_percent']) : null,
            ),
            $this->kpi(
                'Labor gross profit margin',
                ReportingStandardsV1::percentOrIncomplete($laborComplete, $laborMarginPercent),
                $this->matchedCostHint(
                    $invoice['lines_match'],
                    $components['labor_sales_missing_cost_cents'],
                    'labor sales have no loaded cost',
                    $laborCostCents > 0 ? 'Labor sales − loaded labor cost' : 'Assign a loaded labor cost to measure this',
                ),
            ),
            $this->kpi(
                'Parts/Labor Mix',
                $mix,
                'target '.$targets['parts_sales_target_percent'].'/'.$targets['labor_sales_target_percent'].' sales',
                ShopExcellenceTargets::toneForMixPercent($laborMixPercent, $targets['labor_sales_target_percent']),
            ),
            $this->kpi(
                'Parts gross profit',
                $partsComplete ? $this->money($partsGpCents) : ReportingStandardsV1::INCOMPLETE_DATA,
                $this->matchedCostHint(
                    $invoice['lines_match'],
                    $components['parts_sales_missing_cost_cents'],
                    'parts sales have no cost',
                    'Parts sales − parts cost',
                ),
            ),
            $this->kpi('Fees Sold', $this->money($feesSoldCents), 'shop fees and supplies on posted ROs'),
            $this->kpi('Deferred Opportunity', $this->money($deferredCents), 'deferred work'),
        ];
    }

    /**
     * Owner day-review KPIs - executive pulse plus margin, pipeline, and break-even supplements.
     *
     * @return list<array{label: string, value: string, hint: string, tone: 'good'|'warn'|null}>
     */
    public function dayReviewKpis(): array
    {
        $components = $this->components();
        $laborSoldCents = $this->laborSoldCents();
        $laborCostCents = $this->laborCostCents();
        $laborGpCents = ($laborSoldCents - $components['labor_sales_missing_cost_cents']) - $laborCostCents;
        $costsComplete = $this->postedCostsAreMatched();
        $closedGpCents = $this->postedGrossProfitCents();
        $salesCents = $this->postedInvoice()['sales_cents'];
        $grossMarginPercent = $closedGpCents !== null ? $this->marginPercent($closedGpCents, $salesCents) : null;
        $backorderedCount = $this->backorderedRepairOrderCount();
        $deferredRoCount = $this->dispositionRepairOrderCount(RepairOrderConcernDisposition::Deferred);
        $efficiencyPercent = $this->shopEfficiencyPercent();
        $breakEven = $this->breakEvenSummary();
        $targets = ShopExcellenceTargets::current();
        $postedCount = $this->postedCount();
        $postedRateCents = $targets['posted_labor_rate_cents'];

        $supplemental = [
            $this->kpi(
                'Closed GP',
                $closedGpCents !== null ? $this->money($closedGpCents) : ReportingStandardsV1::INCOMPLETE_DATA,
                $costsComplete ? 'Posted invoice sales minus matched cost' : 'Cost cannot be matched to the posted invoice.',
            ),
            $this->kpi(
                'Gross profit margin',
                ReportingStandardsV1::percentOrIncomplete($costsComplete, $grossMarginPercent),
                $costsComplete ? 'Gross profit ÷ posted invoice sales' : 'Cost cannot be matched to the posted invoice.',
            ),
            $this->kpi(
                'Labor GP',
                $this->postedInvoice()['lines_match'] && $components['labor_sales_missing_cost_cents'] === 0
                    ? $this->money($laborGpCents)
                    : ReportingStandardsV1::INCOMPLETE_DATA,
                $this->matchedCostHint(
                    $this->postedInvoice()['lines_match'],
                    $components['labor_sales_missing_cost_cents'],
                    'labor sales have no loaded cost',
                    'Labor sales − loaded labor cost',
                ),
            ),
            $this->kpi(
                'RO Pipeline',
                $this->money($this->totalValueCents()),
                $this->carCount().' ROs · open + closed value',
            ),
            $this->kpi(
                'Backordered ROs',
                (string) $backorderedCount,
                $backorderedCount > 0 ? 'approved parts waiting on vendor' : 'no procurement blockers',
            ),
            $this->kpi(
                'Deferred ROs',
                (string) $deferredRoCount,
                $deferredRoCount > 0 ? 'ROs with deferred concerns' : 'no deferred write-ups',
            ),
            $this->kpi(
                'Labor productivity',
                $efficiencyPercent !== null ? $efficiencyPercent.'%' : ($this->laborHours() > 0 ? ReportingStandardsV1::INCOMPLETE_DATA : 'n/a'),
                'Billed hours ÷ available hours',
            ),
        ];

        if ($breakEven !== null) {
            $supplemental[] = $this->kpi(
                'Break-even Gap',
                $breakEven['surplus_label'],
                $breakEven['posture'],
                $breakEven['tone'],
            );
            $supplemental[] = $this->kpi(
                'Prorated fixed',
                $breakEven['prorated_fixed_label'],
                $breakEven['range_days'].' days · monthly '.$breakEven['monthly_fixed_label'],
            );
        } else {
            $supplemental[] = $this->kpi(
                'Break-even Gap',
                'n/a',
                'Add monthly fixed costs in Owner Targets',
            );
        }

        $supplemental[] = $this->kpi(
            'Closed ROs',
            (string) $postedCount,
            $postedCount > 0 ? 'posted sales in range' : 'no posted ROs in range',
        );
        $supplemental[] = $this->kpi(
            'Posted Rate',
            $postedRateCents !== null ? $this->money($postedRateCents).'/hr' : 'n/a',
            'posted labor rate · Owner Targets',
        );

        if ($breakEven !== null && $breakEven['monthly_break_even_sales_label'] !== null) {
            $supplemental[] = $this->kpi(
                'Monthly Break-even',
                $breakEven['monthly_break_even_sales_label'],
                'closed sales needed at current GP margin',
            );
        }

        return array_merge($this->kpis(), $supplemental);
    }

    /** @deprecated Use dayReviewKpis() */
    public function bookendKpis(): array
    {
        return $this->dayReviewKpis();
    }

    /**
     * @return array{label: string, value: string, hint: string, tone: 'good'|'warn'|null}
     */
    private function kpi(string $label, string $value, string $hint, ?string $tone = null): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'hint' => $hint,
            'tone' => $tone,
        ];
    }

    private function marginPercent(int $gpCents, int $salesCents): ?int
    {
        if ($salesCents <= 0) {
            return null;
        }

        return (int) round(($gpCents / $salesCents) * 100);
    }

    private function laborMixPercent(int $laborSalesCents, int $partsSalesCents): ?int
    {
        $total = $laborSalesCents + $partsSalesCents;

        if ($total <= 0) {
            return null;
        }

        return (int) round(($laborSalesCents / $total) * 100);
    }

    private function partsLaborMixLabel(int $laborSalesCents, int $partsSalesCents): string
    {
        $laborPercent = $this->laborMixPercent($laborSalesCents, $partsSalesCents);
        $partsPercent = $laborPercent !== null ? 100 - $laborPercent : null;

        if ($laborPercent === null || $partsPercent === null) {
            return 'n/a';
        }

        return $partsPercent.'% parts · '.$laborPercent.'% labor';
    }

    /**
     * @return list<array{category: string, sales: string, cost: string, gp: string, margin: string}>
     */
    public function financialRows(): array
    {
        $components = $this->components();
        $linesMatch = $this->postedInvoice()['lines_match'];
        $partsComplete = $linesMatch && $components['parts_sales_missing_cost_cents'] === 0;
        $laborComplete = $linesMatch && $components['labor_sales_missing_cost_cents'] === 0;

        return [
            $this->financialCategoryRow('Labor', $components['labor_cents'], $laborComplete ? $this->laborCostCents() : null),
            $this->financialCategoryRow('Parts', $components['parts_cents'], $partsComplete ? $this->partsCostCents() : null),
            $this->financialCategoryRow('Sublet', $components['sublet_cents'], $linesMatch && $components['sublet_cents'] === 0 ? 0 : null),
            $this->financialCategoryRow('Other', $components['fee_cents'], $linesMatch ? 0 : null),
        ];
    }

    /**
     * @return array{category: string, sales: string, cost: string, gp: string, margin: string}
     */
    private function financialCategoryRow(string $category, int $salesCents, ?int $costCents): array
    {
        if ($costCents === null) {
            return [
                'category' => $category,
                'sales' => $this->money($salesCents),
                'cost' => ReportingStandardsV1::INCOMPLETE_DATA,
                'gp' => ReportingStandardsV1::INCOMPLETE_DATA,
                'margin' => ReportingStandardsV1::INCOMPLETE_DATA,
            ];
        }

        $gpCents = $salesCents - $costCents;

        return [
            'category' => $category,
            'sales' => $this->money($salesCents),
            'cost' => $this->money($costCents),
            'gp' => $this->money($gpCents),
            'margin' => ReportingStandardsV1::percentOrIncomplete(true, $this->marginPercent($gpCents, $salesCents)),
        ];
    }

    /**
     * @return list<array{advisor: string, ro_count: int, value: string, approvals: int, deferred: string, unpaid: string}>
     */
    public function advisorRows(): array
    {
        $repairOrders = OperationalReportDateScope::openedBetween(
            RepairOrder::query()->with([
                'encounter.creator',
                'estimateDocuments.creator',
                'concerns.lines',
            ]),
            $this->from,
            $this->to,
        )->get();

        if ($repairOrders->isEmpty()) {
            return [];
        }

        $totalsByRepairOrderId = OperationalReportTotals::totalCentsByRepairOrderId($repairOrders->pluck('id'));
        $unpaidByRepairOrderId = $this->unpaidReadyPickupRepairOrders()
            ->keyBy('id');

        return $repairOrders
            ->groupBy(fn (RepairOrder $repairOrder): string => $repairOrder->serviceAdvisorName() ?? 'Unassigned')
            ->map(function (Collection $group, string $advisor) use ($totalsByRepairOrderId, $unpaidByRepairOrderId): array {
                $valueCents = (int) $group->sum(
                    fn (RepairOrder $repairOrder): int => (int) ($totalsByRepairOrderId[$repairOrder->id] ?? 0),
                );

                $approvals = $group->filter(
                    fn (RepairOrder $repairOrder): bool => $repairOrder->concerns->contains(
                        fn ($concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved,
                    ),
                )->count();

                $deferredCents = (int) $group->sum(function (RepairOrder $repairOrder): int {
                    return (int) $repairOrder->concerns
                        ->where('disposition', RepairOrderConcernDisposition::Deferred)
                        ->sum(fn ($concern): int => (int) $concern->lines->sum('subtotal_cents'));
                });

                $unpaidCents = (int) $group
                    ->filter(fn (RepairOrder $repairOrder): bool => $unpaidByRepairOrderId->has($repairOrder->id))
                    ->sum(fn (RepairOrder $repairOrder): int => (int) ($totalsByRepairOrderId[$repairOrder->id] ?? 0));

                return [
                    'advisor' => $advisor,
                    'ro_count' => $group->count(),
                    'value' => $this->money($valueCents),
                    'approvals' => $approvals,
                    'deferred' => $this->money($deferredCents),
                    'unpaid' => $this->money($unpaidCents),
                ];
            })
            ->sortByDesc('ro_count')
            ->values()
            ->all();
    }

    /**
     * @return list<array{bucket: string, count: int, value: string, next_action: string}>
     */
    public function opportunityRows(): array
    {
        $deferredCount = $this->dispositionRepairOrderCount(RepairOrderConcernDisposition::Deferred);
        $backorderedCount = $this->backorderedRepairOrderCount();

        return [
            [
                'bucket' => 'Deferred work',
                'count' => $deferredCount,
                'value' => $this->money($this->deferredOpportunityCents(RepairOrderConcernDisposition::Deferred)),
                'next_action' => 'Keep visible in customer/vehicle history',
            ],
            [
                'bucket' => 'Backordered parts',
                'count' => $backorderedCount,
                'value' => 'Vendor dependency',
                'next_action' => 'Confirm ETA before bay scheduling',
            ],
        ];
    }

    /**
     * @return Collection<int, array{repair_order_id: int, customer: string, vehicle: string, total: string, closed_at: Carbon|null}>
     */
    public function recentClosures(): Collection
    {
        $closures = $this->postedSalesRepairOrdersQuery()
            ->with([
                'customer:id,first_name,last_name',
                'vehicle:id,year,make,model',
            ])
            ->orderByDesc('posted_at')
            ->latest('id')
            ->limit(8)
            ->get();

        $totalsByRepairOrderId = OperationalReportTotals::soldTotalCentsByRepairOrderId($closures->pluck('id'));

        return $closures->map(fn (RepairOrder $repairOrder): array => [
            'repair_order_id' => $repairOrder->repair_order_id,
            'customer' => $repairOrder->customer->name,
            'vehicle' => $repairOrder->vehicle->display_name,
            'total' => $this->money((int) ($totalsByRepairOrderId[$repairOrder->id] ?? 0)),
            'closed_at' => $repairOrder->posted_at,
        ])->values();
    }

    /**
     * @param  Collection<int, RepairOrder>  $activeRepairOrders
     * @param  Collection<int, int>  $activeLaborCentsByRepairOrder
     * @return list<array{technician: string, assigned: int, active: int, labor: string, hours: string, closed_hours: string, efficiency: string, efficiency_hint: string, blockers: int}>
     */
    public function technicianRows(Collection $activeRepairOrders, Collection $activeLaborCentsByRepairOrder): array
    {
        $closedHoursByTechnician = OperationalReportTotals::closedLaborHoursByTechnicianId($this->from, $this->to);
        $closedLaborCentsByTechnician = OperationalReportTotals::closedLaborSalesCentsByTechnicianId($this->from, $this->to);
        $openDays = OperationalReportDateScope::shopOpenDayCount($this->from, $this->to);

        $technicianIds = $closedHoursByTechnician->keys()
            ->merge($activeRepairOrders->pluck('assigned_technician_id')->filter())
            ->unique()
            ->values();

        $technicians = User::query()
            ->active()
            ->whereHas('roles', fn ($query) => $query->where('name', ArkRole::Technician->value))
            ->orderBy('name')
            ->get(['id', 'name', 'workday_hours']);

        $technicianIds = $technicianIds
            ->merge($technicians->pluck('id'))
            ->unique()
            ->values();

        $activeByTechnicianId = $activeRepairOrders
            ->filter(fn (RepairOrder $repairOrder): bool => $repairOrder->assigned_technician_id !== null)
            ->groupBy('assigned_technician_id');

        $techniciansById = $technicians->keyBy('id');

        $rows = $technicianIds
            ->map(function (int $technicianId) use (
                $activeByTechnicianId,
                $closedHoursByTechnician,
                $closedLaborCentsByTechnician,
                $techniciansById,
                $openDays,
            ): ?array {
                $technician = $techniciansById->get($technicianId)
                    ?? User::query()->find($technicianId, ['id', 'name', 'workday_hours']);

                if ($technician === null) {
                    return null;
                }

                $queueOrders = $activeByTechnicianId->get($technicianId, collect());
                $closedHours = (float) ($closedHoursByTechnician[$technicianId] ?? 0);
                $capacityHours = $openDays > 0 ? $openDays * $technician->effectiveWorkdayHours() : 0.0;
                $efficiencyPercent = $capacityHours > 0
                    ? (int) round(($closedHours / $capacityHours) * 100)
                    : null;

                return [
                    'technician' => $technician->name,
                    'assigned' => $queueOrders->count(),
                    'active' => $queueOrders->where('status', RepairOrderStatus::InProgress)->count(),
                    'labor' => $this->money((int) ($closedLaborCentsByTechnician[$technicianId] ?? 0)),
                    'hours' => $this->formatHours($this->queueLaborHours($queueOrders)),
                    'closed_hours' => $this->formatHours($closedHours),
                    'efficiency' => $efficiencyPercent !== null ? $efficiencyPercent.'%' : 'n/a',
                    'efficiency_hint' => $capacityHours > 0
                        ? $this->formatHours($closedHours).' billed / '.$this->formatHours($capacityHours).' hr capacity'
                        : 'No shop open days in range',
                    'blockers' => $queueOrders->filter(fn (RepairOrder $repairOrder): bool => $repairOrder->hasUnresolvedApprovedParts())->count(),
                ];
            })
            ->filter()
            ->sortBy('technician')
            ->values();

        $unassignedOrders = $activeRepairOrders->whereNull('assigned_technician_id');

        if ($unassignedOrders->isNotEmpty()) {
            $rows->push([
                'technician' => 'Unassigned',
                'assigned' => $unassignedOrders->count(),
                'active' => $unassignedOrders->where('status', RepairOrderStatus::InProgress)->count(),
                'labor' => $this->money((int) $unassignedOrders->sum(
                    fn (RepairOrder $repairOrder): int => (int) ($activeLaborCentsByRepairOrder[$repairOrder->id] ?? 0),
                )),
                'hours' => $this->formatHours($this->queueLaborHours($unassignedOrders)),
                'closed_hours' => '0.0',
                'efficiency' => 'n/a',
                'efficiency_hint' => 'Assign technician on closed ROs for efficiency',
                'blockers' => $unassignedOrders->filter(fn (RepairOrder $repairOrder): bool => $repairOrder->hasUnresolvedApprovedParts())->count(),
            ]);
        }

        if ($rows->isEmpty()) {
            return [[
                'technician' => 'Unassigned',
                'assigned' => 0,
                'active' => 0,
                'labor' => '$0.00',
                'hours' => '0.0',
                'closed_hours' => '0.0',
                'efficiency' => 'n/a',
                'efficiency_hint' => 'No technician production in range',
                'blockers' => 0,
            ]];
        }

        return $rows->all();
    }

    /**
     * @param  Collection<int, RepairOrder>  $repairOrders
     */
    private function queueLaborHours(Collection $repairOrders): float
    {
        return (float) $repairOrders
            ->flatMap(fn (RepairOrder $repairOrder): Collection => $repairOrder->lines)
            ->filter(fn (RepairOrderLine $line): bool => $line->type === RepairOrderLineType::Labor)
            ->sum(fn (RepairOrderLine $line): float => (float) $line->quantity);
    }

    private function formatHours(float $hours): string
    {
        return number_format($hours, 1);
    }

    private function carCount(): int
    {
        return OperationalReportDateScope::openedBetween(RepairOrder::query(), $this->from, $this->to)->count();
    }

    private function postedCount(): int
    {
        return $this->postedSalesRepairOrdersQuery()->count();
    }

    private function postedSalesCents(): int
    {
        return OperationalReportTotals::postedSalesCents(
            $this->postedSalesRepairOrdersQuery()->pluck('id'),
        );
    }

    private function cashCollectedCents(): int
    {
        return OperationalReportTotals::cashCollectedCents($this->from, $this->to);
    }

    /**
     * Posted sales in range (end-of-day repair-order summary).
     *
     * @return Builder<RepairOrder>
     */
    private function postedSalesRepairOrdersQuery(): Builder
    {
        return OperationalReportDateScope::salesPostedBetween(RepairOrder::query(), $this->from, $this->to);
    }

    /** @deprecated Use postedSalesRepairOrdersQuery() */
    private function completedClosedRepairOrdersQuery(): Builder
    {
        return $this->postedSalesRepairOrdersQuery();
    }

    /** @deprecated Use postedSalesCents() */
    private function closedSalesCents(): int
    {
        return $this->postedSalesCents();
    }

    /** @deprecated Use postedCount() */
    private function closedCount(): int
    {
        return $this->postedCount();
    }

    private function totalValueCents(): int
    {
        $repairOrderIds = OperationalReportDateScope::openedBetween(
            RepairOrder::query(),
            $this->from,
            $this->to,
        )->pluck('id');

        return OperationalReportTotals::sumTotalCents($repairOrderIds);
    }

    private function approvedRepairOrderCount(): int
    {
        return (int) OperationalReportDateScope::openedBetween(RepairOrder::query(), $this->from, $this->to)
            ->whereHas('concerns', fn ($query) => $query->where('disposition', RepairOrderConcernDisposition::Approved))
            ->count();
    }

    private function unpaidPickupCount(): int
    {
        return $this->unpaidReadyPickupRepairOrders()->count();
    }

    private function unpaidPickupCents(): int
    {
        return OperationalReportTotals::sumCollectibleCentsFor(
            $this->unpaidReadyPickupRepairOrders(),
        );
    }

    /**
     * @return Collection<int, RepairOrder>
     */
    private function unpaidReadyPickupRepairOrders(): Collection
    {
        return $this->unpaidReadyPickupRepairOrders ??= $this->resolveUnpaidReadyPickupRepairOrders();
    }

    /**
     * Paid exclusion matches RepairOrder::isPaid() / BalanceDueResult::isPaid()
     * (issued invoice with zero balance due). Balances are batched once.
     *
     * @return Collection<int, RepairOrder>
     */
    private function resolveUnpaidReadyPickupRepairOrders(): Collection
    {
        $repairOrders = RepairOrder::query()
            ->tap(fn ($query) => OperationalReportDateScope::applyTrustworthyDataFloor($query))
            ->where('status', RepairOrderStatus::ReadyPickup)
            ->get();

        $balances = app(BalanceDueCalculator::class)->mapForRepairOrders($repairOrders);

        return $repairOrders
            ->filter(fn (RepairOrder $repairOrder): bool => ($balances[$repairOrder->id] ?? null)?->isPaid() !== true)
            ->values();
    }

    public function postedInvoiceSalesCents(): int
    {
        return $this->postedInvoice()['sales_cents'];
    }

    public function postedInvoiceTaxCents(): int
    {
        return $this->postedInvoice()['tax_cents'];
    }

    public function postedInvoiceTotalCents(): int
    {
        return $this->postedInvoice()['total_cents'];
    }

    public function writeOffCents(): int
    {
        return OperationalReportTotals::writeOffCents($this->from, $this->to);
    }

    public function postedGrossProfitCents(): ?int
    {
        if (! $this->postedCostsAreMatched()) {
            return null;
        }

        return ReportingStandardsV1::grossProfitCents(
            $this->postedInvoice()['sales_cents'],
            $this->partsCostCents() + $this->laborCostCents(),
        );
    }

    public function postedCostsAreMatched(): bool
    {
        $components = $this->components();

        return $this->postedInvoice()['lines_match']
            && $components['parts_sales_missing_cost_cents'] === 0
            && $components['labor_sales_missing_cost_cents'] === 0
            && $components['sublet_cents'] === 0;
    }

    /**
     * @return array{sales_cents: int, tax_cents: int, total_cents: int, lines_match: bool}
     */
    private function postedInvoice(): array
    {
        return $this->postedInvoice ??= OperationalReportTotals::postedInvoiceFigures($this->from, $this->to);
    }

    private function matchedCostHint(bool $linesMatch, int $missingCents, string $missingLabel, string $completeHint): string
    {
        if (! $linesMatch) {
            return 'Current lines do not match the posted invoice.';
        }

        if ($missingCents > 0) {
            return $this->money($missingCents).' '.$missingLabel;
        }

        return $completeHint;
    }

    /**
     * @return array<string, int>
     */
    private function components(): array
    {
        return $this->postedComponents ??= OperationalReportTotals::postedSalesComponents($this->from, $this->to);
    }

    private function laborSoldCents(): int
    {
        return $this->components()['labor_cents'];
    }

    private function laborHours(): float
    {
        return (float) OperationalReportTotals::postedApprovedLineQuery($this->from, $this->to)
            ->where('repair_order_lines.type', RepairOrderLineType::Labor)
            ->selectRaw('COALESCE(SUM('.OperationalReportTotals::billedHoursSql().'), 0) as hours')
            ->value('hours');
    }

    private function partsSalesCents(): int
    {
        return $this->components()['parts_cents'];
    }

    private function feesSoldCents(): int
    {
        return $this->components()['fee_cents'];
    }

    private function shopEfficiencyPercent(): ?int
    {
        $openDays = OperationalReportDateScope::shopOpenDayCount($this->from, $this->to);

        if ($openDays <= 0) {
            return null;
        }

        $closedHours = (float) OperationalReportTotals::closedLaborHoursByTechnicianId($this->from, $this->to)->sum();

        $capacityHours = (float) User::query()
            ->active()
            ->whereHas('roles', fn ($query) => $query->where('name', ArkRole::Technician->value))
            ->get(['workday_hours'])
            ->sum(fn (User $technician): float => $openDays * $technician->effectiveWorkdayHours());

        if ($capacityHours <= 0) {
            return null;
        }

        return (int) round(($closedHours / $capacityHours) * 100);
    }

    private function partsGrossProfitCents(): int
    {
        return $this->components()['parts_gp_cents'];
    }

    private function laborCostCents(): int
    {
        return OperationalReportTotals::closedLaborCostCents($this->from, $this->to);
    }

    private function deferredOpportunityCents(?RepairOrderConcernDisposition $disposition = null): int
    {
        $query = RepairOrderLine::query()
            ->join('repair_order_concerns', 'repair_order_concerns.id', '=', 'repair_order_lines.repair_order_concern_id')
            ->join('repair_orders', 'repair_orders.id', '=', 'repair_order_lines.repair_order_id')
            ->tap(fn (Builder $builder): Builder => OperationalReportDateScope::applyOpenedBetweenOnJoinedRepairOrders($builder, $this->from, $this->to));

        if ($disposition !== null) {
            $query->where('repair_order_concerns.disposition', $disposition);
        } else {
            $query->where('repair_order_concerns.disposition', RepairOrderConcernDisposition::Deferred);
        }

        return (int) $query->sum('repair_order_lines.subtotal_cents');
    }

    private function dispositionRepairOrderCount(RepairOrderConcernDisposition $disposition): int
    {
        return OperationalReportDateScope::openedBetween(RepairOrder::query(), $this->from, $this->to)
            ->whereHas('concerns', fn ($query) => $query->where('disposition', $disposition))
            ->count();
    }

    private function backorderedRepairOrderCount(): int
    {
        return OperationalReportDateScope::openedBetween(RepairOrder::query(), $this->from, $this->to)
            ->whereExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('repair_order_lines')
                    ->join('repair_order_concerns', 'repair_order_concerns.id', '=', 'repair_order_lines.repair_order_concern_id')
                    ->whereColumn('repair_order_lines.repair_order_id', 'repair_orders.id')
                    ->where('repair_order_lines.type', RepairOrderLineType::Part)
                    ->where('repair_order_lines.procurement_state', PartProcurementState::Backordered)
                    ->where('repair_order_concerns.disposition', RepairOrderConcernDisposition::Approved);
            })
            ->count();
    }

    /**
     * Margin health rows - closed sales truth vs shop targets.
     *
     * @return list<array{metric: string, actual: string, target: string, posture: string, tone: 'good'|'warn'|null, action: string}>
     */
    public function marginHealthRows(): array
    {
        $targets = ShopExcellenceTargets::current();
        $components = $this->components();
        $invoice = $this->postedInvoice();
        $postedCount = $this->postedCount();
        $aroCents = ReportingStandardsV1::aroCents($invoice['sales_cents'], $postedCount);
        $laborSoldCents = $this->laborSoldCents();
        $laborHours = $this->laborHours();
        $partsGpCents = $this->partsGrossProfitCents();
        $partsSalesCents = $this->partsSalesCents();
        $partsComplete = $invoice['lines_match'] && $components['parts_sales_missing_cost_cents'] === 0;
        $laborComplete = $invoice['lines_match'] && $components['labor_sales_missing_cost_cents'] === 0;
        $partsMarginPercent = $partsComplete ? $this->marginPercent($partsGpCents, $partsSalesCents) : null;
        $laborCostCents = $this->laborCostCents();
        $laborGpCents = ($laborSoldCents - $components['labor_sales_missing_cost_cents']) - $laborCostCents;
        $laborMarginPercent = $laborComplete ? $this->marginPercent($laborGpCents, $laborSoldCents) : null;
        $laborRateComplete = ! ($laborSoldCents > 0 && $laborHours <= 0);
        $effectiveLaborRateCents = $laborRateComplete && $laborHours > 0 ? (int) round($laborSoldCents / $laborHours) : null;
        $laborMixPercent = $this->laborMixPercent($laborSoldCents, $partsSalesCents);
        $partsMixPercent = $laborMixPercent !== null ? 100 - $laborMixPercent : null;
        $postedRateCents = $targets['posted_labor_rate_cents'];
        $elrFloor = $targets['effective_labor_rate_floor_cents'] ?? $postedRateCents;

        $rows = [
            $this->marginHealthRow(
                'ARO',
                $postedCount > 0 ? $this->money($aroCents) : 'n/a',
                $this->money($targets['aro_target_cents']),
                $postedCount > 0 ? $this->compareCentsPosture($aroCents, $targets['aro_target_cents']) : 'No repair orders posted in range',
                ShopExcellenceTargets::toneForMinimum($postedCount > 0 ? $aroCents : null, $targets['aro_target_cents']),
                'Posted invoice sales ÷ car count on posted repair orders',
            ),
            $this->marginHealthRow(
                'Effective labor rate',
                $laborRateComplete
                    ? ($effectiveLaborRateCents !== null ? $this->money($effectiveLaborRateCents).'/hr' : 'n/a')
                    : ReportingStandardsV1::INCOMPLETE_DATA,
                $elrFloor !== null ? $this->money($elrFloor).'/hr floor' : 'Set posted rate in targets',
                $this->elrPosture($effectiveLaborRateCents, $postedRateCents, $elrFloor),
                ShopExcellenceTargets::toneForMinimum($effectiveLaborRateCents, $elrFloor),
                'Charge for all diag time; stop free inspections and underpriced menus',
            ),
            $this->marginHealthRow(
                'Posted labor rate',
                $postedRateCents !== null ? $this->money($postedRateCents).'/hr' : 'n/a',
                'Shop Settings default labor category',
                $postedRateCents !== null ? 'Authoritative posted rate' : 'Configure under Financial Rules → Labor',
                null,
                'Raise in small steps at least once per year',
            ),
            $this->marginHealthRow(
                'Parts gross profit margin',
                ReportingStandardsV1::percentOrIncomplete($partsComplete, $partsMarginPercent),
                $targets['parts_margin_target_percent'].'%',
                $partsComplete
                    ? $this->comparePercentPosture($partsMarginPercent, $targets['parts_margin_target_percent'])
                    : $this->matchedCostHint($invoice['lines_match'], $components['parts_sales_missing_cost_cents'], 'parts sales have no cost', ''),
                $partsComplete ? ShopExcellenceTargets::toneForMinimumPercent($partsMarginPercent, $targets['parts_margin_target_percent']) : null,
                'Follow the parts matrix - advisors do not discount margin away',
            ),
            $this->marginHealthRow(
                'Labor gross profit margin',
                ReportingStandardsV1::percentOrIncomplete($laborComplete, $laborMarginPercent),
                'Loaded cost model',
                $laborComplete
                    ? ($laborCostCents > 0 ? 'Closed labor GP on assigned tech cost' : 'Assign labor cost on staff for margin')
                    : $this->matchedCostHint($invoice['lines_match'], $components['labor_sales_missing_cost_cents'], 'labor sales have no loaded cost', ''),
                null,
                'Staff Settings → loaded labor cost per technician',
            ),
            $this->marginHealthRow(
                'Parts / labor sales mix',
                $partsMixPercent !== null && $laborMixPercent !== null
                    ? $partsMixPercent.'% / '.$laborMixPercent.'%'
                    : 'n/a',
                $targets['parts_sales_target_percent'].'% / '.$targets['labor_sales_target_percent'].'%',
                $this->mixPosture($laborMixPercent, $targets['labor_sales_target_percent']),
                ShopExcellenceTargets::toneForMixPercent($laborMixPercent, $targets['labor_sales_target_percent']),
                'Balanced shops target ~45% parts / 55% labor on closed sales',
            ),
        ];

        return $rows;
    }

    /**
     * Management P&L from closed RO truth - not bookkeeper P&L.
     *
     * @return array{
     *     range_days: int,
     *     posted_count: int,
     *     configured_fixed_costs: bool,
     *     pl_lines: list<array{
     *         label: string,
     *         amount: string,
     *         percent: string|null,
     *         indent: bool,
     *         emphasis: 'normal'|'subtotal'|'total'|'benchmark',
     *         tone: 'good'|'warn'|null,
     *         note: string|null
     *     }>,
     *     tax_lines: list<array{
     *         label: string,
     *         amount: string,
     *         source: string,
     *         tone: 'good'|'warn'|null,
     *         note: string|null
     *     }>,
     *     benchmark: array{
     *         net_target_percent: int,
     *         net_target_label: string,
     *         estimated_net_label: string|null,
     *         gap_label: string|null,
     *         tone: 'good'|'warn'|null,
     *         posture: string
     *     }|null,
     *     disclaimer: string
     * }
     */
    public function ownerPlSummary(): array
    {
        $targets = ShopExcellenceTargets::current();
        $rangeDays = OperationalReportDateScope::shopCalendarDayCount($this->from, $this->to);

        $partsSalesCents = $this->partsSalesCents();
        $partsCostCents = $this->partsCostCents();
        $laborSoldCents = $this->laborSoldCents();
        $laborCostCents = $this->laborCostCents();
        $components = $this->components();
        $feesSoldCents = $this->feesSoldCents();
        $invoice = $this->postedInvoice();
        $serviceRevenueCents = $invoice['sales_cents'];
        $costsComplete = $this->postedCostsAreMatched();
        $taxCollectedCents = $invoice['tax_cents'];
        $totalCollectedCents = $this->cashCollectedCents();
        $cashOnPostedRepairOrdersCents = OperationalReportTotals::cashCollectedCentsForRepairOrders(
            $this->postedSalesRepairOrdersQuery()->pluck('id'),
            $this->from,
            $this->to,
        );
        $writeOffCents = $this->writeOffCents();
        $cogsCents = $partsCostCents + $laborCostCents;
        $grossProfitCents = $this->postedGrossProfitCents();
        $grossMarginPercent = $grossProfitCents !== null ? $this->marginPercent($grossProfitCents, $serviceRevenueCents) : null;

        $monthlyFixedCents = ShopExcellenceTargets::monthlyFixedCostsCents();
        $monthlyAdvisorPayrollCents = $this->monthlyAdvisorPayrollCents();
        $proratedFixedCents = $monthlyFixedCents !== null && $monthlyFixedCents > 0
            ? $this->proratedMonthlyCents($monthlyFixedCents, $rangeDays)
            : null;
        $proratedAdvisorPayrollCents = $monthlyAdvisorPayrollCents > 0
            ? $this->proratedMonthlyCents($monthlyAdvisorPayrollCents, $rangeDays)
            : 0;
        $proratedShopFixedCents = $proratedFixedCents !== null
            ? max(0, $proratedFixedCents - $proratedAdvisorPayrollCents)
            : null;
        $operatingIncomeCents = $proratedFixedCents !== null && $grossProfitCents !== null
            ? $grossProfitCents - $proratedFixedCents
            : null;

        $payrollTaxReserveCents = $this->proratedPayrollTaxReserveCents($laborCostCents, $rangeDays, $targets);
        $incomeTaxReserveCents = $operatingIncomeCents !== null && $operatingIncomeCents > 0
            ? (int) round($operatingIncomeCents * ($targets['income_tax_reserve_percent'] / 100))
            : 0;
        $estimatedNetCents = $operatingIncomeCents !== null
            ? $operatingIncomeCents - $payrollTaxReserveCents - $incomeTaxReserveCents
            : null;

        $netTargetPercent = (int) $targets['net_profit_target_percent'];
        $netProfitTargetCents = $serviceRevenueCents > 0
            ? (int) round($serviceRevenueCents * ($netTargetPercent / 100))
            : null;
        $netGapCents = $estimatedNetCents !== null && $netProfitTargetCents !== null
            ? $estimatedNetCents - $netProfitTargetCents
            : null;

        $plLines = [
            $this->ownerPlLine('Posted invoice sales', $serviceRevenueCents, $serviceRevenueCents, false, 'subtotal', null, 'Frozen invoice, before tax. Not necessarily final recognized revenue.'),
            $this->ownerPlLine('Parts sales', $partsSalesCents, $serviceRevenueCents, true, 'normal', null, $invoice['lines_match'] ? null : 'Current lines. Posted invoice sales is the frozen invoice.'),
            $this->ownerPlLine('Labor sales', $laborSoldCents, $serviceRevenueCents, true, 'normal', null, $invoice['lines_match'] ? null : 'Current lines. Posted invoice sales is the frozen invoice.'),
            $this->ownerPlLine('Shop fees sold', $feesSoldCents, $serviceRevenueCents, true),
            $this->ownerPlLine('Sales tax collected', $taxCollectedCents, $serviceRevenueCents, true, 'normal', null, 'Tax on the posted invoice. Not sales.'),
            $this->ownerPlLine('Cost of goods sold', $cogsCents, $serviceRevenueCents, false, 'subtotal', null, null, $costsComplete ? null : ReportingStandardsV1::INCOMPLETE_DATA, $costsComplete ? null : ReportingStandardsV1::INCOMPLETE_DATA),
            $this->ownerPlLine('Parts cost', $partsCostCents, $serviceRevenueCents, true, 'normal', null, null, $invoice['lines_match'] && $components['parts_sales_missing_cost_cents'] === 0 ? null : ReportingStandardsV1::INCOMPLETE_DATA, $invoice['lines_match'] && $components['parts_sales_missing_cost_cents'] === 0 ? null : ReportingStandardsV1::INCOMPLETE_DATA),
            $this->ownerPlLine('Labor cost (assigned tech loaded rate)', $laborCostCents, $serviceRevenueCents, true, 'normal', null, 'Staff Settings loaded cost × billed hours', $invoice['lines_match'] && $components['labor_sales_missing_cost_cents'] === 0 ? null : ReportingStandardsV1::INCOMPLETE_DATA, $invoice['lines_match'] && $components['labor_sales_missing_cost_cents'] === 0 ? null : ReportingStandardsV1::INCOMPLETE_DATA),
            $this->ownerPlLine('Gross profit', $grossProfitCents ?? 0, $serviceRevenueCents, false, 'subtotal', null, $grossMarginPercent !== null ? $grossMarginPercent.'% gross profit margin' : 'Cost cannot be matched to the posted invoice.', $grossProfitCents !== null ? null : ReportingStandardsV1::INCOMPLETE_DATA, $grossProfitCents !== null ? null : ReportingStandardsV1::INCOMPLETE_DATA),
            $this->ownerPlLine('Cash collected', $totalCollectedCents, 0, false, 'normal', null, 'Receipts minus refunds on the payment date'),
            $this->ownerPlLine('Cash on posted ROs', $cashOnPostedRepairOrdersCents, 0, false, 'normal', null, 'Payments and deposits in range on repair orders posted this period'),
            $this->ownerPlLine('Write-offs', $writeOffCents, 0, false, 'normal', null, 'Recorded write-offs. Shown separately from posted invoice sales.'),
            $this->ownerPlLine('Invoice total', $invoice['total_cents'], 0, false, 'normal', null, 'Frozen invoice sales plus tax'),
        ];

        if ($proratedFixedCents !== null) {
            $plLines[] = $this->ownerPlLine(
                'Operating expenses',
                $proratedFixedCents,
                $serviceRevenueCents,
                false,
                'subtotal',
                null,
                $this->money((int) ($monthlyFixedCents ?? 0)).'/mo from Owner Targets · '.$rangeDays.' days in range',
            );
            $plLines[] = $this->ownerPlLine(
                'Advisor / office payroll',
                $proratedAdvisorPayrollCents,
                $serviceRevenueCents,
                true,
                'normal',
                null,
                $monthlyAdvisorPayrollCents > 0
                    ? 'Shop Overhead → Office and advisor payroll · excludes technician wages'
                    : 'Enter under Settings → Shop Overhead → Payroll row',
            );
            $plLines[] = $this->ownerPlLine(
                'Shop fixed overhead',
                $proratedShopFixedCents ?? 0,
                $serviceRevenueCents,
                true,
                'normal',
                null,
                'Rent, utilities, insurance, software, and other fixed worksheet lines',
            );
            $plLines[] = $this->ownerPlLine(
                'Operating income (est.)',
                $operatingIncomeCents ?? 0,
                $serviceRevenueCents,
                false,
                'total',
                ($operatingIncomeCents ?? 0) >= 0 ? 'good' : 'warn',
                null,
                $costsComplete ? null : ReportingStandardsV1::INCOMPLETE_DATA,
                $costsComplete ? null : ReportingStandardsV1::INCOMPLETE_DATA,
            );
        } else {
            $plLines[] = $this->ownerPlLine(
                'Operating expenses',
                0,
                $serviceRevenueCents,
                false,
                'normal',
                'warn',
                'Set monthly fixed costs in Owner Targets to estimate operating income',
            );
        }

        $taxLines = [
            [
                'label' => 'Sales tax to remit',
                'amount' => $this->money($taxCollectedCents),
                'source' => 'Posted invoice',
                'tone' => $taxCollectedCents > 0 ? null : null,
                'note' => 'Tax stored on the posted invoice.',
            ],
            [
                'label' => 'Payroll tax reserve (est.)',
                'amount' => $this->money($payrollTaxReserveCents),
                'source' => (int) ($targets['monthly_payroll_tax_cents'] ?? 0) > 0
                    ? 'Owner Targets monthly payroll tax'
                    : $targets['payroll_tax_reserve_percent'].'% of closed labor cost',
                'tone' => null,
                'note' => 'Employer burden estimate - skip if loaded labor cost already includes full burden',
            ],
            [
                'label' => 'Income tax reserve (est.)',
                'amount' => $this->money($incomeTaxReserveCents),
                'source' => $targets['income_tax_reserve_percent'].'% of positive operating income',
                'tone' => null,
                'note' => 'Rough S-corp / owner distribution planning - not a filing amount',
            ],
            [
                'label' => 'Total tax posture (est.)',
                'amount' => $this->money($taxCollectedCents + $payrollTaxReserveCents + $incomeTaxReserveCents),
                'source' => 'Sales + payroll + income reserves',
                'tone' => null,
                'note' => 'Cash to set aside beyond normal AP - confirm with bookkeeper',
            ],
        ];

        $benchmark = $netProfitTargetCents !== null ? [
            'net_target_percent' => $netTargetPercent,
            'net_target_label' => $this->money($netProfitTargetCents),
            'estimated_net_label' => $estimatedNetCents !== null ? $this->money($estimatedNetCents) : null,
            'gap_label' => $netGapCents !== null
                ? (($netGapCents >= 0 ? '+' : '−').$this->money(abs($netGapCents)))
                : null,
            'tone' => $netGapCents !== null ? ($netGapCents >= 0 ? 'good' : 'warn') : null,
            'posture' => $estimatedNetCents === null
                ? 'Configure monthly fixed costs to estimate net vs '.$netTargetPercent.'% target'
                : ($netGapCents !== null && $netGapCents >= 0
                    ? 'At or above '.$netTargetPercent.'% net profit target on service revenue'
                    : ($netGapCents !== null
                        ? $this->money(abs($netGapCents)).' below '.$netTargetPercent.'% net target after tax reserves'
                        : 'No closed service revenue in range')),
        ] : null;

        return [
            'range_days' => $rangeDays,
            'posted_count' => $this->postedCount(),
            'configured_fixed_costs' => $proratedFixedCents !== null,
            'pl_lines' => $plLines,
            'tax_lines' => $taxLines,
            'benchmark' => $benchmark,
            'disclaimer' => 'Management estimate from posted sales. Reconcile operating income and tax lines with your bookkeeper P&L - ARK does not replace accounting.',
        ];
    }

    /**
     * @param  array<string, mixed>  $targets
     */
    private function proratedPayrollTaxReserveCents(int $laborCostCents, int $rangeDays, array $targets): int
    {
        $monthlyPayrollTaxCents = $targets['monthly_payroll_tax_cents'] ?? null;

        if ($monthlyPayrollTaxCents !== null && $monthlyPayrollTaxCents > 0) {
            return $this->proratedMonthlyCents((int) $monthlyPayrollTaxCents, $rangeDays);
        }

        if ($laborCostCents <= 0) {
            return 0;
        }

        return (int) round($laborCostCents * ((int) $targets['payroll_tax_reserve_percent'] / 100));
    }

    private function proratedMonthlyCents(int $monthlyCents, int $rangeDays): int
    {
        return ReportingStandardsV1::proratedMonthlyCents($monthlyCents, $rangeDays);
    }

    private function monthlyAdvisorPayrollCents(): int
    {
        $snapshot = ShopOverheadSnapshot::fromState(ShopSettings::current()->shopOverheadStateArray());

        return (int) round($snapshot->monthlyOfficePayrollTotal() * 100);
    }

    /**
     * @return array{
     *     label: string,
     *     amount: string,
     *     percent: string|null,
     *     indent: bool,
     *     emphasis: 'normal'|'subtotal'|'total'|'benchmark',
     *     tone: 'good'|'warn'|null,
     *     note: string|null
     * }
     */
    private function ownerPlLine(
        string $label,
        int $amountCents,
        int $revenueCents,
        bool $indent,
        string $emphasis = 'normal',
        ?string $tone = null,
        ?string $note = null,
        ?string $percentOverride = null,
        ?string $amountOverride = null,
    ): array {
        return [
            'label' => $label,
            'amount' => $amountOverride ?? $this->money($amountCents),
            'percent' => $percentOverride ?? $this->percentOfRevenueLabel($amountCents, $revenueCents),
            'indent' => $indent,
            'emphasis' => $emphasis,
            'tone' => $tone,
            'note' => $note,
        ];
    }

    private function percentOfRevenueLabel(int $amountCents, int $revenueCents): ?string
    {
        if ($revenueCents <= 0) {
            return null;
        }

        return (int) round(($amountCents / $revenueCents) * 100).'%';
    }

    private function partsCostCents(): int
    {
        return (int) OperationalReportTotals::postedApprovedLineQuery($this->from, $this->to)
            ->where('repair_order_lines.type', RepairOrderLineType::Part)
            ->whereNotNull('repair_order_lines.part_cost_cents')
            ->selectRaw('COALESCE(SUM(ROUND(repair_order_lines.quantity * repair_order_lines.part_cost_cents)), 0) as cost_cents')
            ->value('cost_cents');
    }

    /**
     * Prorated fixed-cost coverage from closed labor + parts GP.
     *
     * @return array{
     *     gross_profit_label: string,
     *     prorated_fixed_label: string,
     *     surplus_label: string,
     *     posture: string,
     *     tone: 'good'|'warn',
     *     gross_margin_percent: int|null,
     *     margin_label: string,
     *     monthly_fixed_label: string,
     *     monthly_break_even_sales_label: string|null,
     *     range_days: int,
     *     action: string
     * }|null
     */
    public function breakEvenSummary(): ?array
    {
        $monthlyFixedCents = ShopExcellenceTargets::monthlyFixedCostsCents();

        if ($monthlyFixedCents === null || $monthlyFixedCents <= 0) {
            return null;
        }

        $rangeDays = OperationalReportDateScope::shopCalendarDayCount($this->from, $this->to);
        $proratedFixedCents = $this->proratedMonthlyCents($monthlyFixedCents, $rangeDays);

        $costsComplete = $this->postedCostsAreMatched();
        $grossProfitCents = $this->postedGrossProfitCents();
        $salesCents = $this->postedInvoice()['sales_cents'];
        $grossMarginPercent = $grossProfitCents !== null && $salesCents > 0
            ? (int) round(($grossProfitCents / $salesCents) * 100)
            : null;

        if (! $costsComplete || $grossProfitCents === null) {
            return [
                'gross_profit_label' => ReportingStandardsV1::INCOMPLETE_DATA,
                'prorated_fixed_label' => $this->money($proratedFixedCents),
                'surplus_label' => ReportingStandardsV1::INCOMPLETE_DATA,
                'posture' => 'Cost cannot be matched to the posted invoice.',
                'tone' => 'warn',
                'gross_margin_percent' => null,
                'margin_label' => ReportingStandardsV1::INCOMPLETE_DATA,
                'monthly_fixed_label' => $this->money($monthlyFixedCents),
                'monthly_break_even_sales_label' => null,
                'range_days' => $rangeDays,
                'action' => 'Match cost to the posted invoice before reading break-even',
            ];
        }

        $surplusCents = $grossProfitCents - $proratedFixedCents;
        $tone = $surplusCents >= 0 ? 'good' : 'warn';
        $posture = $surplusCents >= 0
            ? 'Covering prorated fixed costs on closed GP'
            : $this->money(abs($surplusCents)).' short of prorated fixed costs';

        $monthlyBreakEvenSalesLabel = $grossMarginPercent !== null && $grossMarginPercent > 0
            ? $this->money((int) round($monthlyFixedCents / ($grossMarginPercent / 100)))
            : null;

        return [
            'gross_profit_label' => $this->money($grossProfitCents),
            'prorated_fixed_label' => $this->money($proratedFixedCents),
            'surplus_label' => ($surplusCents >= 0 ? '+' : '−').$this->money(abs($surplusCents)),
            'posture' => $posture,
            'tone' => $tone,
            'gross_margin_percent' => $grossMarginPercent,
            'margin_label' => $grossMarginPercent !== null ? $grossMarginPercent.'% of sales' : 'No posted sales',
            'monthly_fixed_label' => $this->money($monthlyFixedCents),
            'monthly_break_even_sales_label' => $monthlyBreakEvenSalesLabel,
            'range_days' => $rangeDays,
            'action' => $surplusCents >= 0
                ? 'Reconcile with the bookkeeper P&L'
                : 'Raise margin levers or trim fixed costs - see Margin Health rows above',
        ];
    }

    /**
     * @return array{metric: string, actual: string, target: string, posture: string, tone: 'good'|'warn'|null, action: string}
     */
    private function marginHealthRow(
        string $metric,
        string $actual,
        string $target,
        string $posture,
        ?string $tone,
        string $action,
    ): array {
        return [
            'metric' => $metric,
            'actual' => $actual,
            'target' => $target,
            'posture' => $posture,
            'tone' => $tone,
            'action' => $action,
        ];
    }

    private function compareCentsPosture(int $actualCents, int $targetCents): string
    {
        if ($actualCents >= $targetCents) {
            return 'At or above target';
        }

        $gap = $targetCents - $actualCents;

        return $this->money($gap).' below target';
    }

    private function comparePercentPosture(?int $actualPercent, int $targetPercent): string
    {
        if ($actualPercent === null) {
            return 'No closed parts sales in range';
        }

        if ($actualPercent >= $targetPercent) {
            return 'At or above target';
        }

        return ($targetPercent - $actualPercent).' pts below target';
    }

    private function elrPosture(?int $elrCents, ?int $postedCents, ?int $floorCents): string
    {
        if ($elrCents === null) {
            return 'No closed labor hours in range';
        }

        if ($floorCents !== null && $elrCents < $floorCents) {
            return 'Below ELR floor - check free work and menu pricing';
        }

        if ($postedCents !== null && $elrCents < (int) round($postedCents * 0.9)) {
            return 'ELR leak - posted rate not reaching the bank';
        }

        return 'ELR holding near posted rate';
    }

    private function mixPosture(?int $laborPercent, int $laborTargetPercent): string
    {
        if ($laborPercent === null) {
            return 'No closed parts/labor mix in range';
        }

        $delta = abs($laborPercent - $laborTargetPercent);

        if ($delta <= 8) {
            return 'Within target band';
        }

        return $laborPercent < $laborTargetPercent
            ? 'Labor light - matrix or inspection opportunity'
            : 'Parts light - check parts write-up and matrix';
    }

    private function money(int $cents): string
    {
        return '$'.Money::ofMinor($cents, 'USD')->getAmount()->toScale(2)->__toString();
    }
}
