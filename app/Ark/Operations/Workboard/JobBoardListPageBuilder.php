<?php

namespace App\Ark\Operations\Workboard;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernText;
use App\Ark\Operations\Today\AdvisorHomeCardSurfaceProjection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class JobBoardListPageBuilder
{
    public function __construct(
        private readonly WorkboardTriageProjection $workboardTriage,
        private readonly AdvisorHomeCardSurfaceProjection $homeCardSurfaces,
        private readonly EstimateTotalsCalculator $totalsCalculator,
        private readonly JobBoardListRowProjection $listRows,
    ) {}

    /**
     * @param  Collection<int, RepairOrder>  $repairOrders
     */
    public function build(Request $request, Collection $repairOrders): JobBoardListPage
    {
        $laneMeta = WorkboardSwimlaneCatalog::advisorHomeBoardColumns();
        $byLane = $this->bucketByLane($repairOrders, $laneMeta);
        $laneTabs = $this->listRows->laneTabsFromCounts($laneMeta, $byLane);
        $laneKey = JobBoardListPage::parseLane($request->query('lane'), $laneTabs);
        $laneKeys = collect($laneMeta)->pluck('key')->all();
        $focusKey = JobBoardListPage::parseFocus(
            is_string($request->query('focus')) ? (string) $request->query('focus') : null,
            $laneKeys,
        );
        $focusLimit = $focusKey !== null
            ? JobBoardListPage::parseFocusLimit($request)
            : JobBoardListPage::FOCUS_BATCH_SIZE;
        $query = trim((string) $request->query('q', ''));
        $techId = trim((string) $request->query('tech', ''));
        $sortKey = JobBoardListPage::parseSort($request->query('sort'));
        $sortDir = JobBoardListPage::parseDir($request->query('dir'));
        $page = JobBoardListPage::parsePage($request);
        $perPage = JobBoardListPage::PAGE_SIZE;

        $candidates = $laneKey === 'all'
            ? $byLane->flatten(1)
            : ($byLane->get($laneKey) ?? collect());

        $filtered = $candidates
            ->filter(fn (RepairOrder $repairOrder): bool => $this->matchesSearch($repairOrder, $query))
            ->filter(fn (RepairOrder $repairOrder): bool => $this->matchesTech($repairOrder, $techId))
            ->values();

        $sorted = $this->sortRepairOrders($filtered, $sortKey, $sortDir);
        $filteredTotal = $sorted->count();
        $lastPage = max(1, (int) ceil($filteredTotal / $perPage));
        $page = min($page, $lastPage);
        $pageRepairOrders = $sorted
            ->slice(($page - 1) * $perPage, $perPage)
            ->values();

        $pageColumns = $this->pageColumns($pageRepairOrders, $byLane, $laneMeta);
        $kanbanPlan = $this->kanbanVisibleByLane($byLane, $query, $techId, $laneMeta, $focusKey, $focusLimit);
        $projectionRepairOrders = $pageRepairOrders
            ->concat($kanbanPlan['visible']->flatten(1))
            ->unique(fn (RepairOrder $repairOrder): int => $repairOrder->id)
            ->values();
        $totals = $projectionRepairOrders->mapWithKeys(fn (RepairOrder $repairOrder): array => [
            $repairOrder->id => $this->totalsCalculator->totalsFor($repairOrder),
        ]);
        $projectionColumns = $this->pageColumns($projectionRepairOrders, $byLane, $laneMeta);
        $surfaces = $this->homeCardSurfaces->mapForHomeBoard(
            new \Illuminate\Database\Eloquent\Collection($projectionRepairOrders->all()),
            $projectionColumns,
            $totals,
        );
        $rowsByRepairOrderId = collect($this->listRows->fromHomeBoard($projectionColumns, $surfaces))
            ->keyBy(fn (JobBoardListRow $row): int => $row->card->repairOrder->id);
        $rows = $pageRepairOrders
            ->map(fn (RepairOrder $repairOrder): ?JobBoardListRow => $rowsByRepairOrderId->get($repairOrder->id))
            ->filter()
            ->values()
            ->all();
        $kanbanColumns = $this->kanbanColumns($kanbanPlan, $laneMeta, $rowsByRepairOrderId, $request);

        $view = JobBoardLayout::tryParse(is_string($request->query('view')) ? (string) $request->query('view') : null);
        $searchMatched = $byLane->flatten(1)
            ->filter(fn (RepairOrder $repairOrder): bool => $this->matchesSearch($repairOrder, $query))
            ->values();
        $phoneUserId = (string) ($request->user()?->id ?? '');

        return new JobBoardListPage(
            repairOrders: $repairOrders,
            laneTabs: $laneTabs,
            laneKey: $laneKey,
            query: $query,
            techId: $techId,
            sortKey: $sortKey,
            sortDir: $sortDir,
            queueTotal: $byLane->flatten(1)->count(),
            filteredTotal: $filteredTotal,
            page: $page,
            perPage: $perPage,
            lastPage: $lastPage,
            rows: $rows,
            pageColumns: $pageColumns,
            pageRepairOrders: $pageRepairOrders,
            kanbanColumns: $kanbanColumns,
            kanbanFilteredTotal: (int) $kanbanPlan['filtered_total'],
            view: $view?->value,
            focusKey: $focusKey,
            focusLimit: $focusLimit,
            myJobsCount: $phoneUserId === ''
                ? 0
                : $searchMatched
                    ->filter(fn (RepairOrder $repairOrder): bool => $this->matchesTech($repairOrder, $phoneUserId))
                    ->count(),
            searchFilteredTotal: $searchMatched->count(),
        );
    }

    /**
     * @param  Collection<int, RepairOrder>  $repairOrders
     * @param  list<array{key: string, label: string, tone: string, color: string}>  $laneMeta
     * @return Collection<string, Collection<int, RepairOrder>>
     */
    private function bucketByLane(Collection $repairOrders, array $laneMeta): Collection
    {
        $byLane = collect($laneMeta)
            ->mapWithKeys(fn (array $column): array => [$column['key'] => collect()]);
        $fallbackLane = collect($laneMeta)->first()['key'] ?? JobBoardLaneCatalogDefaults::WORK_IN_PROGRESS;

        foreach ($repairOrders as $repairOrder) {
            $laneKey = WorkboardSwimlaneCatalog::homeBoardColumnKeyForRepairOrder($repairOrder);

            if ($laneKey === null) {
                // Closed / non-board statuses stay off the board.
                continue;
            }

            if (! $byLane->has($laneKey)) {
                // Custom / unrecognized advisor_lane_key → first configured lane (deterministic).
                $laneKey = $byLane->has($fallbackLane) ? $fallbackLane : $byLane->keys()->first();
            }

            if ($laneKey === null || ! $byLane->has($laneKey)) {
                continue;
            }

            $byLane[$laneKey]->push($repairOrder);
        }

        return $byLane;
    }

    /**
     * Cards Kanban ignores List lane tabs. Search/tech still apply. Oldest updated first
     * inside each column (longest waiting). Visible rows are capped; counts stay exact.
     * When a column is focused, that lane loads up to $focusLimit cards; other lanes keep
     * the board-size cap so returning to the board does not require a second projection.
     *
     * @param  Collection<string, Collection<int, RepairOrder>>  $byLane
     * @param  list<array{key: string, label: string, tone: string, color: string}>  $laneMeta
     * @return array{visible: Collection<string, Collection<int, RepairOrder>>, totals: array<string, int>, filtered_total: int}
     */
    private function kanbanVisibleByLane(
        Collection $byLane,
        string $query,
        string $techId,
        array $laneMeta,
        ?string $focusKey = null,
        int $focusLimit = JobBoardListPage::FOCUS_BATCH_SIZE,
    ): array {
        $visible = collect();
        $totals = [];
        $filteredTotal = 0;

        foreach ($laneMeta as $column) {
            $key = $column['key'];
            $filtered = ($byLane->get($key) ?? collect())
                ->filter(fn (RepairOrder $repairOrder): bool => $this->matchesSearch($repairOrder, $query))
                ->filter(fn (RepairOrder $repairOrder): bool => $this->matchesTech($repairOrder, $techId))
                ->values();
            $sorted = $this->sortRepairOrders($filtered, JobBoardListPage::SORT_UPDATED, 'asc');
            $totals[$key] = $sorted->count();
            $filteredTotal += $totals[$key];

            if ($focusKey !== null && $key === $focusKey) {
                $visible[$key] = $sorted->take($focusLimit)->values();
            } elseif ($focusKey !== null) {
                // Focused workspace only renders one lane; skip projecting sibling cards.
                $visible[$key] = collect();
            } else {
                $visible[$key] = $sorted->take(JobBoardListPage::KANBAN_COLUMN_SIZE)->values();
            }
        }

        return [
            'visible' => $visible,
            'totals' => $totals,
            'filtered_total' => $filteredTotal,
        ];
    }

    /**
     * @param  array{visible: Collection<string, Collection<int, RepairOrder>>, totals: array<string, int>, filtered_total: int}  $kanbanPlan
     * @param  list<array{key: string, label: string, tone: string, color: string}>  $laneMeta
     * @param  Collection<int, JobBoardListRow>  $rowsByRepairOrderId
     * @return list<JobBoardKanbanColumn>
     */
    private function kanbanColumns(
        array $kanbanPlan,
        array $laneMeta,
        Collection $rowsByRepairOrderId,
        Request $request,
    ): array {
        return collect($laneMeta)
            ->map(function (array $column) use ($kanbanPlan, $rowsByRepairOrderId, $request): JobBoardKanbanColumn {
                $key = $column['key'];
                $total = (int) ($kanbanPlan['totals'][$key] ?? 0);
                $visibleOrders = $kanbanPlan['visible']->get($key) ?? collect();
                $rows = $visibleOrders
                    ->map(fn (RepairOrder $repairOrder): ?JobBoardListRow => $rowsByRepairOrderId->get($repairOrder->id))
                    ->filter()
                    ->values()
                    ->all();
                $hidden = max(0, $total - count($rows));
                $filterQuery = [
                    'q' => $request->query('q') ?: null,
                    'tech' => $request->query('tech') ?: null,
                ];
                $listUrl = $total > 0
                    ? route('operations.index', array_filter([
                        'lane' => $key,
                        ...$filterQuery,
                        'view' => JobBoardLayout::List->value,
                    ], fn ($value) => $value !== null && $value !== ''))
                    : null;
                $focusUrl = route('operations.index', array_filter([
                    'focus' => $key,
                    ...$filterQuery,
                ], fn ($value) => $value !== null && $value !== ''));

                return new JobBoardKanbanColumn(
                    key: $key,
                    label: $column['label'],
                    tone: $column['tone'],
                    color: $column['color'] ?? 'secondary',
                    totalCount: $total,
                    rows: $rows,
                    hiddenCount: $hidden,
                    listUrl: $listUrl,
                    focusUrl: $focusUrl,
                );
            })
            ->all();
    }

    /**
     * Project only the current page into lane columns for surface mapping.
     *
     * @param  Collection<int, RepairOrder>  $pageRepairOrders
     * @param  Collection<string, Collection<int, RepairOrder>>  $byLane
     * @param  list<array{key: string, label: string, tone: string, color: string}>  $laneMeta
     * @return list<WorkboardTriageLaneProjection>
     */
    private function pageColumns(Collection $pageRepairOrders, Collection $byLane, array $laneMeta): array
    {
        if ($pageRepairOrders->isEmpty()) {
            return collect($laneMeta)
                ->map(fn (array $column): WorkboardTriageLaneProjection => new WorkboardTriageLaneProjection(
                    key: $column['key'],
                    label: $column['label'],
                    tone: $column['tone'],
                    totalCount: ($byLane->get($column['key']) ?? collect())->count(),
                    visibleCards: [],
                    hiddenCount: ($byLane->get($column['key']) ?? collect())->count(),
                    viewAllUrl: null,
                    inventoryUrl: WorkboardSwimlaneCatalog::inventoryUrlForHomeColumn($column['key']),
                    color: $column['color'] ?? 'secondary',
                ))
                ->all();
        }

        $cardsById = collect($this->workboardTriage->cardsForRepairOrders($pageRepairOrders))
            ->keyBy(fn (WorkboardTriageCard $card): int => $card->repairOrder->id);

        return collect($laneMeta)
            ->map(function (array $column) use ($pageRepairOrders, $byLane, $cardsById): WorkboardTriageLaneProjection {
                $laneTotal = ($byLane->get($column['key']) ?? collect())->count();
                $visibleCards = $pageRepairOrders
                    ->filter(fn (RepairOrder $repairOrder): bool => WorkboardSwimlaneCatalog::homeBoardColumnKeyForRepairOrder($repairOrder) === $column['key'])
                    ->map(fn (RepairOrder $repairOrder): ?WorkboardTriageCard => $cardsById->get($repairOrder->id))
                    ->filter()
                    ->values()
                    ->all();

                return new WorkboardTriageLaneProjection(
                    key: $column['key'],
                    label: $column['label'],
                    tone: $column['tone'],
                    totalCount: $laneTotal,
                    visibleCards: $visibleCards,
                    hiddenCount: max(0, $laneTotal - count($visibleCards)),
                    viewAllUrl: null,
                    inventoryUrl: WorkboardSwimlaneCatalog::inventoryUrlForHomeColumn($column['key']),
                    color: $column['color'] ?? 'secondary',
                );
            })
            ->all();
    }

    private function matchesSearch(RepairOrder $repairOrder, string $query): bool
    {
        if ($query === '') {
            return true;
        }

        $haystack = Str::lower(collect([
            $repairOrder->repair_order_id,
            $repairOrder->customer?->name,
            $repairOrder->vehicle?->display_name,
            $repairOrder->concern_summary,
            ...RepairOrderConcernText::lines($repairOrder, 5),
            $repairOrder->statusDisplayLabel(),
            $repairOrder->technicianOwnershipLabel(),
        ])->filter()->join(' '));

        return str_contains($haystack, Str::lower($query));
    }

    private function matchesTech(RepairOrder $repairOrder, string $techId): bool
    {
        if ($techId === '') {
            return true;
        }

        $ownerId = $repairOrder->concerns
            ->flatMap->workGroups
            ->first(fn ($group) => $group->hasOwner())
            ?->owner_user_id;

        if ($ownerId !== null && (string) $ownerId === $techId) {
            return true;
        }

        return (string) ($repairOrder->assigned_technician_id ?? '') === $techId
            || (string) ($repairOrder->assignedTechnician?->id ?? '') === $techId;
    }

    /**
     * @param  Collection<int, RepairOrder>  $repairOrders
     * @return Collection<int, RepairOrder>
     */
    private function sortRepairOrders(Collection $repairOrders, string $sortKey, string $sortDir): Collection
    {
        $totalCentsById = null;
        $attentionRankById = null;

        if ($sortKey === JobBoardListPage::SORT_TOTAL) {
            $totalCentsById = $repairOrders->mapWithKeys(
                fn (RepairOrder $repairOrder): array => [
                    $repairOrder->id => $this->totalsCalculator->totalsFor($repairOrder)->totalCents(),
                ],
            );
        }

        if ($sortKey === JobBoardListPage::SORT_ATTENTION) {
            $attentionRankById = collect($this->workboardTriage->cardsForRepairOrders($repairOrders))
                ->mapWithKeys(fn (WorkboardTriageCard $card): array => [
                    $card->repairOrder->id => $this->attentionSortRank($card),
                ]);
        }

        $ascending = $sortDir !== 'desc';

        return $repairOrders
            ->sort(function (RepairOrder $left, RepairOrder $right) use (
                $sortKey,
                $ascending,
                $totalCentsById,
                $attentionRankById,
            ): int {
                $comparison = match ($sortKey) {
                    JobBoardListPage::SORT_RO => strnatcasecmp(
                        (string) $left->repair_order_id,
                        (string) $right->repair_order_id,
                    ),
                    JobBoardListPage::SORT_CUSTOMER => strcasecmp(
                        (string) ($left->customer?->name ?? ''),
                        (string) ($right->customer?->name ?? ''),
                    ),
                    JobBoardListPage::SORT_VEHICLE => strcasecmp(
                        (string) ($left->vehicle?->display_name ?? ''),
                        (string) ($right->vehicle?->display_name ?? ''),
                    ),
                    JobBoardListPage::SORT_STATUS => strcasecmp(
                        $left->statusDisplayLabel(),
                        $right->statusDisplayLabel(),
                    ),
                    JobBoardListPage::SORT_TECH => $this->compareTechnicianNames($left, $right),
                    JobBoardListPage::SORT_TOTAL => ($totalCentsById[$left->id] ?? 0) <=> ($totalCentsById[$right->id] ?? 0),
                    JobBoardListPage::SORT_ATTENTION => ($attentionRankById[$left->id] ?? 0) <=> ($attentionRankById[$right->id] ?? 0),
                    default => ($left->updated_at?->getTimestamp() ?? 0) <=> ($right->updated_at?->getTimestamp() ?? 0),
                };

                if ($comparison === 0) {
                    return $left->id <=> $right->id;
                }

                return $ascending ? $comparison : -$comparison;
            })
            ->values();
    }

    /**
     * Unassigned technicians sort after named techs in ascending order (and before them when descending).
     */
    private function compareTechnicianNames(RepairOrder $left, RepairOrder $right): int
    {
        $leftName = $this->technicianSortName($left);
        $rightName = $this->technicianSortName($right);
        $leftUnassigned = $leftName === '';
        $rightUnassigned = $rightName === '';

        if ($leftUnassigned !== $rightUnassigned) {
            return $leftUnassigned ? 1 : -1;
        }

        return strcasecmp($leftName, $rightName);
    }

    private function technicianSortName(RepairOrder $repairOrder): string
    {
        $fromActions = trim((string) ($repairOrder->repairActionOwnerSummary() ?? ''));

        if ($fromActions !== '') {
            return $fromActions;
        }

        return trim((string) ($repairOrder->assignedTechnician?->name ?? ''));
    }

    /**
     * Semantic severity: Critical > Attention > Watch/pressure > quiet.
     */
    private function attentionSortRank(WorkboardTriageCard $card): int
    {
        if ($card->countsAsOverduePickup) {
            return 40;
        }

        if ($card->countsAsNeedsAttention) {
            return 30;
        }

        if ($card->pressureScore > 0) {
            return 20;
        }

        return 10;
    }
}
