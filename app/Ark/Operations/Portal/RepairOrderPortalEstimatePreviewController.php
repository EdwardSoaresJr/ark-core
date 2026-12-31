<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class RepairOrderPortalEstimatePreviewController
{
    public function __invoke(Request $request, RepairOrder $repairOrder, PortalEstimatePage $page): View
    {
        abort_unless($repairOrder->lines()->exists(), 404);

        $jobReturnUrl = null;
        if ($request->query('return_to') === 'job') {
            $concern = RepairOrderConcern::query()
                ->whereKey((int) $request->query('concern_id'))
                ->where('repair_order_id', $repairOrder->id)
                ->first();
            if ($concern instanceof RepairOrderConcern) {
                $jobReturnUrl = route('operations.repair-orders.jobs.show', [$repairOrder, $concern]);
            }
        }

        // No access token: a preview must not open a customer link, even briefly, or allow approving.
        return $page->render(
            accessToken: null,
            plainToken: null,
            recordCustomerView: false,
            staffPreview: true,
            previewRepairOrder: $repairOrder,
            jobReturnUrl: $jobReturnUrl,
        );
    }
}
