<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RevokeRepairOrderCustomerAccessController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RevokeCustomerEstimateAccessAction $revoke,
    ): JsonResponse|RedirectResponse {
        abort_unless($request->user() !== null, 403);

        $revoke->execute($repairOrder, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['revoked' => true]);
        }

        return back()->with('status', 'Customer estimate, inspection, and hub access revoked.');
    }
}
