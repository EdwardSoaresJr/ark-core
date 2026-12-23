@php
    $selectedDiagnosticKeys = old(
        'default_deposit_diagnostic_labor_category_keys',
        $settings->defaultDepositDiagnosticLaborCategoryKeys(),
    );
    $depositIncludeDiagnostics = (bool) old('default_deposit_include_diagnostics', $settings->defaultDepositIncludeDiagnostics());
    $collectionMode = old('deposit_policy_mode', $settings->depositCollectionMode()->value);
    $storedKind = $settings->depositAmountKind();
    $amountKind = old(
        'deposit_amount_kind',
        $storedKind === \App\Ark\Operations\Financial\ShopDepositAmountKind::Fixed ? 'fixed' : 'percent',
    );
    $partsPercent = old('deposit_parts_percent', $settings->depositCalculationPartsPercent());
    $laborPercent = old('deposit_labor_percent', $settings->depositCalculationLaborPercent());
    if ($storedKind === \App\Ark\Operations\Financial\ShopDepositAmountKind::Full && old('deposit_parts_percent') === null && old('deposit_labor_percent') === null) {
        $partsPercent = $settings->deposit_parts_percent === null ? 100 : $partsPercent;
        $laborPercent = $settings->deposit_labor_percent === null ? 100 : $laborPercent;
    }
    $includeTaxAndFees = (bool) old('deposit_include_tax_and_fees', $settings->depositCalculationIncludeTaxAndFees());
    $excludedBillingClasses = old('deposit_excluded_billing_class_keys', $settings->depositExcludedBillingClassKeys());
    $billingClassOptions = collect($settings->customerTypeRows())->map(fn ($row) => ['key' => $row['key'], 'name' => $row['name']])->all();
    $diagnosticOptions = collect($settings->laborCategories())->map(fn ($row) => ['key' => $row['key'], 'name' => $row['name']])->all();
@endphp
<form method="POST" action="{{ route('operations.settings.shop.deposits.update') }}" class="ops-deposit-settings" x-data="arkDepositPolicySettings({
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
    previewPartsTax: 50.84,
    previewPartsFees: 0,
    previewLaborTax: 0,
    previewLaborFees: 50.24
})" data-settings-deposits>
    @csrf
    @method('PATCH')
    <input type="hidden" name="default_deposit_enabled" value="1">
    <input type="hidden" name="deposit_settings_submitted" value="1">
    <input type="hidden" name="default_deposit_include_parts" value="{{ $settings->defaultDepositIncludeParts() ? '1' : '0' }}">

    <div class="ops-deposit-settings__grid">
        <div class="ops-deposit-settings__column">
            <fieldset class="ops-deposit-settings__section">
                <legend class="form-label">Collection method</legend>
                @foreach (\App\Ark\Operations\Financial\ShopDepositPolicyMode::collectionCases() as $mode)
                    <label class="form-check">
                        <input type="radio" name="deposit_policy_mode" value="{{ $mode->value }}" x-model="policyMode" @checked($collectionMode === $mode->value) class="form-check-input">
                        <span class="form-check-label">{{ $mode->label() }}</span>
                    </label>
                @endforeach
            </fieldset>

            <div x-show="policyMode !== 'none'" class="ops-deposit-settings__section">
                <h3 class="form-label">Calculation</h3>
                <label class="form-label" for="deposit_amount_kind">How the deposit is calculated</label>
                <select id="deposit_amount_kind" name="deposit_amount_kind" x-model="amountKind" class="form-select mb-2">
                    <option value="percent">Percentage</option>
                    <option value="fixed">Fixed-dollar amount</option>
                </select>
                <div x-show="amountKind !== 'fixed'" x-cloak class="row g-2">
                    <div class="col-6">
                        <label class="form-label" for="deposit_parts_percent">Parts</label>
                        <div class="input-group">
                            <input id="deposit_parts_percent" type="number" min="0" max="100" step="0.01" name="deposit_parts_percent" x-model.number="partsPercent" class="form-control">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_labor_percent">Labor</label>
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
                <label class="form-check mt-2">
                    <input type="hidden" name="deposit_include_tax_and_fees" value="0">
                    <input type="checkbox" name="deposit_include_tax_and_fees" value="1" x-model="includeTaxAndFees" @checked($includeTaxAndFees) class="form-check-input">
                    <span class="form-check-label">Include applicable taxes and fees</span>
                </label>
            </div>

            <div x-show="policyMode !== 'none'" class="ops-deposit-settings__section">
                <h3 class="form-label">Calculation limits</h3>
                <div class="row g-2">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="deposit_min_approved_parts">Minimum approved parts</label>
                        <input id="deposit_min_approved_parts" type="number" min="0" step="0.01" name="deposit_min_approved_parts" x-model.number="minApprovedParts" class="form-control">
                        <div class="form-hint">0 means no parts threshold.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="deposit_min_approved_repair">Minimum approved repair</label>
                        <input id="deposit_min_approved_repair" type="number" min="0" step="0.01" name="deposit_min_approved_repair" x-model.number="minApprovedRepair" class="form-control">
                        <div class="form-hint">0 means no repair threshold.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="deposit_min_amount">Minimum deposit</label>
                        <input id="deposit_min_amount" type="number" min="0" step="0.01" name="deposit_min_amount" x-model.number="minDeposit" class="form-control">
                        <div class="form-hint">0 does not raise a calculated amount. A zero eligible calculation stays zero.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="deposit_max_amount">Maximum deposit</label>
                        <input id="deposit_max_amount" type="number" min="0" step="0.01" name="deposit_max_amount" x-model.number="maxDeposit" class="form-control">
                        <div class="form-hint">0 means no maximum cap.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="ops-deposit-settings__column">
            <fieldset class="ops-deposit-settings__section">
                <legend class="form-label">Workflow requirements</legend>
                <p class="form-hint mb-2">These apply only when an outstanding required deposit exists.</p>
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

            <div x-show="policyMode !== 'none'" class="ops-deposit-settings__section">
                <x-operations.searchable-multi-select
                    name="deposit_excluded_billing_class_keys"
                    label="Billing class exclusions"
                    :options="$billingClassOptions"
                    :selected="$excludedBillingClasses"
                    empty-label="No billing classes excluded"
                    search-placeholder="Search billing classes…"
                    control-id="deposit-excluded-billing-classes"
                />
            </div>

            <div x-show="policyMode !== 'none'" class="ops-deposit-settings__section">
                <h3 class="form-label">Diagnostic deposit configuration</h3>
                <label class="form-check">
                    <input type="hidden" name="default_deposit_include_diagnostics" value="0">
                    <input type="checkbox" name="default_deposit_include_diagnostics" value="1" x-model="depositIncludeDiagnostics" @checked($depositIncludeDiagnostics) class="form-check-input">
                    <span class="form-check-label">Include diagnostic labor on Diagnostics scopes</span>
                </label>
                <div x-show="depositIncludeDiagnostics" x-cloak class="mt-2">
                    <x-operations.searchable-multi-select
                        name="default_deposit_diagnostic_labor_category_keys"
                        label="Diagnostic labor categories"
                        :options="$diagnosticOptions"
                        :selected="$selectedDiagnosticKeys"
                        empty-label="No diagnostic categories selected"
                        search-placeholder="Search labor categories…"
                        control-id="deposit-diagnostic-labor-categories"
                    />
                    @error('default_deposit_diagnostic_labor_category_keys')
                        <div class="text-danger small mt-2">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <fieldset class="ops-deposit-settings__section">
                <legend class="form-label">Voluntary advance payments</legend>
                <label class="form-check">
                    <input type="hidden" name="deposit_voluntary_advances_enabled" value="0">
                    <input type="checkbox" name="deposit_voluntary_advances_enabled" value="1" @checked((bool) old('deposit_voluntary_advances_enabled', $settings->depositVoluntaryAdvancesEnabled())) class="form-check-input">
                    <span class="form-check-label">Allow customers to pay toward approved repairs without a required deposit</span>
                </label>
            </fieldset>

            <div class="ops-deposit-settings__section" aria-live="polite">
                <h3 class="form-label">Live calculation preview</h3>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_parts">Parts</label>
                        <input id="deposit_preview_parts" type="number" min="0" step="0.01" x-model.number="previewParts" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_labor">Labor</label>
                        <input id="deposit_preview_labor" type="number" min="0" step="0.01" x-model.number="previewLabor" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_parts_tax">Parts tax</label>
                        <input id="deposit_preview_parts_tax" type="number" min="0" step="0.01" x-model.number="previewPartsTax" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_parts_fees">Parts fees</label>
                        <input id="deposit_preview_parts_fees" type="number" min="0" step="0.01" x-model.number="previewPartsFees" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_labor_tax">Labor tax</label>
                        <input id="deposit_preview_labor_tax" type="number" min="0" step="0.01" x-model.number="previewLaborTax" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="deposit_preview_labor_fees">Labor fees</label>
                        <input id="deposit_preview_labor_fees" type="number" min="0" step="0.01" x-model.number="previewLaborFees" class="form-control">
                    </div>
                </div>
                <p class="mb-1 mt-2">Repair total: <strong x-text="previewTotalLabel()"></strong></p>
                <p class="mb-1">Suggested deposit: <strong x-text="previewDepositLabel()"></strong></p>
                <p class="mb-1">Remaining balance: <strong x-text="previewRemainingLabel()"></strong></p>
                <p class="form-hint mb-0" x-text="previewExplanation()"></p>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end border-top pt-3 mt-2">
        <button type="submit" class="btn btn-primary">Save Deposit Settings</button>
    </div>
</form>
