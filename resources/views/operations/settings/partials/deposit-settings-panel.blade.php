@php
    $selectedDiagnosticKeys = old(
        'default_deposit_diagnostic_labor_category_keys',
        $settings->defaultDepositDiagnosticLaborCategoryKeys(),
    );
    $depositIncludeDiagnostics = (bool) old('default_deposit_include_diagnostics', $settings->defaultDepositIncludeDiagnostics());
    $collectionMode = old('deposit_policy_mode', $settings->depositCollectionMode()->value);
    $amountKind = old('deposit_amount_kind', $settings->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Fixed ? 'fixed' : ($settings->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Full ? 'full' : 'percent'));
    $partsPercent = old('deposit_parts_percent', $settings->depositCalculationPartsPercent());
    $laborPercent = old('deposit_labor_percent', $settings->depositCalculationLaborPercent());
    $includeTaxAndFees = (bool) old('deposit_include_tax_and_fees', $settings->depositCalculationIncludeTaxAndFees());
    $excludedBillingClasses = old('deposit_excluded_billing_class_keys', $settings->depositExcludedBillingClassKeys());
@endphp
<form method="POST" action="{{ route('operations.settings.shop.deposits.update') }}" x-data="arkDepositPolicySettings({
    depositEnabled: @js($settings->depositSuggestionsEnabled()),
    depositIncludeDiagnostics: @js($depositIncludeDiagnostics),
    policyMode: @js($collectionMode),
    amountKind: @js($amountKind),
    partsPercent: @js((float) $partsPercent),
    laborPercent: @js((float) $laborPercent),
    fixedAmount: @js((float) old('deposit_fixed', $settings->depositFixedCents() ? $settings->depositFixedCents() / 100 : 0)),
    includeTaxAndFees: @js($includeTaxAndFees),
    minApprovedParts: @js((float) old('deposit_min_approved_parts', $settings->depositMinApprovedPartsCents() / 100)),
    minApprovedRepair: @js((float) old('deposit_min_approved_repair', $settings->depositMinApprovedRepairCents() / 100)),
    minDeposit: @js((float) old('deposit_min_amount', $settings->depositMinAmountCents() / 100)),
    maxDeposit: @js((float) old('deposit_max_amount', $settings->depositMaxAmountCents() / 100)),
    previewParts: 619.98,
    previewLabor: 1435.50,
    previewTaxFees: 50.84
})" data-settings-deposits>
    @csrf
    @method('PATCH')
    <input type="hidden" name="default_deposit_enabled" value="1">
    <p class="text-secondary small">
        Calculation rules apply to both manual suggestions and automatic requests. Collection mode only decides whether staff request the deposit or the shop requests it automatically.
    </p>
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <fieldset class="mb-3">
                <legend class="form-label">Deposit collection</legend>
                @foreach (\App\Ark\Operations\Financial\ShopDepositPolicyMode::collectionCases() as $mode)
                    <label class="form-check">
                        <input type="radio" name="deposit_policy_mode" value="{{ $mode->value }}" x-model="policyMode" @checked($collectionMode === $mode->value) class="form-check-input">
                        <span class="form-check-label">{{ $mode->label() }}</span>
                    </label>
                @endforeach
            </fieldset>
            <div x-show="policyMode !== 'none'" class="mb-3">
                <h3 class="h4">Calculation</h3>
                <label class="form-label" for="deposit_amount_kind">How the deposit is calculated</label>
                <select id="deposit_amount_kind" name="deposit_amount_kind" x-model="amountKind" class="form-select mb-2">
                    @if ($settings->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Full)
                        <option value="full">Full eligible amount</option>
                    @endif
                    <option value="percent">Percentages of parts and labor</option>
                    <option value="fixed">Fixed-dollar deposit</option>
                </select>
                <div x-show="amountKind !== 'fixed'" x-cloak class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="deposit_parts_percent">Parts percentage</label>
                        <div class="input-group">
                            <input id="deposit_parts_percent" type="number" min="0" max="100" step="0.01" name="deposit_parts_percent" x-model.number="partsPercent" class="form-control">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="deposit_labor_percent">Labor percentage</label>
                        <div class="input-group">
                            <input id="deposit_labor_percent" type="number" min="0" max="100" step="0.01" name="deposit_labor_percent" x-model.number="laborPercent" class="form-control">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>
                <div x-show="amountKind === 'fixed'" x-cloak>
                    <label class="form-label" for="deposit_fixed">Fixed amount</label>
                    <input id="deposit_fixed" type="number" min="0" step="0.01" name="deposit_fixed" x-model.number="fixedAmount" class="form-control">
                </div>
                <label class="form-check mt-3">
                    <input type="hidden" name="deposit_include_tax_and_fees" value="0">
                    <input type="checkbox" name="deposit_include_tax_and_fees" value="1" x-model="includeTaxAndFees" @checked($includeTaxAndFees) class="form-check-input">
                    <span class="form-check-label">Include applicable taxes and fees</span>
                </label>
                <input type="hidden" name="default_deposit_include_parts" value="{{ $settings->defaultDepositIncludeParts() ? '1' : '0' }}">
                <details class="border rounded p-3 mt-3">
                    <summary class="fw-semibold">Advanced calculation</summary>
                    <div class="row g-3 mt-1">
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="deposit_min_approved_parts">Minimum approved parts subtotal</label>
                            <input id="deposit_min_approved_parts" type="number" min="0" step="0.01" name="deposit_min_approved_parts" x-model.number="minApprovedParts" class="form-control">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="deposit_min_approved_repair">Minimum approved repair subtotal</label>
                            <input id="deposit_min_approved_repair" type="number" min="0" step="0.01" name="deposit_min_approved_repair" x-model.number="minApprovedRepair" class="form-control">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="deposit_min_amount">Minimum deposit amount</label>
                            <input id="deposit_min_amount" type="number" min="0" step="0.01" name="deposit_min_amount" x-model.number="minDeposit" class="form-control">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="deposit_max_amount">Maximum deposit amount</label>
                            <input id="deposit_max_amount" type="number" min="0" step="0.01" name="deposit_max_amount" x-model.number="maxDeposit" class="form-control">
                        </div>
                    </div>
                    <fieldset class="mt-3">
                        <legend class="form-label">Exclude billing classes</legend>
                        @foreach ($settings->customerTypeRows() as $billingClass)
                            <label class="form-check">
                                <input type="checkbox" name="deposit_excluded_billing_class_keys[]" value="{{ $billingClass['key'] }}" @checked(in_array($billingClass['key'], $excludedBillingClasses, true)) class="form-check-input">
                                <span class="form-check-label">{{ $billingClass['name'] }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <label class="form-check mt-3">
                        <input type="hidden" name="default_deposit_include_diagnostics" value="0">
                        <input type="checkbox" name="default_deposit_include_diagnostics" value="1" x-model="depositIncludeDiagnostics" @checked($depositIncludeDiagnostics) class="form-check-input">
                        <span class="form-check-label">Include diagnostic labor on Diagnostics scopes</span>
                    </label>
                    <fieldset x-show="depositIncludeDiagnostics" x-cloak class="border rounded p-3 mt-2">
                        <legend class="subheader float-none w-auto px-1 mb-1">Diagnostic labor categories</legend>
                        <div class="row g-2">
                            @foreach ($settings->laborCategories() as $category)
                                <div class="col-12 col-sm-6">
                                    <label class="form-check mb-0">
                                        <input
                                            type="checkbox"
                                            name="default_deposit_diagnostic_labor_category_keys[]"
                                            value="{{ $category['key'] }}"
                                            @checked(in_array($category['key'], $selectedDiagnosticKeys, true))
                                            class="form-check-input"
                                        >
                                        <span class="form-check-label">{{ $category['name'] }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('default_deposit_diagnostic_labor_category_keys')
                            <div class="text-danger small mt-2">{{ $message }}</div>
                        @enderror
                    </fieldset>
                </details>
            </div>
        </div>
        <div class="col-12 col-xl-6">
            <fieldset class="mb-3">
                <legend class="form-label">Deposit requirements</legend>
                <p class="text-secondary small">These restrictions apply only when an outstanding required deposit exists.</p>
                <label class="form-check">
                    <input type="hidden" name="deposit_required_before_scheduling" value="0">
                    <input type="checkbox" name="deposit_required_before_scheduling" value="1" @checked((bool) old('deposit_required_before_scheduling', $settings->depositRequiredBeforeScheduling())) class="form-check-input">
                    <span class="form-check-label">Scheduling appointments</span>
                </label>
                <label class="form-check">
                    <input type="hidden" name="deposit_required_before_ordering_parts" value="0">
                    <input type="checkbox" name="deposit_required_before_ordering_parts" value="1" @checked((bool) old('deposit_required_before_ordering_parts', $settings->depositRequiredBeforeOrderingParts())) class="form-check-input">
                    <span class="form-check-label">Ordering parts</span>
                </label>
                <label class="form-check">
                    <input type="hidden" name="deposit_required_before_starting_repairs" value="0">
                    <input type="checkbox" name="deposit_required_before_starting_repairs" value="1" @checked((bool) old('deposit_required_before_starting_repairs', $settings->depositRequiredBeforeStartingRepairs())) class="form-check-input">
                    <span class="form-check-label">Beginning repairs</span>
                </label>
            </fieldset>
            <fieldset class="mb-3">
                <legend class="form-label">Advance payments</legend>
                <label class="form-check">
                    <input type="hidden" name="deposit_voluntary_advances_enabled" value="0">
                    <input type="checkbox" name="deposit_voluntary_advances_enabled" value="1" @checked((bool) old('deposit_voluntary_advances_enabled', $settings->depositVoluntaryAdvancesEnabled())) class="form-check-input">
                    <span class="form-check-label">Allow customers to voluntarily pay toward approved repairs independently of required deposits</span>
                </label>
            </fieldset>
            <div class="border rounded p-3" aria-live="polite">
                <h3 class="h4">Calculation preview</h3>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_parts">Hypothetical parts</label>
                        <input id="deposit_preview_parts" type="number" min="0" step="0.01" x-model.number="previewParts" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_labor">Hypothetical labor</label>
                        <input id="deposit_preview_labor" type="number" min="0" step="0.01" x-model.number="previewLabor" class="form-control">
                    </div>
                    <div class="col-12" x-show="includeTaxAndFees" x-cloak>
                        <label class="form-label" for="deposit_preview_tax">Hypothetical tax and fees</label>
                        <input id="deposit_preview_tax" type="number" min="0" step="0.01" x-model.number="previewTaxFees" class="form-control">
                    </div>
                </div>
                <p class="mb-1 mt-3">Suggested deposit: <strong x-text="previewDepositLabel()"></strong></p>
                <p class="mb-1">Remaining balance: <strong x-text="previewRemainingLabel()"></strong></p>
                <p class="text-secondary small mb-0" x-text="previewExplanation()"></p>
            </div>
        </div>
    </div>
    <div class="d-flex justify-content-end border-top pt-3 mt-3">
        <button type="submit" class="btn btn-primary">Save Deposit Settings</button>
    </div>
</form>
