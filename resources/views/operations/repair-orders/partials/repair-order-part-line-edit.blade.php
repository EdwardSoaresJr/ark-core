@php
    $cancelUrl = $cancelUrl ?? route('operations.repair-orders.show', $repairOrder);
    $concernDefaultPartPricingMode = $concern->billing_posture->prefersManualPartPricing() ? 'manual' : 'matrix';
    $concernPartsMatrixKey = $concern->defaultPartsMatrix($partstechShopSettings, $repairOrder->customer)['key'];
    $pricingMode = $line->pricing_mode ?: $concernDefaultPartPricingMode;
@endphp

<div id="line-editor-{{ $line->id }}">
    <div
        x-data="arkPartPricing({
            type: 'part',
            concernSummary: @js($concern->summary),
            pricingMode: '{{ $pricingMode }}',
            defaultPricingMode: '{{ $concernDefaultPartPricingMode }}',
            defaultPartSell: '{{ $concernDefaultPartPricingMode === 'manual' ? '0' : '' }}',
            matrixKey: '{{ $line->pricing_matrix_key }}',
            explicitMatrix: true,
            cost: '{{ $line->part_cost_cents === null ? '' : $totals->decimal($line->part_cost_cents) }}',
            sell: '{{ $totals->decimal($line->unit_price_cents) }}',
            sellEdited: {{ $line->is_overridden || $line->pricing_mode === 'manual' ? 'true' : 'false' }},
            {{-- Existing matrix lines keep persisted sell until the advisor changes cost/matrix. --}}
            preservePersistedSell: {{ $line->is_overridden || $line->pricing_mode === 'manual' ? 'false' : 'true' }},
            defaultLaborRate: '{{ $defaultLaborRate }}',
        }, @js($partsMatrices), @js($concernPartsMatrixKey), '{{ route('operations.repair-orders.lines.pricing-preview', $repairOrder) }}')"
    >
        <form
            id="line-update-{{ $line->id }}"
            method="POST"
            action="{{ route('operations.repair-orders.lines.update', [$repairOrder, $line]) }}"
            data-workspace-modal-form="edit-line"
            data-worksheet-continuity
            data-refresh-scope="worksheet"
            data-continuity-focus="#line-{{ $line->id }}"
            @submit.prevent="submitLine($event)"
        >
            @csrf
            @method('PATCH')
            <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
            <input type="hidden" name="repair_order_concern_id" value="{{ $line->repair_order_concern_id }}">
            <input type="hidden" name="repair_order_work_group_id" value="{{ $line->repair_order_work_group_id }}">
            <input type="hidden" name="type" value="part">

            @include('operations.repair-orders.partials.repair-order-part-line-entry', [
                'description' => $line->description,
                'customerDescription' => $line->customer_description,
                'quantity' => $line->quantity,
                'vendorId' => $line->vendor_id,
                'vendorName' => $line->vendor_name,
                'vendorControlId' => 'part-vendor-'.$line->id,
                'partNumber' => $line->part_number,
                'sourcingNotes' => $line->sourcing_notes,
                'partSource' => $line->part_source?->value ?? $line->part_source,
                'partClassification' => $line->part_classification?->value ?? $line->part_classification,
                'partWarrantyImpact' => $line->part_warranty_impact?->value ?? $line->part_warranty_impact,
                'customerPartPosture' => null,
                'currentProcurementState' => $line->procurementState(),
                'hasCore' => (bool) $line->has_core,
                'saveOldPart' => (bool) $line->save_old_part,
                'partsMatrices' => $partsMatrices,
                'showSubmit' => false,
                'submitLabel' => 'Save Part',
            ])

            <div class="mt-3 d-flex flex-column gap-2">
                @if ($line->selling_price_basis !== \App\Ark\Operations\RepairOrders\SellingPriceBasis::IntentionalZero)
                    <label
                        class="form-check"
                        x-show="Number.parseFloat(String(sell ?? '').replace(/,/g, '')) === 0"
                        x-cloak
                    >
                        <input type="checkbox" class="form-check-input" name="intentional_zero_sell" value="1">
                        <span class="form-check-label">Set customer price as intentional $0 (authorized free / included)</span>
                    </label>
                @endif
                @if ($line->fitment_status === \App\Ark\Operations\RepairOrders\FitmentStatus::RequiredUnresolved
                    || $line->fitment_status === \App\Ark\Operations\RepairOrders\FitmentStatus::Unknown)
                    <label class="form-check">
                        <input type="checkbox" class="form-check-input" name="confirm_fitment" value="1">
                        <span class="form-check-label">Confirm Required Fitment for This Vehicle</span>
                    </label>
                @endif
                <label class="form-check">
                    <input type="checkbox" class="form-check-input" name="cost_is_estimated" value="1" @checked($line->acquisition_cost_basis === \App\Ark\Operations\RepairOrders\AcquisitionCostBasis::Estimated)>
                    <span class="form-check-label">Acquisition Cost Is Estimated (Not Yet Verified)</span>
                </label>
            </div>

            <div class="mt-3">
                @include('operations.repair-orders.partials.repair-order-line-financial-controls', [
                    'financialOptions' => app(\App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter::class)
                        ->forLine($repairOrder, $concern, $line, mayCustomize: \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user()) || auth()->user()?->can('settings.manage')),
                    'totals' => $totals,
                    'repairOrder' => $repairOrder,
                    'concern' => $concern,
                    'line' => $line,
                    'lineType' => $line->type->value,
                    'controlId' => 'line-fin-'.$line->id,
                ])
            </div>
        </form>
    </div>
</div>
