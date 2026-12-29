<?php

namespace App\Ark\Operations\Today\Surface;

use App\Ark\Operations\Appointments\AppointmentStaffOptions;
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
    private const ATTENTION_LIMIT = 5;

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
                RepairOrderStatus::ReadyPickup->value => 'Ready for pickup',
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

        $groups = [];
        foreach ($ranked as $row) {
            $groups[$row['rank']][] = $row;
        }
        $selected = [];
        while (count($selected) < self::ATTENTION_LIMIT && $groups !== []) {
            foreach (array_keys($groups) as $rank) {
                if ($groups[$rank] === []) {
                    unset($groups[$rank]);
                    continue;
                }
                $selected[] = array_shift($groups[$rank]);
                if (count($selected) === self::ATTENTION_LIMIT) {
                    break;
                }
            }
        }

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
        $cursor = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $end = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        while ($cursor->lt($end)) {
            $hours[] = $cursor->format('g A');
            $cursor->addHour();
        }

        $rows = [];
        foreach ($physical as $station) {
            $rows[] = $this->bayRow((int) $station->id, $station->displayLocation(), $cards, $grid, false, count($rows));
        }

        $unassigned = [];
        foreach ($cards as $card) {
            $workstationId = (int) ($card['workstation_id'] ?? 0);
            if ($workstationId === 0 || in_array($workstationId, $groupingIds, true)) {
                $unassigned[] = $card;
            }
        }
        if ($unassigned !== []) {
            $rows[] = $this->bayRow(0, 'Unassigned', $unassigned, $grid, true, count($rows));
        }

        $visible = array_slice($rows, 0, self::BAY_LIMIT);

        return [
            'configured' => count($physical),
            'hidden' => max(0, count($rows) - count($visible)),
            'hours' => $hours,
            'hour_count' => max(1, count($hours)),
            'rows' => $visible,
            'next_opening' => $this->nextOpening($visible, $cards, $now, $open, $close, is_array($day['slots'] ?? null) ? $day['slots'] : []),
            'closed' => $now->lt(Carbon::parse($now->toDateString().' '.$open, $now->timezone))
                || $now->gte(Carbon::parse($now->toDateString().' '.$close, $now->timezone)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $cards
     */
    private function nextOpening(array $rows, array $cards, Carbon $now, string $open, string $close, array $slots): string
    {
        if ($rows === []) {
            return 'No bays are configured for scheduled work.';
        }

        $openAt = Carbon::parse($now->toDateString().' '.$open, $now->timezone);
        $closeAt = Carbon::parse($now->toDateString().' '.$close, $now->timezone);
        if ($now->gte($closeAt)) {
            return 'The shop is closed for today.';
        }

        $probe = $now->lt($openAt) ? $openAt->copy() : $now->copy();
        foreach ($rows as $row) {
            if (! empty($row['unassigned'])) {
                continue;
            }
            if ($this->bayFreeAt((int) $row['id'], $cards, $probe)) {
                return 'Next opening: '.$row['name'].' at '.$probe->format('g:i A');
            }
        }

        $moments = [];
        foreach ($slots as $slot) {
            if (empty($slot['starts_at'])) {
                continue;
            }
            $start = Carbon::parse((string) $slot['starts_at'], $now->timezone);
            if ($start->gt($probe) && $start->lt($closeAt)) {
                $moments[$start->format('Y-m-d H:i:s')] = $start;
            }
        }
        foreach ($cards as $card) {
            if (empty($card['ends_at'])) {
                continue;
            }
            $end = Carbon::parse((string) $card['ends_at'], $now->timezone);
            if ($end->gt($probe) && $end->lt($closeAt)) {
                $moments[$end->format('Y-m-d H:i:s')] = $end;
            }
        }
        ksort($moments);

        foreach ($moments as $moment) {
            foreach ($rows as $row) {
                if (! empty($row['unassigned'])) {
                    continue;
                }
                if ($this->bayFreeAt((int) $row['id'], $cards, $moment)) {
                    return 'Next opening: '.$row['name'].' at '.$moment->format('g:i A');
                }
            }
        }

        return 'No remaining opening is on the schedule today.';
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     */
    private function bayFreeAt(int $bayId, array $cards, Carbon $moment): bool
    {
        foreach ($cards as $card) {
            if ((int) ($card['workstation_id'] ?? 0) !== $bayId) {
                continue;
            }
            $start = Carbon::parse((string) $card['starts_at'], $moment->timezone);
            $end = Carbon::parse((string) $card['ends_at'], $moment->timezone);
            if ($moment->gte($start) && $moment->lt($end)) {
                return false;
            }
        }

        return true;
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
    private function bayRow(int $id, string $name, array $cards, int $grid, bool $unassigned, int $tone): array
    {
        $blocks = [];
        $index = 0;
        foreach ($cards as $card) {
            if (! $unassigned && (int) ($card['workstation_id'] ?? 0) !== $id) {
                continue;
            }
            $startMinutes = max(0, (int) ($card['minutes_from_open'] ?? 0));
            $duration = max(15, (int) ($card['duration_minutes'] ?? 30));
            $service = trim((string) ($card['concern'] ?? ''));
            $time = trim((string) ($card['time_label'] ?? ''));
            $ends = trim((string) ($card['ends_label'] ?? ''));
            $vehicle = trim((string) ($card['vehicle_label'] ?? ''));
            $range = $time !== '' && $ends !== '' ? $time.'–'.$ends : $time;
            $left = min(100, round($startMinutes / $grid * 100, 2));
            $width = min(100 - $left, round($duration / $grid * 100, 2));
            $job = $service !== '' ? $service : ($vehicle !== '' ? $vehicle : 'Appointment');
            $bar = trim($job.($range !== '' ? ' · '.$range : ''));
            $detail = trim(implode(' · ', array_filter([$vehicle, $service, $range])));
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
            'vehicle' => $first['vehicle'] ?? 'Available',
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
                'status' => (string) ($card['status_label'] ?? ''),
                'repair_order' => (string) ($card['repair_order_number'] ?? ''),
                'repair_order_url' => (string) ($card['repair_order_url'] ?? ''),
                'url' => (string) ($card['show_url'] ?? ''),
            ];
        }

        return $rows;
    }
}
