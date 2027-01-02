<?php

namespace App\Ark\Operations\Inspections;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Support\Collection;

/** Result counts and the most pressing findings of a repair order's inspection. */
final class InspectionSummaryProjection
{
    /**
     * @return array{passed: int, monitor: int, attention: int, recorded: int, findings: Collection<int, array<string, mixed>>}
     */
    public static function for(RepairOrder $repairOrder): array
    {
        $items = InspectionItem::query()
            ->active()
            ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
            ->with(['measurements', 'photos', 'concern'])
            ->orderBy('id')
            ->get()
            ->filter(fn (InspectionItem $item): bool => InspectionFindingCardProjection::isRecorded($item));

        $count = fn (InspectionObservedState ...$states): int => $items
            ->filter(fn (InspectionItem $item): bool => in_array($item->observed_state, $states, true))
            ->count();

        $findings = $items
            ->reject(fn (InspectionItem $item): bool => in_array($item->observed_state, [InspectionObservedState::Pass, InspectionObservedState::Na], true))
            ->sortBy(fn (InspectionItem $item): array => [self::rank($item), $item->photos->isEmpty() ? 1 : 0, $item->id])
            ->map(fn (InspectionItem $item): array => self::finding($item, $repairOrder))
            ->values();

        return [
            'passed' => $count(InspectionObservedState::Pass),
            'monitor' => $count(InspectionObservedState::Monitor),
            'attention' => $count(InspectionObservedState::NeedsAttention, InspectionObservedState::Fail),
            'recorded' => $items->count(),
            'findings' => $findings,
        ];
    }

    /** @return array<string, mixed> */
    private static function finding(InspectionItem $item, RepairOrder $repairOrder): array
    {
        $photos = $item->photos->filter(fn (InspectionItemPhoto $photo): bool => $photo->isImage())->count();
        $videos = $item->photos->filter(fn (InspectionItemPhoto $photo): bool => $photo->isVideo())->count();

        return InspectionFindingCardProjection::forItem($item, $repairOrder) + [
            'tone' => match ($item->observed_state) {
                InspectionObservedState::Fail => 'danger',
                InspectionObservedState::NeedsAttention => 'attention',
                InspectionObservedState::Monitor => 'warning',
                default => 'neutral',
            },
            'state' => $item->observed_state === InspectionObservedState::NotChecked ? null : $item->observed_state?->label(),
            'concern_id' => $item->concern?->id,
            'concern' => $item->concern?->summary,
            'media' => collect([
                $photos > 0 ? $photos.' '.($photos === 1 ? 'photo' : 'photos') : null,
                $videos > 0 ? $videos.' '.($videos === 1 ? 'video' : 'videos') : null,
            ])->filter()->implode(' · '),
        ];
    }

    private static function rank(InspectionItem $item): int
    {
        return match ($item->observed_state) {
            InspectionObservedState::Fail => 0,
            InspectionObservedState::NeedsAttention => 1,
            InspectionObservedState::Monitor => 2,
            default => 3,
        };
    }
}
