<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Runtime\Authorization\PricingAuthority;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RepairOrderConcernFinancialTreatmentController
{
    use RecordsRepairOrderEstimateMutation;

    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        EstimateDocumentService $documents,
        EstimateTotalsCalculator $calculator,
        RepairOrderConcurrency $concurrency,
    ): RedirectResponse {
        abort_unless($concern->repair_order_id === $repairOrder->id, 404);
        $repairOrder->ensureOpenForEditing();
        $concurrency->guard($request, $repairOrder);

        $request->validate(FinancialTreatment::validationRules($request));
        $settings = \App\Ark\Operations\Settings\ShopSettings::current();
        $existing = FinancialTreatment::fromStored($concern->financial_treatment);
        $treatment = FinancialTreatment::fromRequest($request)->forPersist($settings, $existing);
        $mayCustom = PricingAuthority::allows($request->user()) || $request->user()?->can('settings.manage') === true;
        $treatment->assertAuthorizedCustom($mayCustom);
        $treatment->assertValidForPersist($settings);

        $reservation = app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class);
        try {
            $reservation->transaction(function () use ($reservation, $repairOrder, $concern, $treatment, $calculator): void {
                $reservation->lock($repairOrder);
                $concern->update([
                    'financial_treatment' => $treatment->toStoredOverrides(),
                ]);
                $calculator->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
                $reservation->assertReservedCapacityStillCollectible($repairOrder->fresh());
            });
        } catch (RuntimeException $exception) {
            return redirect()
                ->back()
                ->withErrors(['financial_treatment' => $exception->getMessage()]);
        }

        $documents->markDirtyForRepairOrder($repairOrder);
        $this->recordRepairOrderEstimateMutation($repairOrder, $request->user());

        if ($request->input('return_to') === 'job') {
            return redirect()
                ->route('operations.repair-orders.jobs.show', [$repairOrder, $concern])
                ->with('status', 'Concern financial treatment updated.');
        }

        if (RepairOrderBuilderReturn::wants($request)) {
            return RepairOrderBuilderReturn::redirect($repairOrder, 'Concern financial treatment updated.');
        }

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('concern-'.$concern->id)
            ->with('status', 'Concern financial treatment updated.');
    }
}
