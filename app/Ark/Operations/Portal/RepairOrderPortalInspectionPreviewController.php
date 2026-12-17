<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Inspections\InspectionFindingCardProjection;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Contracts\View\View;

class RepairOrderPortalInspectionPreviewController
{
    public function __invoke(
        RepairOrder $repairOrder,
        PortalInspectionPage $page,
    ): View {
        abort_unless(
            InspectionFindingCardProjection::recordedCountForRepairOrder($repairOrder) > 0,
            404,
        );

        return $page->renderStaffPreview(
            $repairOrder,
            $page->normalizeMode(request()->query('view')),
        );
    }
}
