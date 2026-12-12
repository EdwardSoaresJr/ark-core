{{-- Compact sales tax + shop fee controls. Expects $financialOptions from LineFinancialOptionsPresenter. --}}
@php
    use App\Ark\Operations\EstimatePricing\FinancialTreatment;

    $financialOptions = $financialOptions ?? [];
    $taxOptions = $financialOptions['tax_options'] ?? [];
    $feeOptions = $financialOptions['fee_options'] ?? [];
    $selectedTax = (string) ($financialOptions['selected_tax_value'] ?? 'inherit');
    $selectedFee = (string) ($financialOptions['selected_fee_value'] ?? 'inherit');
    $previewTaxCents = (int) ($financialOptions['preview_tax_cents'] ?? 0);
    $breakdown = $financialOptions['breakdown'] ?? [];
    $totals = $totals ?? null;
    $fieldPrefix = $fieldPrefix ?? 'financial';
    $searchable = count($taxOptions) >= 8;
    $controlId = $controlId ?? 'fin-'.uniqid();
@endphp

<div
    class="d-flex flex-column gap-2"
    data-line-financial-controls
    x-data="{
        taxValue: @js($selectedTax),
        feeValue: @js($selectedFee),
        breakdownOpen: false,
        taxFilter: '',
        get filteredTaxOptions() {
            const q = this.taxFilter.trim().toLowerCase();
            const opts = @js($taxOptions);
            if (! q) return opts;
            return opts.filter((o) => String(o.label || '').toLowerCase().includes(q));
        },
    }"
>
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-6">
            <label class="form-label" for="{{ $controlId }}-tax">Sales tax</label>
            @if ($searchable)
                <input
                    type="search"
                    class="form-control form-control-sm mb-1"
                    placeholder="Search tax groups…"
                    x-model="taxFilter"
                    aria-label="Search tax groups"
                >
            @endif
            <select
                id="{{ $controlId }}-tax"
                name="{{ $fieldPrefix }}_tax_selection"
                class="form-select form-select-sm"
                x-model="taxValue"
            >
                <template x-for="opt in filteredTaxOptions" :key="opt.value">
                    <option :value="opt.value" x-text="opt.label" :selected="opt.value === taxValue"></option>
                </template>
                @foreach ($taxOptions as $opt)
                    <option value="{{ $opt['value'] }}" @selected($opt['value'] === $selectedTax) x-show="false">
                        {{ $opt['label'] }}
                    </option>
                @endforeach
            </select>
            <input type="hidden" name="{{ $fieldPrefix }}_tax_mode" :value="taxValue === 'non_taxable' ? 'non_taxable' : (taxValue.startsWith('group:') ? 'group' : (taxValue === 'custom' ? 'custom' : 'inherit'))">
            <input type="hidden" name="{{ $fieldPrefix }}_tax_group_key" :value="taxValue.startsWith('group:') ? taxValue.slice(6) : ''">
        </div>
        <div class="col-12 col-md-6">
            <label class="form-label" for="{{ $controlId }}-fee">Shop fee</label>
            <select
                id="{{ $controlId }}-fee"
                name="{{ $fieldPrefix }}_shop_fee_mode"
                class="form-select form-select-sm"
                x-model="feeValue"
            >
                @foreach ($feeOptions as $opt)
                    <option value="{{ $opt['value'] }}" @selected($opt['value'] === $selectedFee)>
                        {{ $opt['label'] }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 small">
        <span class="text-secondary">
            Tax:
            <span class="ark-money fw-medium text-body">
                {{ $totals ? '$'.$totals->decimal($previewTaxCents) : '$'.number_format($previewTaxCents / 100, 2) }}
            </span>
        </span>
        @if ($breakdown !== [])
            <button type="button" class="btn btn-link btn-sm p-0" @click="breakdownOpen = ! breakdownOpen" :aria-expanded="breakdownOpen">
                <span x-text="breakdownOpen ? 'Hide breakdown' : 'View breakdown'"></span>
            </button>
        @endif
    </div>

    @if ($breakdown !== [])
        <div class="table-responsive" x-show="breakdownOpen" x-cloak x-collapse>
            <table class="table table-sm table-vcenter mb-0">
                <thead>
                    <tr>
                        <th>Jurisdiction</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Tax amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($breakdown as $row)
                        <tr>
                            <td>{{ $row['name'] ?? '' }}</td>
                            <td class="text-end ark-money">{{ $row['rate'] ?? '0' }}%</td>
                            <td class="text-end ark-money">
                                {{ $totals ? '$'.$totals->decimal((int) ($row['tax_cents'] ?? 0)) : '$'.number_format(((int) ($row['tax_cents'] ?? 0)) / 100, 2) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
