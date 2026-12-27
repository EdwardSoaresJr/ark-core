{{-- Compact sales tax + shop fee controls. Expects $financialOptions from LineFinancialOptionsPresenter. --}}
@php
    use App\Ark\Operations\EstimatePricing\FinancialTreatment;
    use App\Ark\Runtime\Authorization\PricingAuthority;

    $financialOptions = $financialOptions ?? [];
    $taxOptions = $financialOptions['tax_options'] ?? [];
    $feeOptions = $financialOptions['fee_options'] ?? [];
    $selectedTax = (string) ($financialOptions['selected_tax_value'] ?? 'inherit');
    $selectedFee = (string) ($financialOptions['selected_fee_value'] ?? 'inherit');
    $previewTaxCents = (int) ($financialOptions['preview_tax_cents'] ?? 0);
    $breakdown = $financialOptions['breakdown'] ?? [];
    $jurisdictions = $financialOptions['jurisdictions'] ?? [];
    $customComponents = $financialOptions['custom_components'] ?? [];
    $mayCustomize = (bool) ($financialOptions['may_customize']
        ?? (PricingAuthority::allows(auth()->user()) || auth()->user()?->can('settings.manage')));
    $totals = $totals ?? null;
    $fieldPrefix = $fieldPrefix ?? 'financial';
    $controlId = $controlId ?? 'fin-'.uniqid();
    $repairOrder = $repairOrder ?? null;
    $concern = $concern ?? null;
    $line = $line ?? null;
    $lineType = $lineType ?? ($line?->type?->value ?? 'part');
    $previewUrl = $previewUrl
        ?? ($repairOrder ? route('operations.repair-orders.lines.financial-preview', $repairOrder) : null);

    $customSeed = [];
    if ($customComponents !== []) {
        foreach ($customComponents as $row) {
            if (! is_array($row)) {
                continue;
            }
            $customSeed[] = [
                'id' => (string) ($row['id'] ?? $row['jurisdiction_id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'rate' => (string) ($row['rate'] ?? '0'),
                'jurisdiction_type' => (string) ($row['jurisdiction_type'] ?? 'other'),
                'reporting_code' => $row['reporting_code'] ?? null,
                'included' => filter_var($row['included'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ];
        }
    } elseif ($jurisdictions !== []) {
        foreach ($jurisdictions as $row) {
            if (! ($row['is_active'] ?? true)) {
                continue;
            }
            $customSeed[] = [
                'id' => (string) ($row['id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'rate' => (string) ($row['rate'] ?? '0'),
                'jurisdiction_type' => (string) ($row['jurisdiction_type'] ?? 'other'),
                'reporting_code' => $row['reporting_code'] ?? null,
                'included' => true,
            ];
        }
    }
@endphp

<div
    class="d-flex flex-column gap-2 ops-fin-controls"
    data-line-financial-controls
    x-data="window.arkLineFinancialControls({
        taxValue: @js($selectedTax),
        feeValue: @js($selectedFee),
        taxOptions: @js($taxOptions),
        feeOptions: @js($feeOptions),
        previewTaxCents: @js($previewTaxCents),
        breakdown: @js($breakdown),
        jurisdictions: @js($jurisdictions),
        customComponents: @js($customSeed),
        mayCustomize: @js($mayCustomize),
        previewUrl: @js($previewUrl),
        concernId: @js($concern?->id),
        lineId: @js($line?->id),
        lineType: @js(is_string($lineType) ? $lineType : ($lineType?->value ?? 'part')),
        fieldPrefix: @js($fieldPrefix),
        csrf: @js(csrf_token()),
    })"
>
    <input type="hidden" :name="fieldPrefix + '_tax_selection'" :value="taxValue">
    <input type="hidden" :name="fieldPrefix + '_tax_mode'" :value="taxModeValue()">
    <input type="hidden" :name="fieldPrefix + '_tax_group_key'" :value="taxGroupKey()">
    <input type="hidden" :name="fieldPrefix + '_shop_fee_mode'" :value="feeValue">

    <div class="d-flex flex-column gap-2">
        {{-- Sales tax: shared listbox; search only when the option list is long. --}}
        <div class="ops-fin-field">
            <label class="form-label" :id="'{{ $controlId }}-tax-label'" for="{{ $controlId }}-tax-trigger">Sales Tax</label>
            <div class="ops-fin-dropdown" :class="{ 'is-open': openMenu === 'tax' }">
                <button
                    type="button"
                    id="{{ $controlId }}-tax-trigger"
                    class="ops-fin-dropdown__trigger"
                    x-ref="taxTrigger"
                    aria-haspopup="listbox"
                    :aria-expanded="openMenu === 'tax' ? 'true' : 'false'"
                    aria-controls="{{ $controlId }}-tax-list"
                    :aria-labelledby="'{{ $controlId }}-tax-label'"
                    :title="selectedTaxLabel()"
                    @click.prevent.stop="toggleMenu('tax')"
                    @keydown.arrow-down.prevent="openMenu !== 'tax' ? toggleMenu('tax') : moveHighlight('tax', 1)"
                    @keydown.arrow-up.prevent="openMenu === 'tax' && moveHighlight('tax', -1)"
                    @keydown.enter.prevent="openMenu === 'tax' ? selectHighlighted('tax') : toggleMenu('tax')"
                    @keydown.space.prevent="toggleMenu('tax')"
                >
                    <span class="ops-fin-dropdown__value" x-text="selectedTaxLabel()"></span>
                    <span class="ops-fin-dropdown__chevron" aria-hidden="true"></span>
                </button>
                <div
                    id="{{ $controlId }}-tax-list"
                    class="ops-fin-dropdown__menu"
                    x-show="openMenu === 'tax'"
                    x-cloak
                    role="listbox"
                    :aria-labelledby="'{{ $controlId }}-tax-label'"
                    @click.stop
                    @keydown.arrow-down.prevent="moveHighlight('tax', 1)"
                    @keydown.arrow-up.prevent="moveHighlight('tax', -1)"
                    @keydown.enter.prevent="selectHighlighted('tax')"
                >
                    <div class="ops-fin-dropdown__search" x-show="taxSearchEnabled()" x-cloak>
                        <input
                            type="search"
                            class="form-control form-control-sm"
                            x-ref="taxSearch"
                            x-model="taxFilter"
                            data-ark-workspace-dirty="off"
                            placeholder="Search tax treatments…"
                            aria-label="Search Tax Treatments"
                            autocomplete="off"
                            @keydown.arrow-down.prevent="moveHighlight('tax', 1)"
                            @keydown.arrow-up.prevent="moveHighlight('tax', -1)"
                            @keydown.enter.prevent="selectHighlighted('tax')"
                            @keydown.escape.stop.prevent="closeMenus()"
                        >
                    </div>
                    <div class="ops-fin-dropdown__options">
                        <template x-for="(opt, idx) in filteredTaxOptions()" :key="opt.value">
                            <button
                                type="button"
                                class="ops-fin-dropdown__option"
                                role="option"
                                :class="{ 'is-active': idx === taxHighlight, 'is-selected': opt.value === taxValue }"
                                :aria-selected="opt.value === taxValue"
                                @mouseenter="taxHighlight = idx"
                                @click.prevent="selectTax(opt.value)"
                            >
                                <span class="ops-fin-dropdown__option-label" x-text="opt.label"></span>
                            </button>
                        </template>
                        <div class="ops-fin-dropdown__empty" x-show="filteredTaxOptions().length === 0">
                            No matching tax treatments
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Shop fee: same listbox chrome; search disabled for short lists. --}}
        <div class="ops-fin-field">
            <label class="form-label" :id="'{{ $controlId }}-fee-label'" for="{{ $controlId }}-fee-trigger">Shop Fee</label>
            <div class="ops-fin-dropdown" :class="{ 'is-open': openMenu === 'fee' }">
                <button
                    type="button"
                    id="{{ $controlId }}-fee-trigger"
                    class="ops-fin-dropdown__trigger"
                    x-ref="feeTrigger"
                    aria-haspopup="listbox"
                    :aria-expanded="openMenu === 'fee' ? 'true' : 'false'"
                    aria-controls="{{ $controlId }}-fee-list"
                    :aria-labelledby="'{{ $controlId }}-fee-label'"
                    :title="selectedFeeLabel()"
                    @click.prevent.stop="toggleMenu('fee')"
                    @keydown.arrow-down.prevent="openMenu !== 'fee' ? toggleMenu('fee') : moveHighlight('fee', 1)"
                    @keydown.arrow-up.prevent="openMenu === 'fee' && moveHighlight('fee', -1)"
                    @keydown.enter.prevent="openMenu === 'fee' ? selectHighlighted('fee') : toggleMenu('fee')"
                    @keydown.space.prevent="toggleMenu('fee')"
                >
                    <span class="ops-fin-dropdown__value" x-text="selectedFeeLabel()"></span>
                    <span class="ops-fin-dropdown__chevron" aria-hidden="true"></span>
                </button>
                <div
                    id="{{ $controlId }}-fee-list"
                    class="ops-fin-dropdown__menu"
                    x-show="openMenu === 'fee'"
                    x-cloak
                    role="listbox"
                    :aria-labelledby="'{{ $controlId }}-fee-label'"
                    @click.stop
                    @keydown.arrow-down.prevent="moveHighlight('fee', 1)"
                    @keydown.arrow-up.prevent="moveHighlight('fee', -1)"
                    @keydown.enter.prevent="selectHighlighted('fee')"
                >
                    <div class="ops-fin-dropdown__options">
                        <template x-for="(opt, idx) in feeOptions" :key="opt.value">
                            <button
                                type="button"
                                class="ops-fin-dropdown__option"
                                role="option"
                                :class="{ 'is-active': idx === feeHighlight, 'is-selected': opt.value === feeValue }"
                                :aria-selected="opt.value === feeValue"
                                @mouseenter="feeHighlight = idx"
                                @click.prevent="selectFee(opt.value)"
                            >
                                <span class="ops-fin-dropdown__option-label" x-text="opt.label"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 small">
        <span class="text-secondary">
            Tax preview:
            <span class="ark-money fw-medium text-body" x-text="previewDisplay()"></span>
            <span class="text-secondary" x-show="previewPending && previewReady" x-cloak>…</span>
            <span class="text-danger" x-show="previewError && previewReady" x-text="previewError" x-cloak></span>
        </span>
        <button
            type="button"
            class="btn btn-link btn-sm p-0"
            @click="breakdownOpen = ! breakdownOpen"
            :aria-expanded="breakdownOpen"
            x-show="breakdown.length > 0"
        >
            <span x-text="breakdownOpen ? 'Hide breakdown' : 'View breakdown'"></span>
        </button>
    </div>

    <div class="table-responsive" x-show="breakdownOpen && breakdown.length > 0" x-cloak>
        <table class="table table-sm table-vcenter mb-0">
            <thead>
                <tr>
                    <th>Jurisdiction</th>
                    <th class="text-end">Rate</th>
                    <th class="text-end">Tax Amount</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in breakdown" :key="row.id || row.name">
                    <tr>
                        <td x-text="row.name"></td>
                        <td class="text-end ark-money" x-text="(row.rate || '0') + '%'"></td>
                        <td class="text-end ark-money" x-text="row.amount || formatMoney(row.tax_cents || 0)"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="border rounded p-2 bg-body-tertiary" x-show="taxValue === 'custom' && mayCustomize" x-cloak data-custom-tax-editor>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div class="subheader mb-0">Custom Jurisdiction Treatment</div>
            <p class="text-secondary small mb-0">Include, exclude, or override rates. Empty selection is rejected — use Non-taxable for exemption.</p>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th style="width: 2.5rem;">Incl.</th>
                        <th>Jurisdiction</th>
                        <th class="text-end" style="width: 7rem;">Rate %</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(row, idx) in customComponents" :key="row.id">
                        <tr>
                            <td>
                                <input type="checkbox" class="form-check-input" x-model="row.included" @change="onCustomChange()">
                            </td>
                            <td>
                                <div class="fw-medium" x-text="row.name"></div>
                                <div class="small text-secondary" x-text="row.jurisdiction_type"></div>
                            </td>
                            <td>
                                <input
                                    type="number"
                                    class="form-control form-control-sm text-end"
                                    min="0"
                                    max="100"
                                    step="0.001"
                                    x-model="row.rate"
                                    @change="onCustomChange()"
                                    :disabled="! row.included"
                                >
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <input type="hidden" :name="fieldPrefix + '_custom_components'" :value="JSON.stringify(customComponents)">
    </div>

    {{-- Preserve custom JSON when custom is selected but editor hidden from unauthorized users --}}
    <template x-if="taxValue === 'custom' && ! mayCustomize && customComponents.length">
        <input type="hidden" :name="fieldPrefix + '_custom_components'" :value="JSON.stringify(customComponents)">
    </template>
</div>
