@php
    $cancelUrl = $cancelUrl ?? route('operations.repair-orders.show', $repairOrder);
@endphp

<div id="line-editor-{{ $line->id }}">
    <div
        x-data="arkPartPricing({
            type: 'sublet',
            concernSummary: @js($concern->summary),
            cost: '{{ $line->part_cost_cents === null ? '' : $totals->decimal($line->part_cost_cents) }}',
            sell: '{{ $totals->decimal($line->unit_price_cents) }}',
            sellEdited: true,
            defaultLaborRate: '{{ $defaultLaborRate }}',
        }, @js($partsMatrices), @js($concernPartsMatrixKey ?? ''), '{{ route('operations.repair-orders.lines.pricing-preview', $repairOrder) }}')"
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
            <input type="hidden" name="type" value="sublet">
            <input type="hidden" name="pricing_mode" value="manual">
            <input type="hidden" name="unit_price_override" value="1">

            <div class="d-flex flex-column gap-3" data-line-entry-simple data-line-entry-type="sublet">
                <label class="d-block">
                    <span class="form-label">Sublet description</span>
                    <input
                        name="description"
                        value="{{ $line->description }}"
                        required
                        placeholder="Vendor work description"
                        class="form-control"
                    >
                </label>

                <div class="d-block">
                    @include('operations.repair-orders.partials.repair-order-vendor-selector', [
                        'vendorId' => $line->vendor_id,
                        'vendorName' => $line->vendor_name,
                        'controlId' => 'sublet-vendor-'.$line->id,
                    ])
                </div>

                <fieldset class="form-fieldset mb-0">
                    <legend class="subheader mb-2">Sublet pricing</legend>
                    <div class="row g-2">
                        <label class="col-6 col-md-3">
                            <span class="form-label">Vendor cost</span>
                            <input
                                name="part_cost"
                                x-model="cost"
                                @input="onSubletCostInput()"
                                @blur="onCostBlur()"
                                inputmode="decimal"
                                placeholder="0.00"
                                class="form-control text-end ark-money"
                            >
                        </label>
                        <label class="col-6 col-md-3">
                            <span class="form-label">Markup %</span>
                            <input
                                x-model="markup"
                                @input="onSubletMarkupInput()"
                                inputmode="decimal"
                                placeholder="e.g. 15"
                                class="form-control text-end ark-money"
                            >
                        </label>
                        <label class="col-6 col-md-3">
                            <span class="form-label">Sell price</span>
                            <input
                                name="unit_price"
                                x-model="sell"
                                @input="onSellInput()"
                                required
                                inputmode="decimal"
                                placeholder="0.00"
                                class="form-control text-end ark-money"
                            >
                        </label>
                        <label class="col-6 col-md-3">
                            <span class="form-label">Quantity</span>
                            <input
                                name="quantity"
                                value="{{ $line->quantity }}"
                                required
                                inputmode="decimal"
                                placeholder="1"
                                class="form-control text-end ark-money"
                            >
                        </label>
                    </div>
                    <p class="form-hint mt-2 mb-0">
                        <span x-text="subletPricingGuidance()"></span>
                        <template x-if="marginPercentage">
                            <span> · Margin <span x-text="marginPercentage"></span>%</span>
                        </template>
                        <template x-if="markupPercentage">
                            <span> · Markup <span x-text="markupPercentage"></span>%</span>
                        </template>
                    </p>
                </fieldset>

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
