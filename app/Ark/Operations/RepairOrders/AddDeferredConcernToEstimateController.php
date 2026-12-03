<?php

namespace App\Ark\Operations\RepairOrders;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AddDeferredConcernToEstimateController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        AddDeferredConcernToEstimateAction $action,
    ): RedirectResponse {
        $historicalCents = HistoricalPriceNotice::totalCents($concern->lines()->get());

        $result = $action->handle($concern, $repairOrder, $request->user());

        $message = $result['created']
            ? 'Added to this estimate: '.$result['concern']->summary.'.'.HistoricalPriceNotice::message(
                $historicalCents,
                HistoricalPriceNotice::totalCents($result['concern']->lines()->get()),
                $result['price_review'],
            )
            : 'Already on this estimate.';

        return back()->with('status', $message);
    }
}
