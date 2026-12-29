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
        $repairOrders = RepairOrder::query()
            ->with(['customer', 'vehicle'])
            ->whereIn('status', RepairOrderStatus::operationalQueueValues())
            ->orderBy('id')
            ->get();

        $ranked = [];
        foreach ($repairOrders as $repairOrder) {
            $status = $repairOrder->workboardLaneStatus();
            $rank = match ($status->value) {
                RepairOrderStatus::Estimate->value, RepairOrderStatus::Draft->value => 1,
                RepairOrderStatus::WaitingApproval->value => 2,
                RepairOrderStatus::WaitingParts->value => 3,
                RepairOrderStatus::ReadyPickup->value => 4,
                RepairOrderStatus::InProgress->value, RepairOrderStatus::QualityCheck->value => 5,
                default => 6,
            };
            $action = match ($status->value) {
                RepairOrderStatus::Estimate->value, RepairOrderStatus::Draft->value => 'Finish estimate',
                RepairOrderStatus::WaitingApproval->value => 'Follow up',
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
                    1 => 'estimate',
                    2 => 'decision',
                    3 => 'approved',
                    4 => 'pickup',
                    default => 'neutral',
                },
            ];
        }

        usort($ranked, static fn (array $left, array $right): int => $left['rank'] <=> $right['rank']);

        return array_map(static function (array $row): array {
            unset($row['rank']);

            return $row;
        }, array_slice($ranked, 0, self::ATTENTION_LIMIT));
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @param  array<string, mixed>  $day
     * @return array<string, mixed>
     */
    private function bays(array $cards, array $day, Carbon $now): array
    {
        $stations = $this->staff->schedulableWorkstations();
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
        foreach ($stations as $station) {
            $blocks = [];
            foreach ($cards as $card) {
                if ((int) ($card['workstation_id'] ?? 0) !== (int) $station->id) {
                    continue;
                }
                $startMinutes = max(0, (int) ($card['minutes_from_open'] ?? 0));
                $duration = max(15, (int) ($card['duration_minutes'] ?? 30));
                $blocks[] = [
                    'label' => (string) ($card['vehicle_label'] ?: $card['customer_name'] ?: 'Appointment'),
                    'left' => min(100, round($startMinutes / $grid * 100, 2)),
                    'width' => min(100, max(4, round($duration / $grid * 100, 2))),
                    'url' => (string) ($card['show_url'] ?? route('operations.schedule')),
                ];
            }
            $rows[] = [
                'id' => (int) $station->id,
                'name' => $station->displayLocation(),
                'vehicle' => $blocks[0]['label'] ?? 'Available',
                'blocks' => $blocks,
            ];
        }

        $visible = array_slice($rows, 0, self::BAY_LIMIT);

        return [
            'configured' => $stations->count(),
            'hidden' => max(0, count($rows) - count($visible)),
            'hours' => $hours,
            'rows' => $visible,
            'next_opening' => $this->nextOpening($rows, $cards, $now, $open, $close),
            'closed' => $now->lt(Carbon::parse($now->toDateString().' '.$open, $now->timezone))
                || $now->gte(Carbon::parse($now->toDateString().' '.$close, $now->timezone)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $cards
     */
    private function nextOpening(array $rows, array $cards, Carbon $now, string $open, string $close): string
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
            if ($this->bayFreeAt((int) $row['id'], $cards, $probe)) {
                return $now->lt($openAt)
                    ? 'Next opening at '.$openAt->format('g:i A')
                    : 'A bay is open now';
            }
        }

        $candidates = [];
        foreach ($cards as $card) {
            if (empty($card['workstation_id']) || empty($card['ends_at'])) {
                continue;
            }
            $ends = Carbon::parse((string) $card['ends_at'], $now->timezone);
            if ($ends->gt($probe) && $ends->lt($closeAt)) {
                $candidates[] = $ends;
            }
        }
        usort($candidates, static fn (Carbon $left, Carbon $right): int => $left <=> $right);
        foreach ($candidates as $candidate) {
            foreach ($rows as $row) {
                if ($this->bayFreeAt((int) $row['id'], $cards, $candidate)) {
                    return 'Next opening at '.$candidate->format('g:i A');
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
