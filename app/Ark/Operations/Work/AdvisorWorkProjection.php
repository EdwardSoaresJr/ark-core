<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class AdvisorWorkProjection
{
    public function __construct(
        private readonly EstimateTotalsCalculator $totalsCalculator,
    ) {}

    /**
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     today: list<array<string, mixed>>,
     *     tomorrow: list<array<string, mixed>>,
     *     upcoming: list<array<string, mixed>>,
     *     total_count: int,
     *     overdue_count: int,
     *     overdue_opportunity_cents: int,
     *     overdue_opportunity_label: ?string,
     * }
     */
    public function followUpsForShop(?User $viewer = null): array
    {
        $items = $this->sortItemsForViewer(
            $this->openFollowUpQuery()->get(),
            $viewer?->id,
        );

        $grouped = $this->groupItems($items, 'follow_up', $viewer?->id);
        $overdueItems = $items->filter(fn (AdvisorFollowUp $item): bool => $this->bucket($item->due_at) === 'overdue');
        $opportunity = $this->overdueOpportunitySummary($overdueItems);

        return [
            ...$grouped,
            'overdue_count' => count($grouped['overdue']),
            ...$opportunity,
        ];
    }

    /**
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     today: list<array<string, mixed>>,
     *     tomorrow: list<array<string, mixed>>,
     *     upcoming: list<array<string, mixed>>,
     *     total_count: int,
     * }
     */
    public function tasksForShop(?User $viewer = null): array
    {
        $items = $this->sortItemsForViewer(
            $this->openTaskQuery()->get(),
            $viewer?->id,
        );

        return $this->groupItems($items, 'task', $viewer?->id);
    }

    /**
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     today: list<array<string, mixed>>,
     *     tomorrow: list<array<string, mixed>>,
     *     upcoming: list<array<string, mixed>>,
     *     total_count: int,
     * }
     */
    public function completedTasksForShop(?User $viewer = null): array
    {
        $items = AdvisorTask::query()
            ->whereNotNull('completed_at')
            ->with(['creator', 'assignedUser', 'customer', 'repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.concerns', 'repairOrder.lines.concern', 'vehicle'])
            ->orderByDesc('completed_at')
            ->limit(50)
            ->get();

        return $this->groupItems($this->sortItemsForViewer($items, $viewer?->id), 'task', $viewer?->id);
    }

    /**
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     today: list<array<string, mixed>>,
     *     tomorrow: list<array<string, mixed>>,
     *     upcoming: list<array<string, mixed>>,
     *     total_count: int,
     * }
     */
    public function snoozedTasksForShop(?User $viewer = null): array
    {
        $items = $this->sortItemsForViewer(
            AdvisorTask::query()
                ->whereNull('completed_at')
                ->where('snoozed_until', '>', now())
                ->with(['creator', 'assignedUser', 'customer', 'repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.concerns', 'repairOrder.lines.concern', 'vehicle'])
                ->orderBy('snoozed_until')
                ->get(),
            $viewer?->id,
        );

        return $this->groupItems($items, 'task', $viewer?->id);
    }

    /**
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     today: list<array<string, mixed>>,
     *     tomorrow: list<array<string, mixed>>,
     *     upcoming: list<array<string, mixed>>,
     *     total_count: int,
     *     overdue_count: int,
     *     overdue_opportunity_cents: int,
     *     overdue_opportunity_label: ?string,
     * }
     */
    public function snoozedFollowUpsForShop(?User $viewer = null): array
    {
        $items = $this->sortItemsForViewer(
            AdvisorFollowUp::query()
                ->whereNull('completed_at')
                ->where('snoozed_until', '>', now())
                ->with(['creator', 'assignee', 'customer', 'repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.concerns', 'repairOrder.lines.concern', 'vehicle'])
                ->orderBy('snoozed_until')
                ->get(),
            $viewer?->id,
        );

        $grouped = $this->groupItems($items, 'follow_up', $viewer?->id);

        return [
            ...$grouped,
            'overdue_count' => count($grouped['overdue']),
            'overdue_opportunity_cents' => 0,
            'overdue_opportunity_label' => null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function openFollowUpsForCustomer(Customer $customer, ?User $viewer = null): array
    {
        return $this->sortItemsForViewer(
            $this->openFollowUpQuery()
                ->where(function ($query) use ($customer): void {
                    $query->where('customer_id', $customer->id)
                        ->orWhereHas('repairOrder', fn ($repairOrders) => $repairOrders->where('customer_id', $customer->id));
                })
                ->get(),
            $viewer?->id,
        )
            ->map(fn (AdvisorFollowUp $item): array => $this->presentItem($item, 'follow_up', $viewer?->id))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function openTasksForCustomer(Customer $customer, ?User $viewer = null): array
    {
        return $this->sortItemsForViewer(
            $this->openTaskQuery()
                ->where(function ($query) use ($customer): void {
                    $query->where('customer_id', $customer->id)
                        ->orWhereHas('repairOrder', fn ($repairOrders) => $repairOrders->where('customer_id', $customer->id));
                })
                ->get(),
            $viewer?->id,
        )
            ->map(fn (AdvisorTask $item): array => $this->presentItem($item, 'task', $viewer?->id))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function openFollowUpsForRepairOrder(RepairOrder $repairOrder, ?User $viewer = null): array
    {
        return $this->sortItemsForViewer(
            $this->openFollowUpQuery()
                ->where('repair_order_id', $repairOrder->id)
                ->get(),
            $viewer?->id,
        )
            ->map(fn (AdvisorFollowUp $item): array => $this->presentItem($item, 'follow_up', $viewer?->id))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function openTasksForRepairOrder(RepairOrder $repairOrder, ?User $viewer = null): array
    {
        return $this->sortItemsForViewer(
            $this->openTaskQuery()
                ->where('repair_order_id', $repairOrder->id)
                ->get(),
            $viewer?->id,
        )
            ->map(fn (AdvisorTask $item): array => $this->presentItem($item, 'task', $viewer?->id))
            ->all();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<AdvisorFollowUp>
     */
    private function openFollowUpQuery()
    {
        return AdvisorFollowUp::query()
            ->whereNull('completed_at')
            ->where(function ($query): void {
                $query->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now());
            })
            ->with(['creator', 'assignee', 'customer', 'repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.concerns', 'repairOrder.lines.concern', 'vehicle'])
            ->orderBy('due_at');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<AdvisorTask>
     */
    private function openTaskQuery()
    {
        return AdvisorTask::query()
            ->whereNull('completed_at')
            ->where(function ($query): void {
                $query->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now());
            })
            ->with(['creator', 'assignedUser', 'customer', 'repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.concerns', 'repairOrder.lines.concern', 'vehicle'])
            ->orderBy('due_at');
    }

    /**
     * @param  Collection<int, AdvisorFollowUp|AdvisorTask>  $items
     * @return array{
     *     overdue: list<array<string, mixed>>,
     *     today: list<array<string, mixed>>,
     *     tomorrow: list<array<string, mixed>>,
     *     upcoming: list<array<string, mixed>>,
     *     total_count: int,
     * }
     */
    private function groupItems(Collection $items, string $kind, ?int $viewerUserId = null): array
    {
        $overdue = [];
        $today = [];
        $tomorrow = [];
        $upcoming = [];

        foreach ($items as $item) {
            $row = $this->presentItem($item, $kind, $viewerUserId);

            match ($this->bucket($item->due_at)) {
                'overdue' => $overdue[] = $row,
                'today' => $today[] = $row,
                'tomorrow' => $tomorrow[] = $row,
                default => $upcoming[] = $row,
            };
        }

        return [
            'overdue' => $overdue,
            'today' => $today,
            'tomorrow' => $tomorrow,
            'upcoming' => $upcoming,
            'total_count' => count($overdue) + count($today) + count($tomorrow) + count($upcoming),
        ];
    }

    /**
     * @param  Collection<int, AdvisorFollowUp|AdvisorTask>  $items
     * @return Collection<int, AdvisorFollowUp|AdvisorTask>
     */
    private function sortItemsForViewer(Collection $items, ?int $viewerUserId): Collection
    {
        if ($viewerUserId === null) {
            return $items->sortBy(fn (Model $item) => $item->due_at?->timestamp ?? PHP_INT_MAX)->values();
        }

        return $items->sortBy([
            fn (Model $item): int => (int) $item->created_by_user_id === $viewerUserId ? 0 : 1,
            fn (Model $item) => $item->due_at?->timestamp ?? PHP_INT_MAX,
        ])->values();
    }

    /**
     * @param  Collection<int, AdvisorFollowUp>  $overdueItems
     * @return array{overdue_opportunity_cents: int, overdue_opportunity_label: ?string}
     */
    private function overdueOpportunitySummary(Collection $overdueItems): array
    {
        $centsByRepairOrder = [];

        foreach ($overdueItems as $item) {
            if ($item->repair_order_id === null || isset($centsByRepairOrder[$item->repair_order_id])) {
                continue;
            }

            $repairOrder = $item->repairOrder;

            if ($repairOrder === null) {
                continue;
            }

            $centsByRepairOrder[$item->repair_order_id] = $this->opportunityCentsFor($repairOrder);
        }

        $totalCents = array_sum($centsByRepairOrder);

        return [
            'overdue_opportunity_cents' => $totalCents,
            'overdue_opportunity_label' => $totalCents > 0
                ? '$'.number_format($totalCents / 100, 0)
                : null,
        ];
    }

    private function opportunityCentsFor(RepairOrder $repairOrder): int
    {
        $approvedCents = $this->totalsCalculator->approvedTotalsForRead($repairOrder)->totalCents();

        if ($approvedCents > 0) {
            return $approvedCents;
        }

        return $this->totalsCalculator->totalsFor($repairOrder)->totalCents();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentItem(Model $item, string $kind, ?int $viewerUserId = null): array
    {
        /** @var AdvisorFollowUp|AdvisorTask $item */
        $customer = $item->customer;
        $repairOrder = $item->repairOrder;

        if ($customer === null && $repairOrder?->customer !== null) {
            $customer = $repairOrder->customer;
        }

        $customerName = $customer !== null ? $customer->name : null;
        $vehicle = $item->vehicle ?? $repairOrder?->vehicle;
        $vehicleLabel = $vehicle !== null
            ? trim(collect([$vehicle->year, $vehicle->make, $vehicle->model])->filter()->implode(' '))
            : null;

        $context = $this->contextLabel($item, $customer, $repairOrder);
        $dollarsAtRiskCents = $kind === 'follow_up' && $repairOrder !== null
            ? $this->opportunityCentsFor($repairOrder)
            : 0;
        $assignee = $kind === 'follow_up' ? $item->assignee : $item->assignedUser;
        $assignedUserId = $kind === 'follow_up' ? $item->assigned_to_user_id : $item->assigned_user_id;
        $assignedToLabel = $assignee?->name ?? $item->creator?->name ?? 'Shop';
        $isMine = $viewerUserId !== null && (
            (int) $item->created_by_user_id === $viewerUserId
            || (int) $assignedUserId === $viewerUserId
        );
        $scheduleBucket = $this->bucket($item->due_at);
        $displayTimezone = config('app.display_timezone');

        return [
            'id' => $item->id,
            'kind' => $kind,
            'notes' => $item->notes,
            'customer_name' => $customerName,
            'vehicle_label' => $vehicleLabel !== '' ? $vehicleLabel : null,
            'vin_label' => $vehicle !== null && $vehicle->hasVin() ? $vehicle->authoritativeVin() : ($vehicle !== null ? 'VIN not recorded' : null),
            'mileage_label' => $repairOrder !== null && filled($repairOrder->mileage_in)
                ? number_format((int) $repairOrder->mileage_in).' mi'
                : ($repairOrder !== null ? 'Mileage not recorded' : null),
            'concern_label' => $this->concernLabel($repairOrder),
            'approved_total_label' => $repairOrder !== null
                ? '$'.number_format($this->totalsCalculator->approvedTotalsForRead($repairOrder)->totalCents() / 100, 2)
                : null,
            'estimate_status_label' => $repairOrder === null
                ? null
                : ($repairOrder->current_presentation_revision_id ? 'Estimate presented' : 'Estimate not presented'),
            'assigned_to_label' => $assignedToLabel,
            'assigned_user_id' => $assignedUserId,
            'is_mine' => $isMine,
            'is_snoozed' => $item->snoozed_until !== null && $item->snoozed_until->isFuture(),
            'snoozed_until_label' => $item->snoozed_until?->timezone($displayTimezone)->format('M j, g:i A'),
            'created_by_user_id' => $item->created_by_user_id,
            'assign_url' => $kind === 'follow_up'
                ? route('operations.work.follow-ups.assign', $item)
                : route('operations.work.tasks.assign', $item),
            'snooze_url' => $kind === 'follow_up'
                ? route('operations.work.follow-ups.snooze', $item)
                : route('operations.work.tasks.snooze', $item),
            'dollars_at_risk_label' => $dollarsAtRiskCents > 0
                ? '$'.number_format($dollarsAtRiskCents / 100, 0)
                : null,
            'schedule_bucket' => $scheduleBucket,
            'schedule_label' => $this->scheduleLabel($item->due_at, $scheduleBucket),
            'due_time_label' => $item->due_at?->timezone($displayTimezone)->format('g:i A') ?? '',
            'due_at_label' => $item->due_at?->timezone($displayTimezone)->format('M j, g:i A') ?? '',
            'due_relative_label' => $this->dueRelativeLabel($item->due_at, $scheduleBucket),
            'context_label' => $context,
            'customer_url' => $customer !== null ? route('operations.customers.show', $customer) : null,
            'repair_order_url' => $repairOrder !== null ? route('operations.repair-orders.show', $repairOrder) : null,
            'estimate_url' => $repairOrder !== null
                ? route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder'])
                : null,
            'is_complete' => $item->completed_at !== null,
            'complete_url' => $kind === 'follow_up'
                ? route('operations.work.follow-ups.complete', $item)
                : route('operations.work.tasks.complete', $item),
        ];
    }

    private function concernLabel(?RepairOrder $repairOrder): ?string
    {
        if ($repairOrder === null) {
            return null;
        }

        $concern = $repairOrder->relationLoaded('concerns')
            ? $repairOrder->concerns->first()
            : $repairOrder->concerns()->orderBy('position')->first();
        $summary = trim((string) ($concern?->summary ?? $repairOrder->concern_summary ?? ''));

        return $summary !== '' ? $summary : 'Concern not recorded';
    }

    private function contextLabel(Model $item, ?Customer $customer, ?RepairOrder $repairOrder): string
    {
        if ($repairOrder !== null) {
            return 'RO #'.$repairOrder->repair_order_id;
        }

        if ($customer !== null) {
            return $customer->name;
        }

        if ($item->vehicle !== null) {
            return trim(collect([
                $item->vehicle->year,
                $item->vehicle->make,
                $item->vehicle->model,
            ])->filter()->implode(' '));
        }

        return 'Standalone';
    }

    private function bucket(?Carbon $dueAt): string
    {
        if (! $dueAt instanceof Carbon) {
            return 'upcoming';
        }

        $dueDay = $dueAt->copy()->timezone(config('app.display_timezone'))->startOfDay();
        $today = now()->timezone(config('app.display_timezone'))->startOfDay();
        $tomorrow = $today->copy()->addDay();

        if ($dueDay->lt($today)) {
            return 'overdue';
        }

        if ($dueDay->equalTo($today)) {
            return 'today';
        }

        if ($dueDay->equalTo($tomorrow)) {
            return 'tomorrow';
        }

        return 'upcoming';
    }

    private function scheduleLabel(?Carbon $dueAt, string $bucket): string
    {
        if (! $dueAt instanceof Carbon) {
            return '';
        }

        if ($bucket === 'overdue') {
            return $this->dueRelativeLabel($dueAt, $bucket);
        }

        $dueDay = $dueAt->copy()->timezone(config('app.display_timezone'))->startOfDay();
        $today = now()->timezone(config('app.display_timezone'))->startOfDay();
        $tomorrow = $today->copy()->addDay();

        return match (true) {
            $dueDay->equalTo($today) => 'Due today',
            $dueDay->equalTo($tomorrow) => 'Due tomorrow',
            default => 'Due '.$dueDay->format('D M j'),
        };
    }

    private function dueRelativeLabel(?Carbon $dueAt, ?string $bucket = null): string
    {
        if (! $dueAt instanceof Carbon) {
            return '';
        }

        $bucket ??= $this->bucket($dueAt);

        if ($bucket === 'overdue') {
            $days = max(1, (int) $dueAt->copy()->timezone(config('app.display_timezone'))->startOfDay()->diffInDays(
                now()->timezone(config('app.display_timezone'))->startOfDay(),
            ));

            return $days === 1 ? 'Overdue 1 day' : 'Overdue '.$days.' days';
        }

        return $this->scheduleLabel($dueAt, $bucket);
    }
}
