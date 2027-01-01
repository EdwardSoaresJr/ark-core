<?php

namespace App\Ark\Operations\Recommendations;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PresentRecommendationController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        Recommendation $recommendation,
        RecordRecommendationPresentationAction $action,
    ): RedirectResponse {
        abort_unless(
            (int) $recommendation->vehicle_id === (int) $repairOrder->vehicle_id
            && (int) $recommendation->customer_id === (int) $repairOrder->customer_id,
            404,
        );

        $action->handle($recommendation, $repairOrder, $request->user());

        $validated = $request->validate([
            'return_to' => ['nullable', 'in:job,flow'],
            'concern_id' => ['nullable', 'integer'],
        ]);
        if (($validated['return_to'] ?? null) === 'flow') {
            return RepairOrderRecommendationReturn::afterPresent(
                $repairOrder,
                RepairOrderRecommendationReturn::concern($request, $repairOrder),
                'Presentation recorded.',
            );
        }
        if (($validated['return_to'] ?? null) === 'job' && filled($validated['concern_id'] ?? null)) {
            $concern = $repairOrder->concerns()->whereKey((int) $validated['concern_id'])->first();
            if ($concern !== null) {
                return redirect()
                    ->route('operations.repair-orders.jobs.show', [$repairOrder, $concern])
                    ->with('status', 'Presentation recorded.');
            }
        }

        return back()->with('status', 'Presentation recorded.');
    }
}
