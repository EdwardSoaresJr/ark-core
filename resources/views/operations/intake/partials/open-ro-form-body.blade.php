@php
    use App\Ark\Operations\RepairOrders\RepairOrderVisitMode;
    use App\Ark\Operations\Settings\ShopSettings;

    $shopSettings = ShopSettings::current();
    $primaryBillingClasses = $shopSettings->primaryBillingClassRows();
    $selectedBillingClass = old('billing_class', $customer->customer_type ?: 'Retail');
    $selectedVisitMode = old('visit_mode', $shopSettings->defaultVisitMode()->value);
    $defaultsVisitSummary = RepairOrderVisitMode::tryFrom($selectedVisitMode)?->label() ?? 'Drop Off';
    $defaultsAccountSummary = collect($primaryBillingClasses)
        ->first(fn (array $row): bool => strcasecmp($row['name'], (string) $selectedBillingClass) === 0)['name']
        ?? $selectedBillingClass;
@endphp

<div class="row g-3">
    <div class="col-12 col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Reason for Visit</h2>
                    <div class="card-subtitle">What the customer said - not the estimate. Optional now; you can edit it on the RO.</div>
                </div>
            </div>
            <div class="card-body p-2 p-md-3 ark-intake-fields">
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="mileage_in" class="form-label">Odometer</label>
                        <input
                            id="mileage_in"
                            name="mileage_in"
                            type="number"
                            min="0"
                            inputmode="numeric"
                            value="{{ old('mileage_in') }}"
                            class="form-control"
                            placeholder="Miles"
                        >
                    </div>
                    <div class="col-6">
                        <label for="intake-vin-confirm" class="form-label">VIN</label>
                        <input
                            id="intake-vin-confirm"
                            type="text"
                            value="{{ $selectedVehicle->vin ?: ($selectedVehicle->normalized_vin ?: '') }}"
                            class="form-control"
                            placeholder="VIN not recorded"
                            readonly
                        >
                    </div>
                </div>
                <div class="mb-3 ark-intake-fact" data-intake-arrival-photos>
                    <x-tabler.icon name="camera" />
                    <div>
                        <div class="form-label">Arrival photos</div>
                        <div class="text-secondary">Arrival photos not recorded</div>
                    </div>
                </div>
                <div class="position-relative ark-intake-reason" x-data="arkRoMention(@js(($priorVisitMentions['suggestions'] ?? [])))">
                    @if ($appointment ?? null)
                        <label class="form-label" for="visit_reason" data-intake-customer-concern>Customer concern</label>
                    @else
                        <label class="visually-hidden" for="visit_reason">Reason for Visit</label>
                    @endif
                    <textarea
                        id="visit_reason"
                        name="visit_reason"
                        x-ref="field"
                        rows="4"
                        placeholder="e.g. Brakes make noise on hard stops. Comeback from @RO1677."
                        @class(['form-control', 'is-invalid' => $errors->has('visit_reason')])
                        @input="onInput()"
                        @keydown="onKeydown($event)"
                    >{{ old('visit_reason', $initialVisitReason ?? '') }}</textarea>
                    @include('operations.repair-orders.partials.repair-order-mention-suggest-tabler')
                    @error('visit_reason')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mb-3 ark-intake-fact" data-intake-diagnostic-authorization>
                    <x-tabler.icon name="clipboard-check" />
                    <div>
                        <div class="form-label">Diagnostic authorization</div>
                        <div class="text-secondary">Diagnostic authorization not recorded</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <section class="card h-100">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Visit &amp; Defaults</h2>
                    <div class="card-subtitle">Visit posture, account class, and internal advisor context.</div>
                </div>
                <div class="card-actions small text-secondary text-nowrap">{{ $defaultsVisitSummary }} · {{ $defaultsAccountSummary }}</div>
            </div>
            <div class="card-body p-2 p-md-3">
                <div class="mb-3">
                    <div class="form-label required">Visit</div>
                    <div class="form-selectgroup" role="radiogroup" aria-label="Visit Posture" aria-required="true">
                        @foreach (\App\Ark\Operations\RepairOrders\RepairOrderVisitMode::cases() as $mode)
                            <label class="form-selectgroup-item" title="{{ $mode->description() }}">
                                <input
                                    name="visit_mode"
                                    value="{{ $mode->value }}"
                                    type="radio"
                                    class="form-selectgroup-input"
                                    @checked($selectedVisitMode === $mode->value)
                                    @if ($loop->first && $selectedVisitMode === '') required @endif
                                >
                                <span class="form-selectgroup-label">{{ $mode->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('visit_mode')
                        <div class="small text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <div class="form-label">Billing Class</div>
                    <div class="form-selectgroup" role="radiogroup" aria-label="Billing Class for This Visit">
                        @foreach ($primaryBillingClasses as $billingClassRow)
                            <label class="form-selectgroup-item">
                                <input
                                    name="billing_class"
                                    value="{{ $billingClassRow['name'] }}"
                                    type="radio"
                                    class="form-selectgroup-input"
                                    @checked(strcasecmp($selectedBillingClass, $billingClassRow['name']) === 0)
                                    required
                                >
                                <span class="form-selectgroup-label">{{ $billingClassRow['name'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('billing_class')
                        <div class="small text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </section>
    </div>

    <div class="col-12 d-grid d-sm-flex justify-content-sm-end ark-intake-checkin__actions" data-intake-open-actions>
        <button type="submit" class="btn btn-primary btn-lg">Open Repair Order</button>
    </div>
</div>
