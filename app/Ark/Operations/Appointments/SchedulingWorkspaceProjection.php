<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Day / week Scheduling Workspace - packages calendar once per request.
 * Soft-capacity day board + DayLens chips (projection-owned filters).
 */
final class SchedulingWorkspaceProjection
{
    public function __construct(
        private readonly AppointmentScheduleRowPresenter $rows,
        private readonly AppointmentStaffOptions $staff,
        private readonly OperationalCapacityProjection $capacity,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resolve(
        Carbon $focusDay,
        string $view = 'day',
        string $lanes = 'agenda',
        ?User $viewer = null,
        bool $showEmptyLanes = false,
        string|DayLens|null $lens = null,
        string|WeekAllocate|null $allocate = null,
    ): array {
        $board = ScheduleBoardView::parse($view);
        $lanes = in_array($lanes, ['agenda', 'workstation', 'technician', 'resource'], true) ? $lanes : 'agenda';
        $selectedLens = $lens instanceof DayLens ? $lens : DayLens::parse(is_string($lens) ? $lens : null);
        $weekAllocate = $allocate instanceof WeekAllocate
            ? $allocate
            : WeekAllocate::parse(is_string($allocate) ? $allocate : null);
        if ($board !== ScheduleBoardView::Week) {
            $weekAllocate = WeekAllocate::Day;
        }

        $operationMode = ShopSettings::current()->serviceOperationMode();
        if ($weekAllocate === WeekAllocate::Workstation && ! $operationMode->usesBays()) {
            $weekAllocate = WeekAllocate::Day;
        }
        if ($weekAllocate === WeekAllocate::Truck && ! $operationMode->usesTrucks()) {
            $weekAllocate = WeekAllocate::Day;
        }

        $timezone = ShopDisplayTimezone::resolve();
        $focus = Carbon::parse($focusDay->toDateString(), $timezone)->startOfDay();
        $hours = ShopSettings::current()->schedulingHours();
        $dayKey = strtolower($focus->englishDayOfWeek);
        $dayHours = $hours[$dayKey] ?? ['enabled' => true, 'open' => '08:00', 'close' => '17:00'];
        $dayClosed = ! ($dayHours['enabled'] ?? false);

        $open = $focus->copy()->setTimeFromTimeString((string) ($dayHours['open'] ?? '08:00'));
        $close = $focus->copy()->setTimeFromTimeString((string) ($dayHours['close'] ?? '17:00'));

        $weekStart = $focus->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $monthStart = $focus->copy()->startOfMonth()->startOfDay();
        [$rangeStart, $rangeEnd] = $board->range($focus);
        $focusDate = $focus->toDateString();
        $isDay = $board === ScheduleBoardView::Day;

        $appointmentRelations = ['customer', 'vehicle', 'advisor', 'technician', 'workstation', 'repairOrder'];
        if (\App\Ark\Runtime\Database\SchemaPresence::hasColumn('appointments', 'service_truck_id')) {
            $appointmentRelations[] = 'serviceTruck';
        }

        $appointments = Appointment::query()
            ->with($appointmentRelations)
            ->where('starts_at', '<', $rangeEnd->copy()->utc())
            ->where('ends_at', '>', $rangeStart->copy()->utc())
            ->whereNot('status', AppointmentStatus::Canceled)
            ->orderBy('starts_at')
            ->get();

        $rangeCards = $appointments->map(
            function (Appointment $appointment) use ($viewer, $open, $focusDate, $isDay): array {
                $card = $this->rows->present($appointment, $viewer);
                $start = ShopDisplayTimezone::present($appointment->starts_at);
                if ($isDay && $start->toDateString() === $focusDate) {
                    $card['minutes_from_open'] = max(0, (int) $open->diffInMinutes($start, false));
                }

                return $card;
            },
        )->values()->all();

        $dayCards = array_values(array_filter(
            $rangeCards,
            fn (array $card): bool => str_starts_with((string) $card['starts_at'], $focusDate),
        ));
        $chipSource = $isDay ? $dayCards : $rangeCards;

        $slotMinutes = AppointmentSlotMinutes::resolve();
        $slots = [];
        if ($isDay) {
            $cursor = $open->copy();
            while ($cursor->lt($close)) {
                $slotEnd = $cursor->copy()->addMinutes($slotMinutes);
                $slots[] = [
                    'starts_at' => $cursor->format('Y-m-d\TH:i'),
                    'ends_at' => $slotEnd->format('Y-m-d\TH:i'),
                    'label' => $cursor->format('g:i A'),
                    'minutes_from_open' => (int) $open->diffInMinutes($cursor),
                ];
                $cursor->addMinutes($slotMinutes);
            }
        }

        $chips = $this->buildDayLensChips($chipSource, $selectedLens, $operationMode);
        $selectedChip = collect($chips)->firstWhere('selected', true) ?? $chips[0];
        $selectedLens = DayLens::parse((string) ($selectedChip['key'] ?? DayLens::KIND_AGENDA));
        $visibleRangeCards = $selectedLens->filterCards($rangeCards, $operationMode);
        $visibleDayCards = $selectedLens->filterCards($dayCards, $operationMode);

        $assignOptions = $this->assignOptions();
        $laneBundle = ['rows' => [], 'show_empty_lanes' => false, 'empty_lanes_hidden' => 0];
        if ($isDay && $lanes === 'resource') {
            [$lanes, $laneBundle] = $this->resourceLanes($visibleDayCards, $dayCards, $assignOptions, $operationMode, $selectedLens->isAgenda());
        } elseif ($isDay) {
            $laneBundle = $this->laneRows($lanes, $visibleDayCards, 'day', $showEmptyLanes);
        } elseif ($lanes === 'resource') {
            $lanes = 'agenda';
        }
        if ($isDay && $lanes === 'agenda' && isset($laneBundle['rows'][0])) {
            $laneBundle['rows'][0]['label'] = (string) ($selectedChip['label'] ?? 'Agenda');
        }
        $gridMinutes = max(60, (int) $open->diffInMinutes($close));
        $capacityView = $board === ScheduleBoardView::Day ? 'day' : 'week';
        $capacityRail = $this->capacity->resolve($focus, $capacityView);

        $weekDays = $this->weekDays($weekStart, $visibleRangeCards, 7);
        $monthWeeks = $this->monthWeeks($monthStart, $visibleRangeCards);
        if ($board === ScheduleBoardView::Month) {
            $monthWeeks = $this->attachMonthDayLoad($monthWeeks);
        }

        $weekAllocation = null;
        if ($board === ScheduleBoardView::Week && $weekAllocate->isResource()) {
            $weekAllocation = $this->weekAllocationBoard($weekAllocate, $weekStart, $visibleRangeCards);
        }

        return [
            'view' => $board->value,
            'view_options' => array_map(
                fn (ScheduleBoardView $option): array => [
                    'key' => $option->value,
                    'label' => $option->label(),
                    'selected' => $option === $board,
                ],
                ScheduleBoardView::cases(),
            ),
            'lanes' => $lanes,
            'allocate' => $weekAllocate->value,
            'allocate_options' => array_values(array_map(
                fn (WeekAllocate $option): array => [
                    'key' => $option->value,
                    'label' => $option->label(),
                    'selected' => $option === $weekAllocate,
                ],
                array_filter(
                    WeekAllocate::cases(),
                    function (WeekAllocate $option) use ($operationMode): bool {
                        return match ($option) {
                            WeekAllocate::Workstation => $operationMode->usesBays(),
                            WeekAllocate::Truck => $operationMode->usesTrucks(),
                            default => true,
                        };
                    },
                ),
            )),
            'lens' => $selectedLens->key(),
            'chips' => $chips,
            'focus_date' => $focusDate,
            'focus_label' => $board->focusLabel($focus),
            'prev_date' => $focus->copy()->subDay()->toDateString(),
            'next_date' => $focus->copy()->addDay()->toDateString(),
            'nav_prev_date' => $board->navPrev($focus)->toDateString(),
            'nav_next_date' => $board->navNext($focus)->toDateString(),
            'today_date' => ShopDisplayTimezone::now()->toDateString(),
            'open_time' => $open->format('H:i'),
            'close_time' => $close->format('H:i'),
            'day_closed' => $dayClosed,
            'grid_minutes' => $gridMinutes,
            'slot_minutes' => $slotMinutes,
            'slots' => $slots,
            'lane_rows' => $laneBundle['rows'],
            'show_empty_lanes' => $laneBundle['show_empty_lanes'],
            'empty_lanes_hidden' => $laneBundle['empty_lanes_hidden'],
            'cards' => $visibleDayCards,
            'total_count' => count($visibleRangeCards),
            'agenda_count' => count($dayCards),
            'capacity_rail' => $capacityRail,
            'create_base_url' => route('operations.schedule'),
            'week_days' => $weekDays,
            'week_allocation' => $weekAllocation,
            'month_weeks' => $monthWeeks,
            'week_label' => 'Week of '.$weekStart->format('M j, Y'),
            'lens_label' => (string) ($selectedChip['label'] ?? 'Agenda'),
            'assign_options' => $assignOptions,
        ];
    }

    /**
     * Projection-owned chip strip. Agenda always; others only when count > 0.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{key: string, label: string, count: int, selected: bool}>
     */
    private function buildDayLensChips(array $cards, DayLens $selected, \App\Ark\Operations\Scheduling\ServiceOperationMode $mode): array
    {
        $chips = [[
            'key' => DayLens::KIND_AGENDA,
            'label' => 'Agenda',
            'count' => count($cards),
            'selected' => $selected->isAgenda(),
        ]];

        $unassignedCount = count(DayLens::unassigned()->filterCards($cards, $mode));
        if ($unassignedCount > 0) {
            $chips[] = [
                'key' => DayLens::KIND_UNASSIGNED,
                'label' => 'Unassigned',
                'count' => $unassignedCount,
                'selected' => $selected->kind === DayLens::KIND_UNASSIGNED,
            ];
        }

        /** @var array<int, array{id: int, label: string, count: int}> $technicians */
        $technicians = [];
        /** @var array<int, array{id: int, label: string, count: int}> $workstations */
        $workstations = [];
        /** @var array<int, array{id: int, label: string, count: int}> $trucks */
        $trucks = [];

        foreach ($cards as $card) {
            $techId = (int) ($card['technician_user_id'] ?? 0);
            if ($techId > 0) {
                if (! isset($technicians[$techId])) {
                    $label = trim((string) ($card['technician_label'] ?? ''));
                    $technicians[$techId] = [
                        'id' => $techId,
                        'label' => $label !== '' ? $label : 'Technician '.$techId,
                        'count' => 0,
                    ];
                }
                $technicians[$techId]['count']++;
            }

            $wsId = (int) ($card['workstation_id'] ?? 0);
            if ($mode->usesBays() && $wsId > 0) {
                if (! isset($workstations[$wsId])) {
                    $label = trim((string) ($card['workstation_label'] ?? ''));
                    $workstations[$wsId] = [
                        'id' => $wsId,
                        'label' => $label !== '' ? $label : 'Bay '.$wsId,
                        'count' => 0,
                    ];
                }
                $workstations[$wsId]['count']++;
            }

            $truckId = (int) ($card['service_truck_id'] ?? 0);
            if ($mode->usesTrucks() && $truckId > 0) {
                if (! isset($trucks[$truckId])) {
                    $label = trim((string) ($card['service_truck_name'] ?? ''));
                    $trucks[$truckId] = [
                        'id' => $truckId,
                        'label' => $label !== '' ? $label : 'Truck '.$truckId,
                        'count' => 0,
                    ];
                }
                $trucks[$truckId]['count']++;
            }
        }

        uasort(
            $technicians,
            fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']),
        );
        uasort(
            $workstations,
            fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']),
        );
        uasort(
            $trucks,
            fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']),
        );

        foreach ($technicians as $technician) {
            if ($technician['count'] < 1) {
                continue;
            }
            $key = DayLens::technician($technician['id'])->key();
            $chips[] = [
                'key' => $key,
                'label' => $technician['label'],
                'count' => $technician['count'],
                'selected' => $selected->key() === $key,
            ];
        }

        foreach ($workstations as $workstation) {
            if ($workstation['count'] < 1) {
                continue;
            }
            $key = DayLens::workstation($workstation['id'])->key();
            $chips[] = [
                'key' => $key,
                'label' => $workstation['label'],
                'count' => $workstation['count'],
                'selected' => $selected->key() === $key,
            ];
        }

        foreach ($trucks as $truck) {
            if ($truck['count'] < 1) {
                continue;
            }
            $key = DayLens::truck($truck['id'])->key();
            $chips[] = [
                'key' => $key,
                'label' => $truck['label'],
                'count' => $truck['count'],
                'selected' => $selected->key() === $key,
            ];
        }

        $hasSelected = false;
        foreach ($chips as $chip) {
            if ($chip['selected']) {
                $hasSelected = true;
                break;
            }
        }

        if (! $hasSelected) {
            $chips[0]['selected'] = true;
        }

        return $chips;
    }

    /**
     * One column per bay or truck. Bays follow the same rule as the assign screen: a mobile shop
     * without trucks still schedules into its bays. Without any resource the day stays one column.
     *
     * @param  list<array<string, mixed>>  $cards
     * @param  list<array<string, mixed>>  $dayCards
     * @param  array<string, list<array<string, mixed>>>  $options
     * @return array{0: string, 1: array{rows: list<array<string, mixed>>, show_empty_lanes: bool, empty_lanes_hidden: int}}
     */
    private function resourceLanes(array $cards, array $dayCards, array $options, \App\Ark\Operations\Scheduling\ServiceOperationMode $mode, bool $showEmpty): array
    {
        $trucks = $options['trucks'] ?? [];
        $baysBooked = array_filter($dayCards, fn (array $card): bool => empty($card['service_truck_id']) && filled($card['workstation_id'] ?? null)) !== [];
        $bays = ($mode->usesBays() || $baysBooked || $trucks === []) ? ($options['workstations'] ?? []) : [];

        $rows = [];
        $place = function (array $option, string $prefix) use (&$rows): void {
            $rows[$prefix.$option['id']] = ['key' => $prefix.$option['id'], 'label' => (string) $option['label'], 'resource_id' => (int) $option['id'], 'cards' => []];
        };
        foreach ($bays as $bay) {
            $place($bay, 'ws-');
        }
        foreach ($trucks as $truck) {
            $place($truck, 'truck-');
        }

        $unassigned = [];
        foreach ($cards as $card) {
            $truckId = (int) ($card['service_truck_id'] ?? 0);
            $bayId = (int) ($card['workstation_id'] ?? 0);
            if ($truckId === 0 && $bayId === 0) {
                $unassigned[] = $card;

                continue;
            }
            $key = $truckId > 0 ? 'truck-'.$truckId : 'ws-'.$bayId;
            if (! isset($rows[$key])) {
                $label = $truckId > 0 ? ($card['service_truck_name'] ?? null) : ($card['workstation_label'] ?? null);
                $rows[$key] = ['key' => $key, 'label' => filled($label) ? (string) $label : 'Unavailable assignment', 'resource_id' => null, 'cards' => []];
            }
            $rows[$key]['cards'][] = $card;
        }

        if ($rows === []) {
            return ['agenda', ['rows' => [[
                'key' => 'agenda',
                'label' => 'Schedule',
                'resource_id' => null,
                'cards' => $this->packLaneCards($cards),
            ]], 'show_empty_lanes' => false, 'empty_lanes_hidden' => 0]];
        }

        $lanes = collect(array_keys($rows))->contains(fn (string $key): bool => str_starts_with($key, 'ws-')) ? 'workstation' : 'truck';
        $rows = array_values(array_map(fn (array $row): array => ['cards' => $this->packLaneCards($row['cards'])] + $row, $rows));
        if ($unassigned !== []) {
            // Work that still needs a place leads, so it is never scrolled out of view.
            array_unshift($rows, ['key' => 'ws-none', 'label' => 'Unassigned', 'resource_id' => null, 'cards' => $this->packLaneCards($unassigned)]);
        }

        return [$lanes, $this->finalizeFloorPlannerLanes($rows, $showEmpty)];
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return array{rows: list<array{key: string, label: string, resource_id: int|null, cards: list<array<string, mixed>>}>, show_empty_lanes: bool, empty_lanes_hidden: int}
     */
    private function laneRows(string $lanes, array $cards, string $view = 'day', bool $showEmptyLanes = false): array
    {
        // Agenda is one wide lane - reserve side-by-side columns even for a lone card.
        $minColumns = ($lanes === 'agenda' && $view === 'day') ? 3 : 1;

        if ($lanes === 'agenda') {
            return [
                'rows' => [[
                    'key' => 'agenda',
                    'label' => 'Schedule',
                    'resource_id' => null,
                    'cards' => $this->packLaneCards($cards, $minColumns),
                ]],
                'show_empty_lanes' => false,
                'empty_lanes_hidden' => 0,
            ];
        }

        if ($lanes === 'workstation') {
            $stations = $this->staff->schedulableWorkstations();
            $schedulableIds = $stations->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $rows = [];
            foreach ($stations as $station) {
                $laneCards = array_values(array_filter(
                    $cards,
                    fn (array $card): bool => (int) ($card['workstation_id'] ?? 0) === (int) $station->id,
                ));
                $rows[] = [
                    'key' => 'ws-'.$station->id,
                    'label' => $station->displayLocation(),
                    'resource_id' => (int) $station->id,
                    'cards' => $this->packLaneCards($laneCards, $minColumns),
                ];
            }
            $unassigned = array_values(array_filter(
                $cards,
                fn (array $card): bool => empty($card['workstation_id']),
            ));
            if ($unassigned !== [] || $rows === []) {
                $rows[] = [
                    'key' => 'ws-none',
                    'label' => 'Unassigned',
                    'resource_id' => null,
                    'cards' => $this->packLaneCards($unassigned, $minColumns),
                ];
            }

            $orphaned = array_values(array_filter(
                $cards,
                function (array $card) use ($schedulableIds): bool {
                    $workstationId = (int) ($card['workstation_id'] ?? 0);

                    return $workstationId > 0 && ! in_array($workstationId, $schedulableIds, true);
                },
            ));
            if ($orphaned !== []) {
                $rows[] = [
                    'key' => 'ws-legacy',
                    'label' => 'Unavailable assignment',
                    'resource_id' => null,
                    'cards' => $this->packLaneCards($orphaned, $minColumns),
                ];
            }

            if ($rows === []) {
                $rows = [[
                    'key' => 'ws-none',
                    'label' => 'Unassigned',
                    'resource_id' => null,
                    'cards' => $this->packLaneCards($cards, $minColumns),
                ]];
            }

            return $this->finalizeFloorPlannerLanes($rows, $showEmptyLanes);
        }

        $technicians = $this->staff->technicians();
        $techIds = $technicians->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $rows = [];
        foreach ($technicians as $technician) {
            $laneCards = array_values(array_filter(
                $cards,
                fn (array $card): bool => (int) ($card['technician_user_id'] ?? 0) === (int) $technician->id,
            ));
            $rows[] = [
                'key' => 'tech-'.$technician->id,
                'label' => $technician->name,
                'resource_id' => (int) $technician->id,
                'cards' => $this->packLaneCards($laneCards, $minColumns),
            ];
        }
        $unassigned = array_values(array_filter(
            $cards,
            fn (array $card): bool => empty($card['technician_user_id']),
        ));
        if ($unassigned !== [] || $rows === []) {
            $rows[] = [
                'key' => 'tech-none',
                'label' => 'Unassigned',
                'resource_id' => null,
                'cards' => $this->packLaneCards($unassigned, $minColumns),
            ];
        }

        $orphaned = array_values(array_filter(
            $cards,
            function (array $card) use ($techIds): bool {
                $technicianId = (int) ($card['technician_user_id'] ?? 0);

                return $technicianId > 0 && ! in_array($technicianId, $techIds, true);
            },
        ));
        if ($orphaned !== []) {
            $rows[] = [
                'key' => 'tech-legacy',
                'label' => 'Unavailable assignment',
                'resource_id' => null,
                'cards' => $this->packLaneCards($orphaned, $minColumns),
            ];
        }

        if ($rows === []) {
            $rows = [[
                'key' => 'tech-none',
                'label' => 'Unassigned',
                'resource_id' => null,
                'cards' => $this->packLaneCards($cards, $minColumns),
            ]];
        }

        // Technicians stay full lanes for now - Floor Planner honesty applies to Bays.
        return [
            'rows' => $rows,
            'show_empty_lanes' => false,
            'empty_lanes_hidden' => 0,
        ];
    }

    /**
     * Floor Planner: empty bay columns are absence, not information.
     *
     * @param  list<array{key: string, label: string, resource_id: int|null, cards: list<array<string, mixed>>}>  $rows
     * @return array{rows: list<array{key: string, label: string, resource_id: int|null, cards: list<array<string, mixed>>}>, show_empty_lanes: bool, empty_lanes_hidden: int}
     */
    private function finalizeFloorPlannerLanes(array $rows, bool $showEmptyLanes): array
    {
        $emptyCount = count(array_filter(
            $rows,
            fn (array $row): bool => $row['cards'] === [],
        ));

        if ($showEmptyLanes || $emptyCount === 0) {
            return [
                'rows' => $rows,
                'show_empty_lanes' => $showEmptyLanes,
                'empty_lanes_hidden' => 0,
            ];
        }

        $active = array_values(array_filter(
            $rows,
            fn (array $row): bool => $row['cards'] !== [],
        ));

        if ($active === []) {
            $active = [[
                'key' => 'ws-none',
                'label' => 'Unassigned',
                'resource_id' => null,
                'cards' => [],
            ]];
        }

        return [
            'rows' => $active,
            'show_empty_lanes' => false,
            'empty_lanes_hidden' => $emptyCount,
        ];
    }

    /**
     * Pack overlapping cards into side-by-side columns (calendar overlap layout).
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    private function packLaneCards(array $cards, int $minColumns = 1): array
    {
        if ($cards === []) {
            return [];
        }

        $indexed = array_values($cards);
        usort($indexed, function (array $a, array $b): int {
            $startCmp = ((int) ($a['minutes_from_open'] ?? 0)) <=> ((int) ($b['minutes_from_open'] ?? 0));
            if ($startCmp !== 0) {
                return $startCmp;
            }

            return ((int) ($b['duration_minutes'] ?? 0)) <=> ((int) ($a['duration_minutes'] ?? 0));
        });

        /** @var list<int> $columnEnds end minute of the last card placed in each column */
        $columnEnds = [];

        foreach ($indexed as $i => $card) {
            $start = (int) ($card['minutes_from_open'] ?? 0);
            $end = $start + max(1, (int) ($card['duration_minutes'] ?? 30));
            $column = null;

            foreach ($columnEnds as $c => $lastEnd) {
                if ($lastEnd <= $start) {
                    $column = $c;
                    break;
                }
            }

            if ($column === null) {
                $column = count($columnEnds);
                $columnEnds[] = $end;
            } else {
                $columnEnds[$column] = $end;
            }

            $indexed[$i]['column_index'] = $column;
            $indexed[$i]['_pack_start'] = $start;
            $indexed[$i]['_pack_end'] = $end;
        }

        $n = count($indexed);
        $parent = range(0, $n - 1);
        $find = function (int $i) use (&$parent, &$find): int {
            if ($parent[$i] === $i) {
                return $i;
            }

            return $parent[$i] = $find($parent[$i]);
        };
        $union = function (int $a, int $b) use (&$parent, $find): void {
            $rootA = $find($a);
            $rootB = $find($b);
            if ($rootA !== $rootB) {
                $parent[$rootA] = $rootB;
            }
        };

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if (
                    $indexed[$i]['_pack_start'] < $indexed[$j]['_pack_end']
                    && $indexed[$j]['_pack_start'] < $indexed[$i]['_pack_end']
                ) {
                    $union($i, $j);
                }
            }
        }

        /** @var array<int, int> $clusterMax */
        $clusterMax = [];
        for ($i = 0; $i < $n; $i++) {
            $root = $find($i);
            $clusterMax[$root] = max(
                $clusterMax[$root] ?? 0,
                ((int) $indexed[$i]['column_index']) + 1,
            );
        }

        $minColumns = max(1, $minColumns);
        for ($i = 0; $i < $n; $i++) {
            $indexed[$i]['column_count'] = max($minColumns, $clusterMax[$find($i)] ?? 1);
            unset($indexed[$i]['_pack_start'], $indexed[$i]['_pack_end']);
        }

        return $indexed;
    }

    /**
     * @return array{technicians: list<array{id: int, name: string}>, workstations: list<array{id: int, label: string}>}
     */
    private function assignOptions(): array
    {
        return [
            'technicians' => $this->staff->technicians()
                ->map(fn (User $technician): array => [
                    'id' => (int) $technician->id,
                    'name' => (string) $technician->name,
                ])
                ->values()
                ->all(),
            'workstations' => $this->staff->schedulableWorkstations()
                ->map(fn ($bay): array => [
                    'id' => (int) $bay->id,
                    'label' => $bay->displayLocation(),
                ])
                ->values()
                ->all(),
            'trucks' => \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode()->usesTrucks()
                && \App\Ark\Runtime\Database\SchemaPresence::hasTable('service_trucks')
                ? \App\Ark\Operations\Scheduling\ServiceTruck::query()
                    ->where('is_active', true)
                    ->where('accepts_scheduled_work', true)
                    ->orderBy('name')
                    ->get()
                    ->map(fn ($truck): array => [
                        'id' => (int) $truck->id,
                        'label' => (string) $truck->name,
                    ])
                    ->values()
                    ->all()
                : [],
        ];
    }

    /**
     * Resource rows × day columns for week allocation. Unassigned is always a visible lane.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return array{
     *     mode: string,
     *     day_headers: list<array{date: string, day_label: string, capacity_status: string|null}>,
     *     rows: list<array{
     *         key: string,
     *         label: string,
     *         resource_id: int|null,
     *         week_count: int,
     *         labor_hours: float,
     *         labor_label: string,
     *         days: list<array{date: string, count: int, cards: list<array<string, mixed>>}>
     *     }>
     * }
     */
    private function weekAllocationBoard(WeekAllocate $mode, Carbon $weekStart, array $cards): array
    {
        $dayHeaders = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $snapshot = $this->capacity->daySnapshot($day);
            $dayHeaders[] = [
                'date' => $day->toDateString(),
                'day_label' => $day->format('D j'),
                'capacity_status' => $snapshot['status'],
            ];
        }

        $resources = $this->allocationResources($mode);
        $rows = [];

        foreach ($resources as $resource) {
            $laneCards = array_values(array_filter(
                $cards,
                function (array $card) use ($mode, $resource): bool {
                    if ($resource['resource_id'] === null) {
                        return match ($mode) {
                            WeekAllocate::Technician => empty($card['technician_user_id']),
                            WeekAllocate::Truck => empty($card['service_truck_id']),
                            default => empty($card['workstation_id']),
                        };
                    }

                    return match ($mode) {
                        WeekAllocate::Technician => (int) ($card['technician_user_id'] ?? 0) === $resource['resource_id'],
                        WeekAllocate::Truck => (int) ($card['service_truck_id'] ?? 0) === $resource['resource_id'],
                        default => (int) ($card['workstation_id'] ?? 0) === $resource['resource_id'],
                    };
                },
            ));

            $days = [];
            $laborHours = 0.0;
            foreach ($dayHeaders as $header) {
                $dayCards = array_values(array_filter(
                    $laneCards,
                    fn (array $card): bool => str_starts_with((string) $card['starts_at'], $header['date']),
                ));
                foreach ($dayCards as $card) {
                    $laborHours += $this->cardLaborHours($card);
                }
                $days[] = [
                    'date' => $header['date'],
                    'count' => count($dayCards),
                    'cards' => $dayCards,
                ];
            }

            $laborHours = round($laborHours, 2);
            $rows[] = [
                'key' => $resource['key'],
                'label' => $resource['label'],
                'resource_id' => $resource['resource_id'],
                'week_count' => count($laneCards),
                'labor_hours' => $laborHours,
                'labor_label' => $this->hoursLabel($laborHours),
                'days' => $days,
            ];
        }

        return [
            'mode' => $mode->value,
            'day_headers' => $dayHeaders,
            'rows' => $rows,
        ];
    }

    /**
     * @return list<array{key: string, label: string, resource_id: int|null}>
     */
    private function allocationResources(WeekAllocate $mode): array
    {
        $resources = [[
            'key' => match ($mode) {
                WeekAllocate::Technician => 'tech-none',
                WeekAllocate::Truck => 'truck-none',
                default => 'ws-none',
            },
            'label' => 'Unassigned',
            'resource_id' => null,
        ]];

        if ($mode === WeekAllocate::Technician) {
            foreach ($this->staff->technicians() as $technician) {
                $resources[] = [
                    'key' => 'tech-'.$technician->id,
                    'label' => (string) $technician->name,
                    'resource_id' => (int) $technician->id,
                ];
            }

            return $resources;
        }

        if ($mode === WeekAllocate::Truck) {
            if (\App\Ark\Runtime\Database\SchemaPresence::hasTable('service_trucks')) {
                foreach (\App\Ark\Operations\Scheduling\ServiceTruck::query()
                    ->where('is_active', true)
                    ->where('accepts_scheduled_work', true)
                    ->orderBy('name')
                    ->get() as $truck) {
                    $resources[] = [
                        'key' => 'truck-'.$truck->id,
                        'label' => (string) $truck->name,
                        'resource_id' => (int) $truck->id,
                    ];
                }
            }

            return $resources;
        }

        foreach ($this->staff->schedulableWorkstations() as $bay) {
            $resources[] = [
                'key' => 'ws-'.$bay->id,
                'label' => $bay->displayLocation(),
                'resource_id' => (int) $bay->id,
            ];
        }

        return $resources;
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function cardLaborHours(array $card): float
    {
        if (filled($card['estimated_labor_hours'] ?? null)) {
            return round((float) $card['estimated_labor_hours'], 2);
        }

        return max(0.25, round(((int) ($card['duration_minutes'] ?? 0)) / 60, 2));
    }

    private function hoursLabel(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.').'h';
    }

    /**
     * Soft-capacity cue for month cells - does not change the 3-card summary cap.
     *
     * @param  list<array{days: list<array<string, mixed>>}>  $weeks
     * @return list<array{days: list<array<string, mixed>>}>
     */
    private function attachMonthDayLoad(array $weeks): array
    {
        foreach ($weeks as $wi => $week) {
            foreach ($week['days'] as $di => $day) {
                $snapshot = $this->capacity->daySnapshot(Carbon::parse($day['date']));
                $count = (int) ($day['count'] ?? 0);
                $weeks[$wi]['days'][$di]['load_status'] = $snapshot['status'];
                $weeks[$wi]['days'][$di]['load_label'] = $this->monthLoadLabel($count, $snapshot['status']);
                $weeks[$wi]['days'][$di]['load_pressure'] = in_array($snapshot['status'], ['overpacked', 'beyond_target'], true);
            }
        }

        return $weeks;
    }

    private function monthLoadLabel(int $count, string $status): ?string
    {
        if ($count <= 0) {
            return null;
        }

        return match ($status) {
            'beyond_target' => $count.' · over target',
            'overpacked' => $count.' · over base',
            'unavailable' => (string) $count,
            default => $count === 1 ? '1 appt' : $count.' appts',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{date: string, day_label: string, count: int, cards: list<array<string, mixed>>}>
     */
    private function weekDays(Carbon $weekStart, array $cards, int $days = 7): array
    {
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $date = $day->toDateString();
            $dayCards = array_values(array_filter(
                $cards,
                fn (array $card): bool => str_starts_with((string) $card['starts_at'], $date),
            ));
            $out[] = [
                'date' => $date,
                'day_label' => $day->format('D j'),
                'count' => count($dayCards),
                'cards' => $dayCards,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{days: list<array{date: string, day_label: string, in_month: bool, count: int, cards: list<array<string, mixed>>}>}>
     */
    private function monthWeeks(Carbon $monthStart, array $cards): array
    {
        $inMonth = $monthStart->format('Y-m');
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $gridEnd = $monthStart->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)->startOfDay();
        $weeks = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $days = $this->weekDays($cursor, $cards, 7);
            foreach ($days as $i => $day) {
                $days[$i]['in_month'] = str_starts_with($day['date'], $inMonth);
                $days[$i]['day_label'] = Carbon::parse($day['date'])->format('j');
            }
            $weeks[] = ['days' => $days];
            $cursor->addWeek();
        }

        return $weeks;
    }
}
