<div id="line-editor-{{ $line->id }}">
    <div
        x-data="arkPartPricing({
            type: 'fee',
            concernSummary: @js($concern->summary),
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
            <input type="hidden" name="type" value="fee">
            <input type="hidden" name="pricing_mode" value="manual">

            <div class="d-flex flex-column gap-3" data-line-entry-simple data-line-entry-type="fee">
                <label class="d-block">
                    <span class="form-label">Fee description</span>
                    <input
                        name="description"
                        value="{{ $line->description }}"
                        required
                        placeholder="Shop supplies / hazmat"
                        class="form-control"
                    >
                </label>

                <fieldset class="form-fieldset mb-0">
                    <legend class="subheader mb-2">Fee amount</legend>
                    <div class="row g-2">
                        <label class="col-6">
                            <span class="form-label">Amount</span>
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
                        <label class="col-6">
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
