<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\InspectionAccessToken;
use App\Ark\Operations\Portal\RepairOrderPortalAccess;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RevokeCustomerEstimateAccessAction
{
    public function execute(RepairOrder $repairOrder, ?User $actor = null): void
    {
        if ($actor === null) {
            throw new \RuntimeException('Staff revocation requires an authenticated actor.');
        }

        DB::transaction(function () use ($repairOrder): void {
            RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();

            EstimateAccessToken::query()
                ->where('repair_order_id', $repairOrder->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            InspectionAccessToken::query()
                ->where('repair_order_id', $repairOrder->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            RepairOrderPortalAccess::query()
                ->where('repair_order_id', $repairOrder->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });
    }
}
