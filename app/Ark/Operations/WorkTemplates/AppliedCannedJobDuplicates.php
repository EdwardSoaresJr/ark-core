<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderWorkGroup;
use Illuminate\Support\Collection;

final class AppliedCannedJobDuplicates
{
    /**
     * @return Collection<int, RepairOrderWorkGroup>
     */
    public function for(RepairOrder $repairOrder, WorkTemplate $template): Collection
    {
        return RepairOrderWorkGroup::query()
            ->where('created_from_template_id', $template->id)
            ->whereHas('concern', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
            ->with('concern')
            ->orderBy('id')
            ->get();
    }

    /**
     * Current work groups on this repair order, read with row locks.
     * Ordinary queries can miss a competing application that committed after
     * this transaction's snapshot was established.
     *
     * @return Collection<int, RepairOrderWorkGroup>
     */
    public function current(RepairOrder $repairOrder, WorkTemplate $template): Collection
    {
        $concernIds = RepairOrderConcern::query()
            ->where('repair_order_id', $repairOrder->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($concernIds->isEmpty()) {
            return collect();
        }

        return RepairOrderWorkGroup::query()
            ->whereIn('repair_order_concern_id', $concernIds)
            ->where('created_from_template_id', $template->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @return list<array{work_group_id: int, repair_action: string, concern: string}>
     */
    public function preview(RepairOrder $repairOrder, WorkTemplate $template): array
    {
        return $this->for($repairOrder, $template)
            ->map(fn (RepairOrderWorkGroup $group): array => [
                'work_group_id' => (int) $group->id,
                'repair_action' => (string) $group->title,
                'concern' => (string) ($group->concern?->summary ?? ''),
            ])
            ->values()
            ->all();
    }
}
