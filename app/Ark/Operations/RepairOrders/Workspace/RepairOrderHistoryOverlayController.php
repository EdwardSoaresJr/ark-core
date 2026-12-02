<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as PaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * GET /app/repair-orders/{repairOrder}/history-overlay?tab=&scope=&q=&page=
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
        $user = $request->user();

        $canManage = (bool) $user?->can(ArkCapability::RepairOrdersManage->value);
        $canAddToEstimate = $canManage && ! $repairOrder->isTerminal();

        $data = match ($tab) {
            'repairs' => $this->repairs($scope, $q, $page),
            'deferred' => $this->deferred($scope, $q, $page, $canAddToEstimate),
            'notes' => $this->notes($scope, $q, $page),
            'inspections' => $this->inspections($scope, $q, $page),
            default => $this->other($scope, $q, $page),
        };

        $html = view('operations.repair-orders.partials.history-overlay.fragment', [
            'repairOrder' => $repairOrder,
            'tab' => $tab,
            'scope' => $scope,
            'q' => $q,
            'rows' => $data,
            'canManage' => $canManage,
            'canAddToEstimate' => $canAddToEstimate,
            'linkedNoteIds' => $tab === 'notes' ? $this->linkedNoteIds($repairOrder) : [],
        ])->render();

        return response()->json([
            'html' => $html,
            'tab' => $tab,
            'scope' => $scope->scope,
            'counts' => $scope->counts(),
        ]);
    }

    private function repairs(ServiceHistoryScope $scope, string $q, int $page): PaginatorContract
    {
        $query = $scope->repairOrders()
            ->with(['vehicle', 'concerns.lines', 'estimateDocuments', 'participants.organization'])
            ->when($q !== '', function (Builder $query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function (Builder $match) use ($like, $q): void {
                    $match->where('visit_reason', 'like', $like)
                        ->orWhere('concern_summary', 'like', $like)
                        ->orWhereHas('concerns', fn (Builder $concerns) => $concerns->where('summary', 'like', $like)->orWhere('recommendation', 'like', $like))
                        ->orWhereHas('lines', fn (Builder $lines) => $lines->where('description', 'like', $like));

                    if (ctype_digit(ltrim($q, '#'))) {
                        $match->orWhere('repair_order_id', (int) ltrim($q, '#'));
                    }
                });
            })
            ->orderByDesc('opened_at')
            ->orderByDesc('id');

        $paginator = $query->paginate(self::PER_PAGE, ['*'], 'page', $page);

        $paginator->getCollection()->each(function (RepairOrder $repairOrder): void {
            $repairOrder->setRelation('invoice_documents', $repairOrder->estimateDocuments
                ->filter(fn (EstimateDocument $document): bool => $document->isInvoice() && $document->status !== 'voided')
                ->values());
        });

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
            ->when($q !== '', fn (Builder $query) => $query->where('body', 'like', '%'.$q.'%'))
            ->orderByDesc('pinned')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    private function inspections(ServiceHistoryScope $scope, string $q, int $page): PaginatorContract
    {
        return $scope->inspections()
            ->with(['template', 'repairOrder'])
            ->when($q !== '', fn (Builder $query) => $query->where(function (Builder $match) use ($q): void {
                $match->whereHas('template', fn (Builder $template) => $template->where('name', 'like', '%'.$q.'%'))
                    ->orWhereHas('repairOrder', fn (Builder $ro) => $ro->where('repair_order_id', ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : 0));
            }))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    /** Warranty and third-party history: prior visits with a warranty company or other participants. */
    private function other(ServiceHistoryScope $scope, string $q, int $page): PaginatorContract
    {
        return $scope->repairOrders()
            ->whereHas('participants')
            ->with(['participants.organization', 'participants.person', 'warrantyOrganization'])
            ->when($q !== '', fn (Builder $query) => $query->whereHas('participants', fn (Builder $participants) => $participants
                ->where('claim_reference', 'like', '%'.$q.'%')
                ->orWhereHas('organization', fn (Builder $org) => $org->where('name', 'like', '%'.$q.'%'))
                ->orWhereHas('person', fn (Builder $person) => $person->where('first_name', 'like', '%'.$q.'%')->orWhere('last_name', 'like', '%'.$q.'%'))))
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
