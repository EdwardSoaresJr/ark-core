<?php

namespace App\Ark\Operations\Today\Surface;

use App\Ark\Operations\Appointments\AppointmentSlotMinutes;
use App\Ark\Operations\Appointments\AppointmentStaffOptions;
use App\Ark\Operations\Appointments\SchedulingHours;
use App\Ark\Operations\Appointments\SchedulingWorkspaceProjection;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Today board for the shop dashboard. Uses open repair orders and the existing
 * scheduling projection. It does not send customer communications.
 */
final class ShopDashboardTodayBoard
{
    private const ATTENTION_LIMIT = 3;

    private const BAY_LIMIT = 4;

    public function __construct(
        private readonly SchedulingWorkspaceProjection $schedule,
        private readonly AppointmentStaffOptions $staff,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forUser(?User $user): array
    {
        $now = ShopDisplayTimezone::now();
        $settings = ShopSettings::current();
        $shopName = trim((string) ($settings->shop_name ?: 'Shop'));
        $day = $this->schedule->resolve($now->copy()->startOfDay(), 'day', 'agenda', $user);
        $cards = is_array($day['cards'] ?? null) ? $day['cards'] : [];

        return [
            'shop_name' => $shopName,
            'date_label' => $now->format('D, M j, Y'),
            'schedule_url' => route('operations.schedule'),
            'attention_url' => route('operations.communications.attention'),
            'attention' => $this->attention(),
            'attention_total' => $this->attentionTotal(),
            'bays' => $this->bays($cards, $day, $now),
            'service_schedule' => $this->serviceSchedule($cards, $user, $day, $now),
            'appointments' => $this->appointments($cards),
            'can_create_repair_order' => $user?->can('repair_orders.manage') ?? false,
            'create_repair_order_url' => route('operations.intake.create'),
            'show_financials' => $user?->can('financial.view') ?? false,
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function attention(): array
    {
        $repairOrders = $this->attentionOrders();

        $ranked = [];
        foreach ($repairOrders as $repairOrder) {
            $status = $repairOrder->workboardLaneStatus();
            $rank = match ($status->value) {
                RepairOrderStatus::WaitingApproval->value => 1,
                RepairOrderStatus::ReadyPickup->value => 2,
                RepairOrderStatus::Estimate->value => 3,
                RepairOrderStatus::Draft->value => 4,
                RepairOrderStatus::WaitingParts->value => 5,
                RepairOrderStatus::InProgress->value, RepairOrderStatus::QualityCheck->value => 6,
                default => 7,
            };
            $action = match ($status->value) {
                RepairOrderStatus::WaitingApproval->value => 'Follow up',
                RepairOrderStatus::ReadyPickup->value => 'Notify customer',
                RepairOrderStatus::Estimate->value => 'Finish estimate',
                RepairOrderStatus::Draft->value => 'Needs diagnosis',
                RepairOrderStatus::WaitingParts->value => 'Review parts',
                default => 'Open repair order',
            };
            $ranked[] = [
                'rank' => $rank,
                'title' => trim(($repairOrder->concern_summary ?: $status->label()).' · '.($repairOrder->customer?->name ?: 'Customer')),
                'detail' => 'RO #'.($repairOrder->repair_order_id ?: $repairOrder->id).' · '.$status->label(),
                'action' => $action,
                'url' => route('operations.repair-orders.show', $repairOrder),
                'tone' => match ($rank) {
                    1 => 'decision',
                    2 => 'pickup',
                    3 => 'estimate',
                    5 => 'approved',
                    default => 'neutral',
                },
            ];
        }

        usort($ranked, static fn (array $left, array $right): int => $left['rank'] <=> $right['rank']);

        $selected = array_slice($ranked, 0, self::ATTENTION_LIMIT);

        return array_map(static function (array $row): array {
            unset($row['rank']);

            return $row;
        }, $selected);
    }

    private function attentionTotal(): int
    {
        return RepairOrder::query()
            ->whereIn('status', RepairOrderStatus::operationalQueueValues())
            ->count();
    }

    /**
     * @return \Illuminate\Support\Collection<int, RepairOrder>
     */
    private function attentionOrders()
    {
        return RepairOrder::query()
            ->with(['customer', 'vehicle'])
            ->whereIn('status', RepairOrderStatus::operationalQueueValues())
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @param  array<string, mixed>  $day
     * @return array<string, mixed>
     */
    private function bays(array $cards, array $day, Carbon $now): array
    {
        $stations = $this->staff->schedulableWorkstations();
        $physical = [];
        $groupingIds = [];
        foreach ($stations as $station) {
            if ($this->isUnassignedGrouping($station, $stations->count())) {
                $groupingIds[] = (int) $station->id;
                continue;
            }
            $physical[] = $station;
        }
        $open = (string) ($day['open_time'] ?? '08:00');
        $close = (string) ($day['close_time'] ?? '17:00');
        $grid = max(60, (int) ($day['grid_minutes'] ?? 540));
        $hours = [];
        if (! $this->shopClosedOn($now)) {
            $cursor = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
            $end = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
            while ($cursor->lt($end)) {
                $hours[] = $cursor->format('g A');
                $cursor->addHour();
            }
        }

        $rows = [];
        foreach ($physical as $station) {
            $rows[] = $this->bayRow((int) $station->id, $station->displayLocation(), $cards, $grid, false, count($rows));
        }

        $unassigned = [];
        foreach ($cards as $card) {
            $workstationId = (int) ($card['workstation_id'] ?? 0);
            $truckId = (int) ($card['service_truck_id'] ?? 0);
            if ($truckId > 0) {
                continue;
            }
            if ($workstationId === 0 || in_array($workstationId, $groupingIds, true)) {
                $unassigned[] = $card;
            }
        }
        if ($unassigned !== []) {
            $rows[] = $this->bayRow(0, 'Unassigned', $unassigned, $grid, true, count($rows));
        }

        $visible = array_slice($rows, 0, self::BAY_LIMIT);
        $slotMinutes = AppointmentSlotMinutes::resolve();
        $openAt = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $closeAt = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        $dayClosed = $this->shopClosedOn($now);
        foreach ($visible as $index => $row) {
            if (empty($row['unassigned'])) {
                $visible[$index] = $this->withDayBlocks($row, 'bay', (int) $row['id'], $now, $open, $close, $grid);
            }
            $visible[$index]['status'] = $this->bayStatus($visible[$index], $cards, $now, $openAt, $closeAt, $slotMinutes);
        }

        return [
            'configured' => count($physical),
            'hidden' => max(0, count($rows) - count($visible)),
            'hours' => $hours,
            'hour_count' => max(1, count($hours)),
            'rows' => $visible,
            'next_opening' => $this->nextOpening($visible, $cards, $now, $open, $close, $slotMinutes),
            'closed' => $dayClosed || $now->lt($openAt) || $now->gte($closeAt),
            'slot_minutes' => $slotMinutes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $cards
     */
    private function nextOpening(array $rows, array $cards, Carbon $now, string $open, string $close, int $slotMinutes): string
    {
        if ($rows === []) {
            return 'No bays are configured for scheduled work.';
        }

        $openAt = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $closeAt = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        if ($this->shopClosedOn($now) || $now->gte($closeAt)) {
            return 'The shop is closed for today.';
        }

        $start = $this->nextBookableStart($now, $closeAt, $slotMinutes);
        if ($start === null) {
            return 'Fully booked. No remaining opening is on the schedule today.';
        }

        $openNow = [];
        foreach ($rows as $row) {
            if (! empty($row['unassigned'])) {
                continue;
            }
            if ($this->bayCanStart((int) $row['id'], $cards, $start, $slotMinutes, $closeAt)) {
                $openNow[] = $row['name'];
            }
        }
        if ($openNow !== [] && $now->gte($openAt) && $start->lte($now->copy()->addMinutes($slotMinutes))) {
            return 'Open now: '.$this->joinNames($openNow);
        }
        if ($openNow !== []) {
            return 'Next opening: '.$this->joinNames($openNow).' at '.$start->format('g:i A');
        }

        $cursor = $start->copy()->addMinutes($slotMinutes);
        while ($cursor->copy()->addMinutes($slotMinutes)->lte($closeAt)) {
            $names = [];
            foreach ($rows as $row) {
                if (! empty($row['unassigned'])) {
                    continue;
                }
                if ($this->bayCanStart((int) $row['id'], $cards, $cursor, $slotMinutes, $closeAt)) {
                    $names[] = $row['name'];
                }
            }
            if ($names !== []) {
                return 'Next opening: '.$this->joinNames($names).' at '.$cursor->format('g:i A');
            }
            $cursor->addMinutes($slotMinutes);
        }

        return 'Fully booked. No remaining opening is on the schedule today.';
    }

    private function resourceBlockedNow(string $type, int $id, Carbon $now): bool
    {
        if (! \App\Ark\Runtime\Database\SchemaPresence::hasTable('schedule_blocks')) {
            return false;
        }

        return \App\Ark\Operations\Scheduling\ScheduleBlock::query()
            ->where('resource_type', $type)
            ->where('resource_id', $id)
            ->where('starts_at', '<=', $now->copy()->utc())
            ->where('ends_at', '>', $now->copy()->utc())
            ->exists();
    }

    private function shopClosedOn(Carbon $now): bool
    {
        $hours = ShopSettings::current()->schedulingHours();
        $row = $hours[strtolower($now->englishDayOfWeek)] ?? null;

        return $row === null || ! ($row['enabled'] ?? false);
    }

    private function nextBookableStart(Carbon $now, Carbon $closeAt, int $slotMinutes): ?Carbon
    {
        $start = Carbon::instance(SchedulingHours::nextOpenSlot(
            ShopSettings::current()->schedulingHours(),
            $now,
            $slotMinutes,
        ));
        if (! $start->isSameDay($now) || $start->copy()->addMinutes($slotMinutes)->gt($closeAt)) {
            return null;
        }

        return $start;
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     */
    private function bayCanStart(int $bayId, array $cards, Carbon $start, int $slotMinutes, Carbon $closeAt): bool
    {
        $end = $start->copy()->addMinutes($slotMinutes);
        if ($end->gt($closeAt)) {
            return false;
        }
        foreach ($cards as $card) {
            if ((int) ($card['workstation_id'] ?? 0) !== $bayId) {
                continue;
            }
            $bookedStart = Carbon::parse((string) $card['starts_at'], $start->timezone);
            $bookedEnd = Carbon::parse((string) $card['ends_at'], $start->timezone);
            if ($start->lt($bookedEnd) && $end->gt($bookedStart)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $cards
     */
    private function bayStatus(array $row, array $cards, Carbon $now, Carbon $openAt, Carbon $closeAt, int $slotMinutes): string
    {
        if (! empty($row['unassigned'])) {
            return 'Not assigned to a bay';
        }
        if ($this->shopClosedOn($now) || $now->gte($closeAt)) {
            return 'Closed';
        }
        if ($now->lt($openAt)) {
            return 'Opens at '.$openAt->format('g:i A');
        }
        $bayId = (int) $row['id'];
        foreach ($cards as $card) {
            if ((int) ($card['workstation_id'] ?? 0) !== $bayId) {
                continue;
            }
            $bookedStart = Carbon::parse((string) $card['starts_at'], $now->timezone);
            $bookedEnd = Carbon::parse((string) $card['ends_at'], $now->timezone);
            if ($now->gte($bookedStart) && $now->lt($bookedEnd)) {
                return 'Booked until '.$bookedEnd->format('g:i A');
            }
        }
        $start = $this->nextBookableStart($now, $closeAt, $slotMinutes);
        if ($this->resourceBlockedNow('bay', $bayId, $now)) {
            return 'Unavailable';
        }
        if ($start !== null && $this->bayCanStart($bayId, $cards, $start, $slotMinutes, $closeAt)) {
            $appointments = array_values(array_filter(
                $row['blocks'] ?? [],
                fn (array $block): bool => ($block['kind'] ?? 'appointment') === 'appointment',
            ));

            return $appointments === [] ? 'Available' : 'Open now';
        }
        foreach ($cards as $card) {
            if ((int) ($card['workstation_id'] ?? 0) !== $bayId) {
                continue;
            }
            $bookedStart = Carbon::parse((string) $card['starts_at'], $now->timezone);
            if ($bookedStart->gt($now)) {
                return 'Reserved';
            }
        }

        return 'Fully booked';
    }

    /**
     * @param  list<string>  $names
     */
    private function joinNames(array $names): string
    {
        if (count($names) === 1) {
            return $names[0];
        }
        $last = array_pop($names);

        return implode(', ', $names).' and '.$last;
    }

    private function isUnassignedGrouping(object $station, int $stationCount): bool
    {
        if ($stationCount < 2) {
            return false;
        }

        $name = strtolower(trim((string) $station->name));

        return $name === 'main shop' && blank($station->location_label);
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return array<string, mixed>
     */
    private function bayRow(int $id, string $name, array $cards, int $grid, bool $unassigned, int $tone, string $resource = 'bay'): array
    {
        $blocks = [];
        $index = 0;
        foreach ($cards as $card) {
            if ($resource === 'truck' && (int) ($card['service_truck_id'] ?? 0) !== $id) {
                continue;
            }
            if ($resource === 'technician' && (int) ($card['technician_user_id'] ?? 0) !== $id) {
                continue;
            }
            if ($resource === 'bay' && ! $unassigned && (int) ($card['workstation_id'] ?? 0) !== $id) {
                continue;
            }
            $startMinutes = max(0, (int) ($card['minutes_from_open'] ?? 0));
            $duration = max(15, (int) ($card['duration_minutes'] ?? 30));
            $service = trim((string) ($card['concern'] ?? ''));
            $time = trim((string) ($card['time_label'] ?? ''));
            $ends = trim((string) ($card['ends_label'] ?? ''));
            $vehicle = trim((string) ($card['vehicle_label'] ?? ''));
            $technician = trim((string) ($card['technician_label'] ?? ''));
            $range = $time !== '' && $ends !== '' ? $time.'–'.$ends : $time;
            $left = min(100, round($startMinutes / $grid * 100, 2));
            $width = min(100 - $left, round($duration / $grid * 100, 2));
            $job = $service !== '' ? $service : ($vehicle !== '' ? $vehicle : 'Appointment');
            $bar = trim($job.($range !== '' ? ' · '.$range : ''));
            $detail = trim(implode(' · ', array_filter([$vehicle, $service, $technician, $range])));
            $blocks[] = [
                'vehicle' => $vehicle !== '' ? $vehicle : 'Appointment',
                'service' => $service,
                'range' => $range,
                'label' => $detail !== '' ? $detail : $bar,
                'bar' => $bar,
                'detail' => $detail !== '' ? $detail : $bar,
                'tone' => ($tone + $index) % 4,
                'left' => $left,
                'width' => $width,
                'caption_side' => ($left + $width) >= 68 ? 'before' : 'after',
                'lane' => 0,
                'url' => (string) ($card['show_url'] ?? route('operations.schedule')),
            ];
            $index++;
        }

        $blocks = $this->placeBayLanes($blocks);
        $first = $blocks[0] ?? null;
        $lanes = 1;
        foreach ($blocks as $block) {
            $lanes = max($lanes, ((int) $block['lane']) + 1);
        }

        return [
            'id' => $id,
            'name' => $name,
            'vehicle' => $first['vehicle'] ?? '',
            'blocks' => $blocks,
            'lanes' => $lanes,
            'unassigned' => $unassigned,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private function placeBayLanes(array $blocks): array
    {
        usort($blocks, static fn (array $left, array $right): int => $left['left'] <=> $right['left']);
        $laneEnds = [];
        foreach ($blocks as $index => $block) {
            $lane = 0;
            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $block['left'] + 0.01) {
                $lane++;
            }
            $blocks[$index]['lane'] = $lane;
            $laneEnds[$lane] = $block['left'] + $block['width'];
        }

        return $blocks;
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return array<string, mixed>
     */
    private function serviceSchedule(array $cards, ?User $user, array $day, Carbon $now): array
    {
        $mode = ShopSettings::current()->serviceOperationMode();
        $requested = request()->query('schedule_view');
        $views = $mode->views();
        $view = is_string($requested) && in_array($requested, $views, true)
            ? $requested
            : $mode->defaultView();

        if ($user !== null && is_string($requested) && in_array($requested, $views, true)) {
            session(['service_schedule_view.'.$user->id => $view]);
        } elseif ($user !== null && ! is_string($requested)) {
            $saved = session('service_schedule_view.'.$user->id);
            if (is_string($saved) && in_array($saved, $views, true)) {
                $view = $saved;
            }
        }

        $grid = max(60, (int) ($day['grid_minutes'] ?? 540));
        $open = (string) ($day['open_time'] ?? '08:00');
        $close = (string) ($day['close_time'] ?? '17:00');
        $hours = [];
        if (! $this->shopClosedOn($now)) {
            $cursor = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
            $end = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
            while ($cursor->lt($end)) {
                $hours[] = $cursor->format('g A');
                $cursor->addHour();
            }
        }

        $stops = [];
        $unassigned = [];
        foreach ($cards as $card) {
            $truckId = isset($card['service_truck_id']) ? (int) $card['service_truck_id'] : 0;
            $bayId = isset($card['workstation_id']) ? (int) $card['workstation_id'] : 0;
            $stop = [
                'id' => (int) ($card['id'] ?? 0),
                'time' => (string) ($card['time_label'] ?? ''),
                'ends' => (string) ($card['ends_label'] ?? ''),
                'customer' => (string) ($card['customer_name'] ?? 'Customer'),
                'vehicle' => (string) ($card['vehicle_label'] ?? 'Vehicle'),
                'service' => (string) ($card['concern'] ?? ''),
                'status' => (string) ($card['status_label'] ?? ''),
                'address' => (string) ($card['service_address_label'] ?? $card['location_label'] ?? ''),
                'technician' => (string) ($card['technician_label'] ?? $card['technician_name'] ?? ''),
                'truck' => (string) ($card['service_truck_name'] ?? ''),
                'truck_id' => $truckId > 0 ? $truckId : null,
                'url' => (string) ($card['show_url'] ?? ''),
                'type_label' => $this->unassignedTypeLabel($card),
            ];
            $stops[] = $stop;
            if ($truckId === 0 && $bayId === 0) {
                $unassigned[] = $stop;
            }
        }

        $trucks = [];
        if ($mode->usesTrucks() && \App\Ark\Runtime\Database\SchemaPresence::hasTable('service_trucks')) {
            foreach (\App\Ark\Operations\Scheduling\ServiceTruck::query()->where('is_active', true)->orderBy('name')->get() as $index => $truck) {
                $row = $this->bayRow((int) $truck->id, (string) $truck->name, $cards, $grid, false, $index, 'truck');
                $trucks[] = [
                    'id' => (int) $truck->id,
                    'name' => (string) $truck->name,
                    'vehicle' => $row['vehicle'],
                    'blocks' => $row['blocks'],
                    'lanes' => $row['lanes'],
                    'stops' => array_values(array_filter(
                        $stops,
                        fn (array $stop): bool => $stop['truck_id'] === (int) $truck->id,
                    )),
                ];
            }
        }

        $canAssign = $user?->can('repair_orders.manage') ?? false;
        $assignOptions = [
            'technicians' => $this->staff->technicians()->map(fn (User $technician): array => [
                'id' => (int) $technician->id,
                'name' => (string) $technician->name,
            ])->all(),
            'workstations' => $this->staff->schedulableWorkstations()->map(fn ($bay): array => [
                'id' => (int) $bay->id,
                'label' => $bay->displayLocation(),
            ])->all(),
            'trucks' => collect($trucks)->map(fn (array $truck): array => [
                'id' => $truck['id'],
                'label' => $truck['name'],
            ])->all(),
        ];

        $schedule = \App\Ark\Operations\Scheduling\DashboardResourceSchedule::current();
        $visible = array_values(array_filter($schedule['groups'], fn (array $group): bool => $group['visible']));
        $requestedGroup = is_string($requested) ? $requested : null;
        $visibleKeys = array_column($visible, 'key');
        if ($requestedGroup !== null && in_array($requestedGroup, $visibleKeys, true)) {
            $view = $requestedGroup;
        } elseif ($user !== null && ! is_string($requested)) {
            $saved = session('service_schedule_view.'.$user->id);
            $view = is_string($saved) && in_array($saved, $visibleKeys, true) ? $saved : $schedule['default_view'];
        } else {
            $view = in_array($schedule['default_view'], $visibleKeys, true) ? $schedule['default_view'] : ($visibleKeys[0] ?? 'bays');
        }
        if ($user !== null && is_string($requested) && in_array($requested, $visibleKeys, true)) {
            session(['service_schedule_view.'.$user->id => $view]);
        }

        $selected = null;
        foreach ($visible as $group) {
            if ($group['key'] === $view) {
                $selected = $group;
                break;
            }
        }
        $kind = $selected['kind'] ?? 'bays';
        $rows = $this->resourceRows($kind, $selected, $cards, $grid, $now, $open, $close);
        $nowPercent = $this->nowPercent($now, $open, $close, $grid);

        return [
            'mode' => $mode->value,
            'views' => $visibleKeys !== [] ? $visibleKeys : $views,
            'view' => $view,
            'show_bays' => $kind === 'bays',
            'stops' => $stops,
            'trucks' => $trucks,
            'unassigned' => $unassigned,
            'hours' => $hours,
            'hour_count' => max(1, count($hours)),
            'can_assign' => $canAssign,
            'assign_options' => $assignOptions,
            'uses_bays' => $mode->usesBays(),
            'uses_trucks' => $mode->usesTrucks(),
            'title' => \App\Ark\Operations\Scheduling\DashboardResourceSchedule::titleFor($visible),
            'show_tabs' => count($visible) > 1,
            'groups' => $visible,
            'kind' => $kind,
            'rows' => $rows,
            'now_percent' => $nowPercent,
            'empty' => $visible === []
                ? 'No schedule resources are configured for this shop.'
                : ($rows === [] && $kind !== 'appointments' ? 'No '.$selected['label'].' are configured for scheduled work.' : null),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $group
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    private function resourceRows(?string $kind, ?array $group, array $cards, int $grid, Carbon $now, string $open, string $close): array
    {
        if ($kind === 'trucks') {
            $rows = [];
            if (\App\Ark\Runtime\Database\SchemaPresence::hasTable('service_trucks')) {
                foreach (\App\Ark\Operations\Scheduling\ServiceTruck::query()->where('is_active', true)->where('accepts_scheduled_work', true)->orderBy('name')->get() as $index => $truck) {
                    $row = $this->withDayBlocks(
                        $this->bayRow((int) $truck->id, (string) $truck->name, $cards, $grid, false, $index, 'truck'),
                        'truck',
                        (int) $truck->id,
                        $now,
                        $open,
                        $close,
                        $grid,
                    );
                    $row['status'] = $this->resourceStatus('truck', (int) $truck->id, 'service_truck_id', $row, $cards, $now, $open, $close);
                    $rows[] = $row;
                }
            }

            return $rows;
        }
        if ($kind === 'technicians') {
            $rows = [];
            foreach ($this->staff->technicians() as $index => $technician) {
                $row = $this->withDayBlocks(
                    $this->bayRow((int) $technician->id, (string) $technician->name, $cards, $grid, false, $index, 'technician'),
                    'technician',
                    (int) $technician->id,
                    $now,
                    $open,
                    $close,
                    $grid,
                );
                $row['status'] = $this->resourceStatus('technician', (int) $technician->id, 'technician_user_id', $row, $cards, $now, $open, $close);
                $rows[] = $row;
            }

            return $rows;
        }
        if ($kind === 'custom') {
            $rows = [];
            foreach (($group['resources'] ?? []) as $index => $resource) {
                $rows[] = [
                    'id' => $index + 1,
                    'name' => (string) $resource['name'],
                    'vehicle' => '',
                    'blocks' => [],
                    'lanes' => 1,
                    'unassigned' => false,
                    'status' => 'No appointment is linked to this resource',
                ];
            }

            return $rows;
        }

        return [];
    }

    private function resourceStatus(string $type, int $id, string $cardKey, array $row, array $cards, Carbon $now, string $open, string $close): string
    {
        $openAt = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $closeAt = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        if ($this->shopClosedOn($now) || $now->gte($closeAt)) {
            return 'Closed';
        }
        if ($now->lt($openAt)) {
            return 'Opens at '.$openAt->format('g:i A');
        }
        if ($this->resourceBlockedNow($type, $id, $now)) {
            return 'Unavailable';
        }
        foreach ($cards as $card) {
            if ((int) ($card[$cardKey] ?? 0) !== $id) {
                continue;
            }
            $bookedStart = Carbon::parse((string) $card['starts_at'], $now->timezone);
            $bookedEnd = Carbon::parse((string) $card['ends_at'], $now->timezone);
            if ($now->gte($bookedStart) && $now->lt($bookedEnd)) {
                return 'Occupied until '.$bookedEnd->format('g:i A');
            }
        }

        $slotMinutes = AppointmentSlotMinutes::resolve();
        if ($now->copy()->addMinutes($slotMinutes)->gt($closeAt)) {
            return 'Fully booked';
        }

        $appointments = array_values(array_filter(
            $row['blocks'] ?? [],
            fn (array $block): bool => ($block['kind'] ?? 'appointment') === 'appointment',
        ));

        return $appointments === [] ? 'Available' : 'Open now';
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withDayBlocks(array $row, string $type, int $id, Carbon $now, string $open, string $close, int $grid): array
    {
        if ($id < 1 || ! \App\Ark\Runtime\Database\SchemaPresence::hasTable('schedule_blocks')) {
            return $row;
        }

        $openAt = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $closeAt = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        $blocks = \App\Ark\Operations\Scheduling\ScheduleBlock::query()
            ->where('resource_type', $type)
            ->where('resource_id', $id)
            ->where('starts_at', '<', $closeAt->copy()->utc())
            ->where('ends_at', '>', $openAt->copy()->utc())
            ->orderBy('starts_at')
            ->get();

        foreach ($blocks as $block) {
            $start = $block->starts_at->copy()->timezone($now->timezone);
            $end = $block->ends_at->copy()->timezone($now->timezone);
            if ($start->lt($openAt)) {
                $start = $openAt->copy();
            }
            if ($end->gt($closeAt)) {
                $end = $closeAt->copy();
            }
            if ($end->lte($start)) {
                continue;
            }
            $startMinutes = max(0, $openAt->diffInMinutes($start));
            $duration = max(15, $start->diffInMinutes($end));
            $left = min(100, round($startMinutes / max(1, $grid) * 100, 2));
            $width = min(100 - $left, round($duration / max(1, $grid) * 100, 2));
            $reason = trim((string) $block->reason);
            $label = $reason !== '' ? $reason : 'Blocked';
            $row['blocks'][] = [
                'kind' => 'block',
                'vehicle' => '',
                'service' => '',
                'range' => $start->format('g:i A').'–'.$end->format('g:i A'),
                'label' => $label,
                'bar' => $label,
                'detail' => $label.' · '.$start->format('g:i A').'–'.$end->format('g:i A'),
                'tone' => 'blocked',
                'left' => $left,
                'width' => $width,
                'caption_side' => 'after',
                'lane' => 0,
                'url' => '',
            ];
        }

        $row['blocks'] = $this->placeBayLanes($row['blocks'] ?? []);
        $lanes = 1;
        foreach ($row['blocks'] as $placed) {
            $lanes = max($lanes, ((int) $placed['lane']) + 1);
        }
        $row['lanes'] = $lanes;

        return $row;
    }

    private function nowPercent(Carbon $now, string $open, string $close, int $grid): ?float
    {
        $openAt = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $closeAt = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        if ($now->lt($openAt) || $now->gte($closeAt) || $grid < 1) {
            return null;
        }

        return round(min(100, max(0, $openAt->diffInMinutes($now) / $grid * 100)), 2);
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function unassignedTypeLabel(array $card): string
    {
        $locationLabel = trim((string) ($card['service_location_label'] ?? ''));
        if ($locationLabel !== '') {
            return $locationLabel;
        }

        $arrivalLabel = trim((string) ($card['arrival_type_label'] ?? ''));
        if ($arrivalLabel !== '') {
            return $arrivalLabel;
        }

        $statusLabel = trim((string) ($card['status_label'] ?? ''));
        if ($statusLabel !== '') {
            return $statusLabel;
        }

        return '';
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    private function appointments(array $cards): array
    {
        $rows = [];
        foreach ($cards as $card) {
            $rows[] = [
                'time' => (string) ($card['time_label'] ?? ''),
                'customer' => (string) ($card['customer_name'] ?? 'Customer'),
                'customer_url' => (string) ($card['customer_url'] ?? ''),
                'vehicle' => (string) ($card['vehicle_label'] ?? 'Vehicle'),
                'service' => (string) ($card['concern'] ?? ''),
                'technician' => (string) ($card['technician_label'] ?? ''),
                'status' => (string) ($card['status_label'] ?? ''),
                'repair_order' => (string) ($card['repair_order_number'] ?? ''),
                'repair_order_url' => (string) ($card['repair_order_url'] ?? ''),
                'url' => (string) ($card['show_url'] ?? ''),
            ];
        }

        return $rows;
    }
}
