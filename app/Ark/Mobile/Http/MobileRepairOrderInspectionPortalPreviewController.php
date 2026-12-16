<?php

namespace App\Ark\Mobile\Http;

use App\Ark\Operations\Inspections\InspectionFindingCardProjection;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileRepairOrderInspectionPortalPreviewController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
    ): JsonResponse {
        abort_unless($request->user()?->can(ArkCapability::RepairOrdersManage->value), 403);
        abort_unless(
            InspectionFindingCardProjection::recordedCountForRepairOrder($repairOrder) > 0,
            422,
            'Record at least one inspection finding before previewing.',
        );

        return response()->json([
            'url' => route('operations.repair-orders.inspection-portal-preview', $repairOrder),
        ]);
    }
}
