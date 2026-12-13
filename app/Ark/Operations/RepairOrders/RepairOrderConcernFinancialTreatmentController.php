<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Runtime\Authorization\PricingAuthority;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        $concern->update([
            'financial_treatment' => $treatment->toStoredOverrides(),
        ]);

        $calculator->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
        $documents->markDirtyForRepairOrder($repairOrder);
        $this->recordRepairOrderEstimateMutation($repairOrder, $request->user());

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('concern-'.$concern->id)
            ->with('status', 'Concern financial treatment updated.');
    }
}
