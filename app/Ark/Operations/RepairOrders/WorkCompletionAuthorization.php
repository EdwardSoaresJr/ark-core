<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Events\OperationalEvent;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Recommendations\RecommendationEstimateLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One check for installing a part, completing labor, and moving a repair order
 * into a finished status. Shop, phone, and later clients call this.
 */
final class WorkCompletionAuthorization
{
    public const INSTALL_BLOCKED = 'This part is outside the approved work and has no documented exception.';

    public const COMPLETION_BLOCKED = 'Completed labor on this concern includes work outside the approved scope and has no documented exception.';

    public const LIFECYCLE_BLOCKED = 'Installed parts or completed labor on this repair order are outside the approved scope and have no documented exception.';

    public const CONCERN_DELETE_BLOCKED = 'This concern has an approval or exception on file and cannot be deleted.';

    public const CONCERN_DELETE_HAS_LINES = 'Delete or move concern lines before deleting the concern.';

    public const CONCERN_DELETE_RECOMMENDATION_LINK = 'This concern is linked to a recommendation estimate and cannot be deleted.';

    /** @var list<string> */
    private const FINISHED_STATUSES = [
        'quality_check',
        'completed',
        'invoiced',
        'ready_pickup',
        'closed',
    ];

    public function installBlockedReason(RepairOrderLine $line): ?string
    {
        if (! $line->isPart()) {
            return null;
        }

        return $this->blocksWork($line) ? self::INSTALL_BLOCKED : null;
    }

    public function completionBlockedReason(RepairOrderConcern $concern): ?string
    {
        $concern->loadMissing('lines');

        foreach ($concern->lines as $line) {
            if (! $this->requiresCoverage($line)) {
                continue;
            }

            if ($this->blocksWork($line)) {
                return self::COMPLETION_BLOCKED;
            }
        }

        return null;
    }

    public function lifecycleBlockedReason(RepairOrder $repairOrder, string $toStatusSlug): ?string
    {
        if (! in_array($toStatusSlug, self::FINISHED_STATUSES, true)) {
            return null;
        }

        $repairOrder->loadMissing(['lines.concern', 'concerns.lines']);

        foreach ($repairOrder->lines as $line) {
            if ($line->isPart()
                && $line->procurementState() === PartProcurementState::Installed
                && $this->blocksWork($line)
            ) {
                return self::LIFECYCLE_BLOCKED;
            }
        }

        foreach ($repairOrder->concerns as $concern) {
            if ($concern->productionStatus() !== ScopeProductionStatus::Completed) {
                continue;
            }

            foreach ($concern->lines as $line) {
                if ($this->requiresCoverage($line) && $this->blocksWork($line)) {
                    return self::LIFECYCLE_BLOCKED;
                }
            }
        }

        return null;
    }

    /**
     * Labor and part lines on this concern that install and completion would refuse: the customer
     * has not approved the concern and no exception covers them. Same rule as blocksWork(), read from
     * the concern's exceptions so the worksheet can ask once per concern.
     *
     * @return Collection<int, RepairOrderLine>
     */
    public function linesBlockedWithoutException(RepairOrderConcern $concern): Collection
    {
        if ($concern->disposition === RepairOrderConcernDisposition::Approved) {
            return collect();
        }

        $concern->loadMissing(['lines', 'authorizationExceptions']);

        $covered = $concern->authorizationExceptions
            ->flatMap(fn (AuthorizationException $exception): array => $exception->lineIds())
            ->all();

        return $concern->lines
            ->filter(fn (RepairOrderLine $line): bool => $this->requiresCoverage($line)
                && ! in_array((int) $line->id, $covered, true))
            ->values();
    }

    public function lineCovered(RepairOrderLine $line): bool
    {
        if (! $this->requiresCoverage($line)) {
            return true;
        }

        $line->loadMissing('concern');
        $concern = $line->concern;

        if (! $concern instanceof RepairOrderConcern) {
            return false;
        }

        if ($this->exceptionCovers($concern, (int) $line->id)) {
            return true;
        }

        return $this->customerApprovalCovers($line);
    }

    public function customerApprovalCovers(RepairOrderLine $line): bool
    {
        $line->loadMissing('concern');
        $concern = $line->concern;

        if (! $concern instanceof RepairOrderConcern) {
            return false;
        }

        $scope = ApprovedWorkScope::query()
            ->where('repair_order_concern_id', $concern->id)
            ->latest('id')
            ->first();

        return $this->lineIsInCustomerApproval(
            $line,
            $concern,
            $scope,
            $scope instanceof ApprovedWorkScope ? null : $this->legacyApprovalAt($concern),
        );
    }

    /**
     * Labor and part lines on an Approved concern that the customer approval does not cover,
     * and approved lines whose price rose after that approval.
     * An exception does not remove a line from this list.
     *
     * @return Collection<int, RepairOrderLine>
     */
    public function linesRequiringAuthorization(RepairOrder $repairOrder): Collection
    {
        $repairOrder->loadMissing(['lines.concern']);
        $covered = $this->customerApprovedLaborAndPartIdSet($repairOrder);
        $increased = $this->approvedSubtotalsBeforeIncrease($repairOrder);

        return $repairOrder->lines
            ->filter(function (RepairOrderLine $line) use ($covered, $increased): bool {
                if (! $this->requiresCoverage($line)) {
                    return false;
                }

                if ($line->concern?->disposition !== RepairOrderConcernDisposition::Approved) {
                    return false;
                }

                return ! isset($covered[(int) $line->id]) || isset($increased[(int) $line->id]);
            })
            ->values();
    }

    /**
     * The approved subtotal of each approved line now priced above what the customer approved.
     * The line keeps its approval for the work; only the increase waits for the customer.
     *
     * @return array<int, int> line id => approved subtotal cents
     */
    public function approvedSubtotalsBeforeIncrease(RepairOrder $repairOrder): array
    {
        return array_map(
            fn (array $approved): int => $approved['subtotal_cents'],
            $this->changesSinceApproval($repairOrder)['increased'],
        );
    }

    /**
     * The approved record of each raised line: its approved subtotal and, when the approval
     * kept them, every priced amount. A line on an approval that kept no amounts is held to
     * its amounts from just before its first raise (LegacyApprovalCeiling).
     *
     * @return array<int, array{subtotal_cents: int, amounts: array{quantity: string, unit_price_cents: int, subtotal_cents: int, standing_discount_cents: int, shop_fee_cents: int, tax_cents: int, total_cents: int}|null}>
     */
    public function approvedLinesBeforeIncrease(RepairOrder $repairOrder): array
    {
        return $this->changesSinceApproval($repairOrder)['increased'];
    }

    /**
     * Recorded approved amounts for every currently covered labor/part line (latest scope).
     * Used so fee/tax reallocations on living lines cannot shrink the authorized ceiling —
     * only an intentional reduction of that line's own priced work may bill below the record.
     *
     * @return array<int, array{subtotal_cents: int, amounts: array{quantity: string, unit_price_cents: int, subtotal_cents: int, standing_discount_cents: int, shop_fee_cents: int, tax_cents: int, total_cents: int}|null}>
     */
    public function approvedRecordedAmountsForCoveredLines(RepairOrder $repairOrder): array
    {
        return app(RepairOrderReadCache::class)->remember(
            'approved-recorded-amounts:'.$repairOrder->getKey(),
            function () use ($repairOrder): array {
                $repairOrder->loadMissing(['concerns', 'lines.concern']);
                $covered = $this->customerApprovedLaborAndPartIdSet($repairOrder);

                if ($covered === []) {
                    return [];
                }

                $approvedConcernIds = $repairOrder->concerns
                    ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved)
                    ->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                $scopes = $this->latestScopesByConcernId($approvedConcernIds);

                return $this->resolveApprovedRecordedAmountsForCoveredLines($repairOrder, $covered, $scopes);
            },
        );
    }

    /**
     * Lines the customer approved that are no longer on their approved concern.
     *
     * @return list<array{id: int, concern_id: int, description: string, customer_description: string, subtotal_cents: int}>
     */
    public function approvedLinesRemoved(RepairOrder $repairOrder): array
    {
        return $this->changesSinceApproval($repairOrder)['removed'];
    }

    /**
     * Approved concerns whose labor and part lines were added, raised, or removed since
     * the latest customer approval. Recording a new approval re-scopes these.
     *
     * @return list<int>
     */
    public function approvedConcernIdsChangedSinceApproval(RepairOrder $repairOrder): array
    {
        return $this->changesSinceApproval($repairOrder)['concern_ids'];
    }

    /**
     * Identifies exactly which changes await authorization and what each bills, so an approval
     * form can show that it presented these changes and no others.
     */
    public function pendingChangesFingerprint(RepairOrder $repairOrder): string
    {
        $lines = $this->linesRequiringAuthorization($repairOrder)
            ->sortBy('id')
            ->map(fn (RepairOrderLine $line): array => [
                (int) $line->id,
                (int) $line->repair_order_concern_id,
                $line->type?->value,
                (string) $line->description,
                (string) $line->quantity,
                (int) $line->unit_price_cents,
                (int) $line->total_cents,
            ])
            ->values()
            ->all();
        $removed = collect($this->approvedLinesRemoved($repairOrder))
            ->map(fn (array $line): int => (int) $line['id'])
            ->sort()
            ->values()
            ->all();

        return hash('sha256', json_encode([$lines, $removed], JSON_THROW_ON_ERROR));
    }

    /**
     * What still waits for the customer: added lines at their total, raised lines at the increase.
     */
    public function pendingApprovalCents(RepairOrder $repairOrder, RepairOrderLine $line): int
    {
        $approved = $this->approvedLinesBeforeIncrease($repairOrder)[(int) $line->id] ?? null;

        if ($approved === null) {
            return (int) $line->total_cents;
        }

        $approvedPortion = app(EstimateTotalsCalculator::class)->approvedCopyOfLine($line, $approved);

        return max(0, (int) $line->total_cents - (int) $approvedPortion->total_cents);
    }

    /**
     * Money on approved concerns outside approved sales: added lines and increases on raised lines.
     *
     * Computed as living approved-concern totals minus the frozen authorization ceiling so a
     * capped shop-fee re-proration cannot overstate the unapproved delta (F-FIN-01).
     */
    public function workOutsideApprovedSalesCents(RepairOrder $repairOrder): int
    {
        $repairOrder->loadMissing(['lines.concern']);
        $livingApprovedConcernCents = (int) $repairOrder->lines
            ->filter(fn (RepairOrderLine $line): bool => $line->concern?->disposition === RepairOrderConcernDisposition::Approved
                && ! $line->type->isNote())
            ->sum(fn (RepairOrderLine $line): int => (int) $line->total_cents);

        $authorizedCents = app(EstimateTotalsCalculator::class)
            ->approvedTotalsForRead($repairOrder)
            ->totalCents();

        return max(0, $livingApprovedConcernCents - $authorizedCents);
    }

    /**
     * With every amount on file, any rise in what the line bills is a raise: price and quantity,
     * and also tax, shop fee, or discount. An entry with only a subtotal compares the subtotal.
     *
     * @param  array{subtotal_cents: int, amounts: array{total_cents: int}|null}  $approved
     */
    private function raisedAboveApproval(RepairOrderLine $line, array $approved): bool
    {
        if ($approved['amounts'] !== null) {
            return (int) $line->total_cents > $approved['amounts']['total_cents'];
        }

        return $this->approvalSubtotalCents($line) > $approved['subtotal_cents'];
    }

    public function approvalSubtotalCents(RepairOrderLine $line): int
    {
        return app(EstimateTotalsCalculator::class)->lineSellSubtotalCents($line);
    }

    /**
     * @return array{increased: array<int, array{subtotal_cents: int, amounts: array<string, int|string>|null}>, removed: list<array{id: int, concern_id: int, description: string, customer_description: string, subtotal_cents: int}>, concern_ids: list<int>}
     */
    private function changesSinceApproval(RepairOrder $repairOrder): array
    {
        return app(RepairOrderReadCache::class)->remember(
            'approval-changes:'.$repairOrder->getKey(),
            function () use ($repairOrder): array {
                $repairOrder->loadMissing(['concerns', 'lines.concern']);

                $approvedConcernIds = $repairOrder->concerns
                    ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved)
                    ->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                if ($approvedConcernIds === []) {
                    return ['increased' => [], 'removed' => [], 'concern_ids' => []];
                }

                $scopes = $this->latestScopesByConcernId($approvedConcernIds);

                $covered = $this->customerApprovedLaborAndPartIdSet($repairOrder);
                $increased = [];
                $removed = [];
                $changed = [];
                $currentLineIds = [];

                foreach ($repairOrder->lines as $line) {
                    $concernId = (int) $line->repair_order_concern_id;

                    if (! $this->requiresCoverage($line) || ! in_array($concernId, $approvedConcernIds, true)) {
                        continue;
                    }

                    $currentLineIds[$concernId][(int) $line->id] = true;

                    if (! isset($covered[(int) $line->id])) {
                        $changed[$concernId] = true;

                        continue;
                    }

                    $scope = $scopes->get($concernId);
                    $approved = $scope?->approvedLines()[(int) $line->id] ?? null;

                    if ($approved === null && $scope?->approved_lines === null && is_array($line->legacy_approved_amounts)) {
                        $ceiling = ApprovedWorkScope::recordedAmounts($line->legacy_approved_amounts);
                        $approved = $ceiling === null ? null : ['subtotal_cents' => $ceiling['subtotal_cents'], 'amounts' => $ceiling];
                    }

                    if ($approved !== null && $this->raisedAboveApproval($line, $approved)) {
                        $increased[(int) $line->id] = ['subtotal_cents' => $approved['subtotal_cents'], 'amounts' => $approved['amounts']];
                        $changed[$concernId] = true;
                    }
                }

                foreach ($scopes as $concernId => $scope) {
                    foreach ($scope->approvedLines() as $lineId => $approved) {
                        if (isset($currentLineIds[(int) $concernId][$lineId])) {
                            continue;
                        }

                        $removed[] = ['concern_id' => (int) $concernId, ...$approved];
                        $changed[(int) $concernId] = true;
                    }
                }

                return [
                    'increased' => $increased,
                    'removed' => $removed,
                    'concern_ids' => array_map('intval', array_keys($changed)),
                ];
            },
        );
    }

    /**
     * @return array<int, true>
     */
    public function customerApprovedLaborAndPartIdSet(RepairOrder $repairOrder): array
    {
        return app(RepairOrderReadCache::class)->remember(
            'approved-lines:'.$repairOrder->getKey(),
            function () use ($repairOrder): array {
                return $this->resolveCustomerApprovedLaborAndPartIdSet($repairOrder);
            },
        );
    }

    /**
     * Prefetch ApprovedWorkScope + legacy approval events for a report-sized set of repair orders
     * so authorized totals do not issue one query pair per RO.
     *
     * @param  Collection<int, RepairOrder>  $repairOrders
     */
    public function warmAuthorizedTotalsCaches(Collection $repairOrders): void
    {
        $orders = $repairOrders
            ->filter(fn (mixed $repairOrder): bool => $repairOrder instanceof RepairOrder)
            ->each(fn (RepairOrder $repairOrder) => $repairOrder->loadMissing(['lines.concern', 'concerns']))
            ->values();

        if ($orders->isEmpty()) {
            return;
        }

        $concernIds = $orders
            ->flatMap(fn (RepairOrder $repairOrder): Collection => $repairOrder->lines
                ->map(fn (RepairOrderLine $line): ?int => $line->concern instanceof RepairOrderConcern
                    && $line->concern->disposition === RepairOrderConcernDisposition::Approved
                    ? (int) $line->concern->id
                    : null)
                ->filter())
            ->unique()
            ->values()
            ->all();

        $scopesByConcernId = $concernIds === []
            ? collect()
            : ApprovedWorkScope::query()
                ->whereIn('repair_order_concern_id', $concernIds)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (ApprovedWorkScope $scope): int => (int) $scope->repair_order_concern_id)
                ->map(fn (Collection $rows): ApprovedWorkScope => $rows->last());

        $eventsByRepairOrderId = OperationalEvent::query()
            ->where('aggregate_type', RepairOrder::class)
            ->whereIn('aggregate_id', $orders->map(fn (RepairOrder $repairOrder): int => (int) $repairOrder->id)->all())
            ->where('event_name', OperationalEventName::ConcernDispositionChanged->value)
            ->orderByDesc('id')
            ->get(['aggregate_id', 'occurred_at', 'payload_json'])
            ->groupBy(fn (OperationalEvent $event): int => (int) $event->aggregate_id);

        $cache = app(RepairOrderReadCache::class);

        foreach ($orders as $repairOrder) {
            $repairOrderId = (int) $repairOrder->id;
            $events = $eventsByRepairOrderId->get($repairOrderId) ?? collect();

            $cache->remember(
                'approved-lines:'.$repairOrderId,
                fn (): array => $this->resolveCustomerApprovedLaborAndPartIdSet($repairOrder, $scopesByConcernId, $events),
            );
            $cache->remember(
                'approved-recorded-amounts:'.$repairOrderId,
                fn (): array => $this->resolveApprovedRecordedAmountsForCoveredLines(
                    $repairOrder,
                    $this->customerApprovedLaborAndPartIdSet($repairOrder),
                    $scopesByConcernId,
                ),
            );
        }
    }

    /**
     * @return array<int, true>
     */
    private function resolveCustomerApprovedLaborAndPartIdSet(
        RepairOrder $repairOrder,
        ?Collection $scopesByConcernId = null,
        ?Collection $events = null,
    ): array {
        $repairOrder->loadMissing(['lines.concern']);

        $concerns = $repairOrder->lines
            ->map(fn (RepairOrderLine $line): ?RepairOrderConcern => $line->concern)
            ->filter(fn (?RepairOrderConcern $concern): bool => $concern instanceof RepairOrderConcern
                && $concern->disposition === RepairOrderConcernDisposition::Approved)
            ->unique('id')
            ->values();

        if ($concerns->isEmpty()) {
            return [];
        }

        $scopes = $scopesByConcernId ?? $this->latestScopesByConcernId(
            $concerns->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
        );

        $events ??= $this->legacyApprovalEvents((int) $repairOrder->id);
        $covered = [];

        foreach ($repairOrder->lines as $line) {
            if (! $line->isPart() && ! $line->type->isLabor()) {
                continue;
            }

            $concern = $line->concern;

            if (! $concern instanceof RepairOrderConcern) {
                continue;
            }

            $scope = $scopes->get($concern->id);

            if ($this->lineIsInCustomerApproval(
                $line,
                $concern,
                $scope instanceof ApprovedWorkScope ? $scope : null,
                $scope instanceof ApprovedWorkScope ? null : $this->approvedAtFromEvents($events, (int) $concern->id),
            )) {
                $covered[(int) $line->id] = true;
            }
        }

        return $covered;
    }

    /**
     * @param  array<int, true>  $covered
     * @param  Collection<int, ApprovedWorkScope>  $scopesByConcernId
     * @return array<int, array{subtotal_cents: int, amounts: array{quantity: string, unit_price_cents: int, subtotal_cents: int, standing_discount_cents: int, shop_fee_cents: int, tax_cents: int, total_cents: int}|null}>
     */
    private function resolveApprovedRecordedAmountsForCoveredLines(
        RepairOrder $repairOrder,
        array $covered,
        Collection $scopesByConcernId,
    ): array {
        if ($covered === []) {
            return [];
        }

        $recorded = [];

        foreach ($repairOrder->lines as $line) {
            $lineId = (int) $line->id;

            if (! isset($covered[$lineId])) {
                continue;
            }

            $concernId = (int) $line->repair_order_concern_id;
            $scope = $scopesByConcernId->get($concernId);
            $approved = $scope instanceof ApprovedWorkScope ? ($scope->approvedLines()[$lineId] ?? null) : null;

            if ($approved === null && $scope?->approved_lines === null && is_array($line->legacy_approved_amounts)) {
                $ceiling = ApprovedWorkScope::recordedAmounts($line->legacy_approved_amounts);
                $approved = $ceiling === null ? null : [
                    'subtotal_cents' => $ceiling['subtotal_cents'],
                    'amounts' => $ceiling,
                ];
            }

            if ($approved === null) {
                continue;
            }

            $recorded[$lineId] = [
                'subtotal_cents' => (int) $approved['subtotal_cents'],
                'amounts' => $approved['amounts'],
            ];
        }

        return $recorded;
    }

    public function concernDeletionBlockedReason(RepairOrderConcern $concern): ?string
    {
        $hasLines = $concern->relationLoaded('lines')
            ? $concern->lines->isNotEmpty()
            : $concern->lines()->exists();

        if ($hasLines) {
            return self::CONCERN_DELETE_HAS_LINES;
        }

        $hasHistory = ApprovedWorkScope::query()
            ->where('repair_order_concern_id', $concern->id)
            ->exists()
            || AuthorizationException::query()
                ->where('repair_order_concern_id', $concern->id)
                ->exists();

        if ($hasHistory) {
            return self::CONCERN_DELETE_BLOCKED;
        }

        if (RecommendationEstimateLink::query()
            ->where('repair_order_concern_id', $concern->id)
            ->exists()) {
            return self::CONCERN_DELETE_RECOMMENDATION_LINK;
        }

        return null;
    }

    /**
     * Temporary policy (docs/operations/approved-scope-coverage.md): labor or a part added to an Approved concern
     * after the customer's approval does not block install, completion, or a finished status. It stays out of
     * approved sales and in linesRequiringAuthorization() until the customer approves it or an exception covers it.
     * Work on a concern the customer has not approved still needs an approval or an exception.
     */
    private function blocksWork(RepairOrderLine $line): bool
    {
        if ($this->lineCovered($line)) {
            return false;
        }

        return $line->concern?->disposition !== RepairOrderConcernDisposition::Approved;
    }

    private function requiresCoverage(RepairOrderLine $line): bool
    {
        return $line->isPart() || $line->type->isLabor();
    }

    private function exceptionCovers(RepairOrderConcern $concern, int $lineId): bool
    {
        $exceptions = AuthorizationException::query()
            ->where('repair_order_concern_id', $concern->id)
            ->get(['line_ids']);

        foreach ($exceptions as $exception) {
            if (in_array($lineId, $exception->lineIds(), true)) {
                return true;
            }
        }

        return false;
    }

    private function lineIsInCustomerApproval(
        RepairOrderLine $line,
        RepairOrderConcern $concern,
        ?ApprovedWorkScope $scope,
        ?Carbon $approvedAt,
    ): bool {
        if ($concern->disposition !== RepairOrderConcernDisposition::Approved) {
            return false;
        }

        if ($scope instanceof ApprovedWorkScope) {
            return in_array((int) $line->id, $scope->lineIds(), true);
        }

        if ($approvedAt === null) {
            return true;
        }

        return $line->created_at !== null && $line->created_at->lessThanOrEqualTo($approvedAt);
    }

    private function legacyApprovalAt(RepairOrderConcern $concern): ?Carbon
    {
        return $this->approvedAtFromEvents(
            $this->legacyApprovalEvents((int) $concern->repair_order_id),
            (int) $concern->id,
        );
    }

    /**
     * @return Collection<int, OperationalEvent>
     */
    private function legacyApprovalEvents(int $repairOrderId): Collection
    {
        return OperationalEvent::query()
            ->where('aggregate_type', RepairOrder::class)
            ->where('aggregate_id', $repairOrderId)
            ->where('event_name', OperationalEventName::ConcernDispositionChanged->value)
            ->orderByDesc('id')
            ->get(['occurred_at', 'payload_json']);
    }

    /**
     * @param  Collection<int, OperationalEvent>  $events
     */
    private function approvedAtFromEvents(Collection $events, int $concernId): ?Carbon
    {
        $event = $events->first(function (OperationalEvent $event) use ($concernId): bool {
            $payload = $event->payload_json;

            return (int) ($payload['concern_id'] ?? 0) === $concernId
                && ($payload['new_disposition'] ?? null) === RepairOrderConcernDisposition::Approved->value;
        });

        return $event?->occurred_at;
    }

    /**
     * Latest approved-work scope for each concern, remembered for this request.
     *
     * @param  list<int>  $concernIds
     * @return Collection<int, ApprovedWorkScope>
     */
    private function latestScopesByConcernId(array $concernIds): Collection
    {
        $concernIds = array_values(array_unique(array_map('intval', $concernIds)));
        sort($concernIds);

        return app(RepairOrderReadCache::class)->remember(
            'approved-scopes:'.implode(',', $concernIds),
            function () use ($concernIds): Collection {
                if ($concernIds === []) {
                    return collect();
                }

                return ApprovedWorkScope::query()
                    ->whereIn('repair_order_concern_id', $concernIds)
                    ->orderBy('id')
                    ->get()
                    ->groupBy(fn (ApprovedWorkScope $scope): int => (int) $scope->repair_order_concern_id)
                    ->map(fn (Collection $rows): ApprovedWorkScope => $rows->last());
            },
        );
    }
}
