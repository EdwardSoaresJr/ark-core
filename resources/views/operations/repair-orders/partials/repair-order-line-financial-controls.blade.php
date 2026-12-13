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
    class="d-flex flex-column gap-2"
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
    <div class="d-flex flex-column gap-2">
        <div>
            <label class="form-label" for="{{ $controlId }}-tax-search">Sales tax</label>
            <div class="position-relative" @click.outside="taxOpen = false">
                <input type="hidden" :name="fieldPrefix + '_tax_selection'" :value="taxValue">
                <input type="hidden" :name="fieldPrefix + '_tax_mode'" :value="taxModeValue()">
                <input type="hidden" :name="fieldPrefix + '_tax_group_key'" :value="taxGroupKey()">
                <input
                    type="search"
                    id="{{ $controlId }}-tax-search"
                    class="form-control form-control-sm"
                    role="combobox"
                    aria-autocomplete="list"
                    :aria-expanded="taxOpen ? 'true' : 'false'"
                    aria-controls="{{ $controlId }}-tax-list"
                    autocomplete="off"
                    x-model="taxFilter"
                    @focus="onTaxFocus()"
                    @input="taxOpen = true"
                    @blur="onTaxBlur()"
                    @keydown.escape.prevent="taxOpen = false"
                    @keydown.arrow-down.prevent="moveTaxHighlight(1)"
                    @keydown.arrow-up.prevent="moveTaxHighlight(-1)"
                    @keydown.enter.prevent="selectHighlightedTax()"
                    :placeholder="selectedTaxLabel()"
                    :title="selectedTaxLabel()"
                >
                <div
                    id="{{ $controlId }}-tax-list"
                    class="dropdown-menu w-100 mt-1 shadow-sm"
                    :class="{ show: taxOpen }"
                    style="max-height: 16rem; overflow-y: auto; position: absolute; z-index: 1080;"
                    x-show="taxOpen"
                    x-cloak
                    role="listbox"
                >
                    <template x-for="(opt, idx) in filteredTaxOptions()" :key="opt.value">
                        <button
                            type="button"
                            class="dropdown-item text-wrap"
                            style="white-space: normal;"
                            role="option"
                            :class="{ active: idx === taxHighlight }"
                            :aria-selected="opt.value === taxValue"
                            @click="selectTax(opt.value)"
                            x-text="opt.label"
                        ></button>
                    </template>
                    <div class="dropdown-item text-secondary small text-wrap" x-show="filteredTaxOptions().length === 0">
                        No matching tax treatments
                    </div>
                </div>
            </div>
            <p class="form-hint small text-secondary mb-0 mt-1 text-wrap" style="white-space: normal;" x-text="selectedTaxLabel()"></p>
        </div>
        <div>
            <label class="form-label" for="{{ $controlId }}-fee">Shop fee</label>
            <select
                id="{{ $controlId }}-fee"
                :name="fieldPrefix + '_shop_fee_mode'"
                class="form-select form-select-sm"
                x-model="feeValue"
                @change="schedulePreview()"
            >
                <template x-for="opt in feeOptions" :key="opt.value">
                    <option :value="opt.value" x-text="opt.label" :selected="opt.value === feeValue"></option>
                </template>
            </select>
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
                    <th class="text-end">Tax amount</th>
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
            <div class="subheader mb-0">Custom jurisdiction treatment</div>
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
