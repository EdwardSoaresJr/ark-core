<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** POST /app/repair-orders/{repairOrder}/warranty - action = assign | update | clear. */
final class RepairOrderWarrantyController
{
    public function __invoke(Request $request, RepairOrder $repairOrder, SyncRepairOrderWarranty $warranty): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'update', 'clear'])],
            'organization_id' => ['nullable', 'integer'],
            'claim_reference' => ['nullable', 'string', 'max:120'],
            'adjuster_person_id' => ['nullable', 'integer'],
        ]);

        $adjusterId = filled($data['adjuster_person_id'] ?? null) ? (int) $data['adjuster_person_id'] : null;

        match ($data['action']) {
            'assign' => $warranty->assign(
                $repairOrder,
                (int) ($data['organization_id'] ?? 0),
                $data['claim_reference'] ?? null,
                $adjusterId,
            ),
            'update' => $warranty->update($repairOrder, $data['claim_reference'] ?? null, $adjusterId),
            'clear' => $warranty->clear($repairOrder),
        };

        return back()->with('status', match ($data['action']) {
            'assign' => 'Warranty company assigned.',
            'update' => 'Warranty claim updated.',
            'clear' => 'Warranty company cleared.',
        });
    }
}
