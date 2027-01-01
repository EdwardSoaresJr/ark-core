<?php

namespace App\Ark\Operations\Recommendations;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RepairOrderRecommendationReturn
{
    public static function wants(Request $request): bool
    {
        return $request->input('return_to') === 'flow';
    }

    public static function concern(Request $request, RepairOrder $repairOrder): ?RepairOrderConcern
    {
        if (! $request->filled('concern_id')) {
            return null;
        }

        $concern = $repairOrder->concerns()->whereKey((int) $request->input('concern_id'))->first();

        return $concern instanceof RepairOrderConcern ? $concern : null;
    }

    public static function afterRecord(RepairOrder $repairOrder, Recommendation $recommendation, ?RepairOrderConcern $concern, string $status): RedirectResponse
    {
        return redirect()
            ->route('operations.repair-orders.recommendations.review', array_filter([
                $repairOrder,
                $recommendation,
                'concern_id' => $concern?->id,
            ]))
            ->with('status', $status);
    }

    public static function afterPresent(RepairOrder $repairOrder, ?RepairOrderConcern $concern, string $status): RedirectResponse
    {
        if ($concern instanceof RepairOrderConcern) {
            return redirect()
                ->route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'complete' => 1])
                ->with('status', $status);
        }

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->with('status', $status);
    }

    public static function afterEstimate(RepairOrder $repairOrder, Recommendation $recommendation, ?RepairOrderConcern $concern, string $status): RedirectResponse
    {
        return redirect()
            ->route('operations.repair-orders.recommendations.addon', array_filter([
                $repairOrder,
                $recommendation,
                'concern_id' => $concern?->id,
            ]))
            ->with('status', $status);
    }
}
