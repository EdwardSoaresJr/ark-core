<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as PaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * GET /app/repair-orders/{repairOrder}/history-overlay?tab=&scope=&q=&from=&to=&mileage_min=&mileage_max=&page=
 *
 * Returns the overlay body for one tab as JSON { html, counts, ... } so the repair order page never navigates
 * away and its unsaved form state is untouched. Staff only; read-only except for the forms it renders, which
 * post to their own permission-guarded routes.
 */
final class RepairOrderHistoryOverlayController
{
    public const TABS = ['repairs', 'deferred', 'notes', 'inspections', 'other'];

    private const PER_PAGE = 8;

    public function __invoke(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'repairs';
        $scope = ServiceHistoryScope::make($repairOrder, $request->query('scope'));
        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $filters = $this->filters($request);
        $user = $request->user();

        $canManage = (bool) $user?->can(ArkCapability::RepairOrdersManage->value);
        $canAddToEstimate = $canManage && ! $repairOrder->isTerminal();

        $data = match ($tab) {
            'repairs' => $this->repairs($scope, $q, $page, $filters),
            'deferred' => $this->deferred($scope, $q, $page, $canAddToEstimate),
            'notes' => $this->notes($scope, $q, $page),
            'inspections' => $this->inspections($scope, $q, $page, $filters),
            default => $this->other($scope, $q, $page, $filters),
        };

        $html = view('operations.repair-orders.partials.history-overlay.fragment', [
            'repairOrder' => $repairOrder,
            'tab' => $tab,
            'scope' => $scope,
            'q' => $q,
            'filters' => $filters,
            'rows' => $data,
            'canManage' => $canManage,
            'canAddToEstimate' => $canAddToEstimate,
            'canSeeFinancials' => (bool) $user?->can(ArkCapability::FinancialView->value),
            'canViewEstimates' => (bool) $user?->can(ArkCapability::EstimatesView->value),
            'linkedNoteIds' => $tab === 'notes' ? $this->linkedNoteIds($repairOrder) : [],
        ])->render();

        return response()->json([
            'html' => $html,
            'tab' => $tab,
            'scope' => $scope->scope,
            'filters' => $filters,
            'counts' => $scope->counts(),
        ]);
    }

    /**
     * Optional visit filters shared by the Repairs, Inspections, and Other tabs. Bad input is dropped, not an error,
     * so a half-typed date or mileage never blocks the overlay from loading.
     *
     * @return array{from: ?string, to: ?string, mileage_min: ?int, mileage_max: ?int}
     */
    private function filters(Request $request): array
    {
        $date = function (mixed $value): ?string {
            if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }

            try {
                return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $miles = fn (mixed $value): ?int => is_scalar($value) && ctype_digit(trim((string) $value)) ? (int) trim((string) $value) : null;

        $filters = [
            'from' => $date($request->query('from')),
            'to' => $date($request->query('to')),
            'mileage_min' => $miles($request->query('mileage_min')),
            'mileage_max' => $miles($request->query('mileage_max')),
        ];

        if ($filters['from'] !== null && $filters['to'] !== null && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }

        if ($filters['mileage_min'] !== null && $filters['mileage_max'] !== null && $filters['mileage_min'] > $filters['mileage_max']) {
            [$filters['mileage_min'], $filters['mileage_max']] = [$filters['mileage_max'], $filters['mileage_min']];
        }

        return $filters;
    }

    /**
     * @param  Builder<RepairOrder>  $query
     * @param  array{from: ?string, to: ?string, mileage_min: ?int, mileage_max: ?int}  $filters
     * @return Builder<RepairOrder>
     */
    private function applyVisitFilters(Builder $query, array $filters): Builder
    {
        $timezone = config('app.timezone');

        return $query
            ->when($filters['from'], fn (Builder $query, string $from) => $query->where('opened_at', '>=', Carbon::parse($from, $timezone)->startOfDay()))
            ->when($filters['to'], fn (Builder $query, string $to) => $query->where('opened_at', '<=', Carbon::parse($to, $timezone)->endOfDay()))
            ->when($filters['mileage_min'], fn (Builder $query, int $min) => $query->where('mileage_in', '>=', $min))
            ->when($filters['mileage_max'] !== null, fn (Builder $query) => $query->where('mileage_in', '<=', $filters['mileage_max']));
    }

    /** @param array{from: ?string, to: ?string, mileage_min: ?int, mileage_max: ?int} $filters */
    private function repairs(ServiceHistoryScope $scope, string $q, int $page, array $filters): PaginatorContract
    {
        $query = $this->applyVisitFilters($scope->repairOrders(), $filters)
            ->with(['vehicle', 'concerns.lines', 'lines.concern', 'estimateDocuments', 'participants.organization'])
            ->when($q !== '', function (Builder $query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function (Builder $match) use ($like, $q): void {
                    $match->whereLike('visit_reason', $like)
                        ->orWhereLike('concern_summary', $like)
                        ->orWhereHas('concerns', fn (Builder $concerns) => $concerns->whereLike('summary', $like)->orWhereLike('recommendation', $like))
                        ->orWhereHas('lines', fn (Builder $lines) => $lines->whereLike('description', $like));

                    if (ctype_digit(ltrim($q, '#'))) {
                        $match->orWhere('repair_order_id', (int) ltrim($q, '#'));
                    }
                });
            })
            ->orderByDesc('opened_at')
            ->orderByDesc('id');

        $paginator = $query->paginate(self::PER_PAGE, ['*'], 'page', $page);

        // The fragment reads one prepared row per visit (totals, document links, notes) from the presenter.
        $paginator->setCollection($paginator->getCollection()->map(
            fn (RepairOrder $repairOrder): array => RepairOrderServiceHistoryPresenter::repairRow($repairOrder),
        ));

        return $paginator;
    }

    private function deferred(ServiceHistoryScope $scope, string $q, int $page, bool $canAdd): PaginatorContract
    {
        $items = $scope->deferredItems($canAdd)
            ->when($q !== '', fn (Collection $items) => $items->filter(
                fn (array $item): bool => collect([$item['title'], $item['detail'], $item['vehicle_label']])
                    ->contains(fn ($value): bool => is_string($value) && stripos($value, $q) !== false),
            )->values());

        return $this->paginateCollection($items, $page);
    }

    private function notes(ServiceHistoryScope $scope, string $q, int $page): PaginatorContract
    {
        return $scope->notes()
            ->with('createdBy')
            ->when($q !== '', fn (Builder $query) => $query->whereLike('body', '%'.$q.'%'))
            ->orderByDesc('pinned')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    /** @param array{from: ?string, to: ?string, mileage_min: ?int, mileage_max: ?int} $filters */
    private function inspections(ServiceHistoryScope $scope, string $q, int $page, array $filters): PaginatorContract
    {
        $paginator = $scope->inspections()
            ->when(
                $filters['from'] !== null || $filters['to'] !== null || $filters['mileage_min'] !== null || $filters['mileage_max'] !== null,
                fn (Builder $query) => $query->whereHas('repairOrder', fn (Builder $ro) => $this->applyVisitFilters($ro, $filters)),
            )
            ->with(['template', 'repairOrder'])
            ->when($q !== '', fn (Builder $query) => $query->where(function (Builder $match) use ($q): void {
                $match->whereHas('template', fn (Builder $template) => $template->whereLike('name', '%'.$q.'%'))
                    ->orWhereHas('repairOrder', fn (Builder $ro) => $ro->where('repair_order_id', ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : 0));
            }))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        // Findings, measurements, and photo URLs for the expandable body, prepared once per inspection.
        $paginator->setCollection($paginator->getCollection()->map(function (Inspection $inspection): Inspection {
            $inspection->setAttribute('history_detail', RepairOrderServiceHistoryPresenter::inspectionDetail($inspection));

            return $inspection;
        }));

        return $paginator;
    }

    /** Warranty history: same set as the header "Warranty history" count. */
    /** @param array{from: ?string, to: ?string, mileage_min: ?int, mileage_max: ?int} $filters */
    private function other(ServiceHistoryScope $scope, string $q, int $page, array $filters): PaginatorContract
    {
        return $this->applyVisitFilters($scope->warrantyRepairOrders(), $filters)
            ->with(['participants.organization', 'participants.person', 'warrantyOrganization'])
            ->when($q !== '', fn (Builder $query) => $query->where(function (Builder $match) use ($q): void {
                $match->whereLike('warranty_claim_reference', '%'.$q.'%')
                    ->orWhereHas('warrantyOrganization', fn (Builder $org) => $org->whereLike('name', '%'.$q.'%'))
                    ->orWhereHas('participants', fn (Builder $participants) => $participants
                        ->whereLike('claim_reference', '%'.$q.'%')
                        ->orWhereHas('organization', fn (Builder $org) => $org->whereLike('name', '%'.$q.'%'))
                        ->orWhereHas('person', fn (Builder $person) => $person->whereLike('first_name', '%'.$q.'%')->orWhereLike('last_name', '%'.$q.'%')));
            }))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    /** @return list<int> */
    private function linkedNoteIds(RepairOrder $repairOrder): array
    {
        return \App\Ark\Operations\ScopedNotes\ScopedNoteLink::query()
            ->where('repair_order_id', $repairOrder->id)
            ->pluck('scoped_note_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $items */
    private function paginateCollection(Collection $items, int $page): PaginatorContract
    {
        return new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values(),
            $items->count(),
            self::PER_PAGE,
            $page,
        );
    }
}
