<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RepairOrder;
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
