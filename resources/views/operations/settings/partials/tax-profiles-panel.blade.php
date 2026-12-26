{{-- Advisor-facing tax groups are stored as tax_profiles; components reference the jurisdiction library. --}}
@php
    use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;

    $taxEnabled = (bool) old('tax_enabled', $settings->tax_enabled);
    $presentation = old('tax_document_presentation', $settings->taxDocumentPresentation());
    $profiles = old('tax_profiles', $settings->taxProfiles());
    $jurisdictions = old('tax_jurisdictions');
    if (! is_array($jurisdictions)) {
        $jurisdictions = ShopTaxCatalog::jurisdictionsFromShopSettings($settings);
    } else {
        try {
            $jurisdictions = ShopTaxCatalog::normalizeJurisdictions($jurisdictions, strict: true);
        } catch (\Illuminate\Validation\ValidationException) {
            $jurisdictions = ShopTaxCatalog::jurisdictionsFromShopSettings($settings);
        }
    }
    $jurisdictionIds = collect($jurisdictions)->pluck('id')->filter()->all();
    $canAddJurisdiction = count($jurisdictions) < ShopTaxCatalog::MAX_JURISDICTIONS;
    if (! is_array($profiles) || $profiles === []) {
        $profiles = $settings->taxProfiles();
    }
    try {
        $profiles = ShopTaxCatalog::normalizeProfiles(
            collect($profiles)->map(function ($profile): array {
                $profile = is_array($profile) ? $profile : [];
                $profile['is_active'] = filter_var($profile['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN);
                $profile['is_default'] = filter_var($profile['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $profile['taxable_labor'] = filter_var($profile['taxable_labor'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $profile['taxable_parts'] = filter_var($profile['taxable_parts'] ?? true, FILTER_VALIDATE_BOOLEAN);
                $profile['taxable_shop_fees'] = filter_var($profile['taxable_shop_fees'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $profile['components'] = collect($profile['components'] ?? [])->map(function ($component): array {
                    $component = is_array($component) ? $component : [];
                    $component['is_active'] = filter_var($component['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN);

                    return $component;
                })->all();

                return $profile;
            })->all(),
            jurisdictions: $jurisdictions,
        );
    } catch (\Illuminate\Validation\ValidationException) {
        $profiles = $settings->taxProfiles();
    }
    $requestedKey = request()->query('tax_profile');
    $selectedKey = old(
        'selected_tax_profile_key',
        collect($profiles)->firstWhere('key', $requestedKey)['key']
            ?? collect($profiles)->firstWhere('is_default', true)['key']
            ?? $profiles[0]['key'],
    );
    $defaultProfile = collect($profiles)->firstWhere('is_default', true) ?? $profiles[0];
    $canAddProfile = count($profiles) < ShopTaxCatalog::MAX_PROFILES;
@endphp

<form
    method="POST"
    action="{{ route('operations.settings.shop.tax.update') }}"
    data-settings-tax
    x-data="{
        taxEnabled: @js($taxEnabled),
        selectedKey: @js($selectedKey),
        presentation: @js($presentation),
        jurisdictions: @js($jurisdictions),
        jurisdictionLabel(id) {
            const row = this.jurisdictions.find((item) => item.id === id);
            return row ? row.name + ' (' + row.rate + '%)' : 'Choose a jurisdiction';
        },
        applyJurisdictionToRow(selectEl) {
            const id = selectEl.value;
            const row = selectEl.closest('tr');
            if (! row) {
                return;
            }
            const library = this.jurisdictions.find((item) => item.id === id);
            if (! library) {
                return;
            }
            const prefix = selectEl.getAttribute('data-component-field-prefix');
            if (! prefix) {
                return;
            }
            const set = (suffix, value) => {
                const field = row.querySelector('[name="' + prefix + '[' + suffix + ']"]');
                if (field) {
                    field.value = value ?? '';
                }
            };
            set('name', library.name);
            set('rate', library.rate);
            set('jurisdiction_type', library.jurisdiction_type);
            set('reporting_code', library.reporting_code ?? '');
            const rateDisplay = row.querySelector('[data-jurisdiction-rate-display]');
            if (rateDisplay) {
                rateDisplay.textContent = library.rate + '%';
            }
        },
    }"
>
    @csrf
    @method('PATCH')

    {{-- Legacy projection fields: keep existing scrapers/tests and TaxProfile schema 1 projection in sync. --}}
    <input type="hidden" name="tax_label" id="settings-tax-label" value="{{ $defaultProfile['name'] }}">
    <input type="hidden" name="default_tax_rate" id="settings-tax-rate" value="{{ ShopTaxCatalog::combinedRate($defaultProfile) }}">
    <input type="hidden" name="taxable_labor" value="{{ $defaultProfile['taxable_labor'] ? '1' : '0' }}">
    <input type="hidden" name="taxable_parts" value="{{ $defaultProfile['taxable_parts'] ? '1' : '0' }}">
    <input type="hidden" name="taxable_shop_fees" value="{{ $defaultProfile['taxable_shop_fees'] ? '1' : '0' }}">

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div>
            <h3 class="mb-1">Tax Groups</h3>
            <p class="text-secondary small mb-0">
                Tax groups are reusable selections of jurisdictions (components). Advisors pick a group on a repair order, concern, or line.
                New repair orders stamp the <strong>default</strong> group (TaxProfile schema 2+). Changing these settings
                does not reprice existing open or closed ROs.
            </p>
        </div>
        <label class="form-check form-switch mb-0">
            <input type="hidden" name="tax_enabled" value="0">
            <input type="checkbox" name="tax_enabled" value="1" x-model="taxEnabled" @checked($taxEnabled) class="form-check-input">
            <span class="form-check-label">Charge Sales Tax</span>
        </label>
    </div>

    <div class="card card-sm mb-3" data-settings-tax-presentation>
        <div class="card-body">
            <div class="subheader mb-1">Customer Document Presentation</div>
            <p class="text-secondary small">
                Shop-wide preference for how tax appears on estimates and invoices. Same underlying cents either way.
                Itemized document rendering lands in a later slice; the preference is stored now without rewriting issued documents.
            </p>
            <div class="d-flex flex-wrap gap-3">
                <label class="form-check mb-0">
                    <input type="radio" class="form-check-input" name="tax_document_presentation" value="combined" x-model="presentation" @checked($presentation === 'combined')>
                    <span class="form-check-label">Combined — One Sales Tax Line</span>
                </label>
                <label class="form-check mb-0">
                    <input type="radio" class="form-check-input" name="tax_document_presentation" value="itemized" x-model="presentation" @checked($presentation === 'itemized')>
                    <span class="form-check-label">Itemized — Named Components</span>
                </label>
            </div>
        </div>
    </div>

    <p x-show="! taxEnabled" @if ($taxEnabled) x-cloak @endif class="text-secondary small">Tax is off. Estimates and invoices show no sales tax. Turn it on to edit profiles.</p>

    <div x-show="taxEnabled" @unless ($taxEnabled) x-cloak @endunless>
        <div
            class="card card-sm mb-3"
            data-settings-tax-jurisdictions
            x-data="{ jurisdictionFilter: '' }"
        >
            <div class="card-header">
                <div class="subheader mb-0">Jurisdictions</div>
                <p class="text-secondary small mb-0">Reusable tax authorities. Tax groups pick from this library.</p>
            </div>
            @if ($jurisdictions !== [])
                <div class="card-body border-top py-2">
                    <label class="form-label" for="tax-jurisdiction-filter">Filter</label>
                    <input
                        id="tax-jurisdiction-filter"
                        type="search"
                        class="form-control form-control-sm"
                        placeholder="Name, type, or reporting code"
                        x-model="jurisdictionFilter"
                        autocomplete="off"
                    >
                </div>
            @endif
            <div class="table-responsive border-top">
                <table class="table table-vcenter table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th style="width: 7rem">Rate %</th>
                            <th style="width: 9rem">Type</th>
                            <th>Reporting Code</th>
                            <th class="w-1">Active</th>
                            <th class="w-1"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jurisdictions as $jurisdictionIndex => $jurisdiction)
                            <tr
                                @class(['opacity-50' => ! ($jurisdiction['is_active'] ?? true)])
                                x-show="jurisdictionFilter === '' || @js(strtolower(implode(' ', [
                                    $jurisdiction['name'] ?? '',
                                    $jurisdiction['jurisdiction_type'] ?? '',
                                    $jurisdiction['reporting_code'] ?? '',
                                ]))).includes(jurisdictionFilter.toLowerCase())"
                            >
                                <td>
                                    <input type="hidden" name="tax_jurisdictions[{{ $jurisdictionIndex }}][id]" value="{{ $jurisdiction['id'] }}">
                                    <input
                                        class="form-control form-control-sm"
                                        required
                                        maxlength="64"
                                        name="tax_jurisdictions[{{ $jurisdictionIndex }}][name]"
                                        value="{{ $jurisdiction['name'] }}"
                                    >
                                </td>
                                <td>
                                    <input
                                        class="form-control form-control-sm font-monospace"
                                        inputmode="decimal"
                                        required
                                        name="tax_jurisdictions[{{ $jurisdictionIndex }}][rate]"
                                        value="{{ $jurisdiction['rate'] }}"
                                    >
                                </td>
                                <td>
                                    <select class="form-select form-select-sm" name="tax_jurisdictions[{{ $jurisdictionIndex }}][jurisdiction_type]">
                                        @foreach (ShopTaxCatalog::JURISDICTION_TYPES as $type)
                                            <option value="{{ $type }}" @selected(($jurisdiction['jurisdiction_type'] ?? 'other') === $type)>{{ str_replace('_', ' ', $type) }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input
                                        class="form-control form-control-sm"
                                        maxlength="64"
                                        name="tax_jurisdictions[{{ $jurisdictionIndex }}][reporting_code]"
                                        value="{{ $jurisdiction['reporting_code'] }}"
                                        placeholder="Optional"
                                    >
                                </td>
                                <td>
                                    <input type="hidden" name="tax_jurisdictions[{{ $jurisdictionIndex }}][is_active]" value="0">
                                    <input
                                        type="checkbox"
                                        class="form-check-input"
                                        name="tax_jurisdictions[{{ $jurisdictionIndex }}][is_active]"
                                        value="1"
                                        @checked($jurisdiction['is_active'] ?? true)
                                    >
                                </td>
                                <td class="text-end">
                                    <button
                                        type="submit"
                                        class="btn btn-ghost-secondary btn-sm"
                                        form="tax-jurisdiction-active-{{ $jurisdiction['id'] }}"
                                        title="{{ ($jurisdiction['is_active'] ?? true) ? 'Deactivate' : 'Reactivate' }}"
                                    >
                                        {{ ($jurisdiction['is_active'] ?? true) ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-secondary small">No jurisdictions yet. Add one, then attach it to tax group components.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer py-3">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tax-new-jurisdiction-name">New Jurisdiction</label>
                        <input id="tax-new-jurisdiction-name" form="tax-add-jurisdiction" class="form-control form-control-sm" name="name" maxlength="64" required placeholder="Name">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="tax-new-jurisdiction-rate">Rate %</label>
                        <input id="tax-new-jurisdiction-rate" form="tax-add-jurisdiction" class="form-control form-control-sm font-monospace" name="rate" inputmode="decimal" required placeholder="0.000">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="tax-new-jurisdiction-type">Type</label>
                        <select id="tax-new-jurisdiction-type" form="tax-add-jurisdiction" class="form-select form-select-sm" name="jurisdiction_type">
                            @foreach (ShopTaxCatalog::JURISDICTION_TYPES as $type)
                                <option value="{{ $type }}">{{ str_replace('_', ' ', $type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tax-new-jurisdiction-code">Reporting Code</label>
                        <input id="tax-new-jurisdiction-code" form="tax-add-jurisdiction" class="form-control form-control-sm" name="reporting_code" maxlength="64" placeholder="Optional">
                    </div>
                    <div class="col-12 col-md-2">
                        <button type="submit" class="btn btn-sm w-100" form="tax-add-jurisdiction" @disabled(! $canAddJurisdiction) data-tax-add-jurisdiction-button>Add</button>
                    </div>
                </div>
                <p class="form-hint mb-0 mt-2">Save Tax Rules applies jurisdiction edits. Referenced jurisdictions cannot be deleted — deactivate instead.</p>
            </div>
        </div>

        <div class="ops-financial-master-detail">
            <div class="ops-financial-master-detail__nav">
                <nav class="card sticky-lg-top" style="top: 1rem" aria-label="Tax Profiles" data-tax-profile-nav>
                    <div class="card-header py-2">
                        <div class="subheader">Tax Profiles</div>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($profiles as $profile)
                            <button
                                type="button"
                                class="list-group-item list-group-item-action ops-financial-master-detail__nav-item"
                                :class="{ 'active': selectedKey === @js($profile['key']) }"
                                @click="selectedKey = @js($profile['key'])"
                                data-tax-profile-tab="{{ $profile['key'] }}"
                            >
                                <span class="ops-financial-master-detail__nav-label">{{ $profile['name'] }}</span>
                                @if ($profile['is_default'])
                                    <span class="badge bg-secondary-lt">Default</span>
                                @endif
                                @unless ($profile['is_active'])
                                    <span class="badge bg-yellow-lt">Inactive</span>
                                @endunless
                            </button>
                        @endforeach
                    </div>
                    <div class="card-footer py-2">
                        <button
                            type="submit"
                            class="btn btn-sm w-100"
                            form="tax-add-profile"
                            @disabled(! $canAddProfile)
                            data-tax-add-profile-button
                        >
                            + Add Tax Profile
                        </button>
                    </div>
                </nav>
                <p class="small text-secondary mt-2 mb-0 d-lg-none">Select a profile above, then edit its components.</p>
            </div>

            <div class="ops-financial-master-detail__editor">
                @foreach ($profiles as $profileIndex => $profile)
                    <div
                        data-tax-profile-editor="{{ $profile['key'] }}"
                        x-show="selectedKey === @js($profile['key'])"
                        @if ($profile['key'] !== $selectedKey) x-cloak @endif
                    >
                        <input type="hidden" name="tax_profiles[{{ $profileIndex }}][key]" value="{{ $profile['key'] }}">
                        <input type="hidden" name="tax_profiles[{{ $profileIndex }}][is_active]" value="{{ $profile['is_active'] ? '1' : '0' }}">
                        <input type="hidden" name="tax_profiles[{{ $profileIndex }}][is_default]" value="{{ $profile['is_default'] ? '1' : '0' }}">

                        <div class="card card-sm">
                            <div class="card-header">
                                <div class="row g-2 align-items-center flex-fill">
                                    <div class="col">
                                        <label class="form-label visually-hidden" for="tax-profile-name-{{ $profile['key'] }}">Profile Name</label>
                                        <input
                                            id="tax-profile-name-{{ $profile['key'] }}"
                                            class="form-control fw-medium"
                                            name="tax_profiles[{{ $profileIndex }}][name]"
                                            value="{{ $profile['name'] }}"
                                            required
                                            maxlength="64"
                                        >
                                    </div>
                                    <div class="col-auto">
                                        <label class="form-check mb-0">
                                            <input
                                                type="radio"
                                                name="default_tax_profile_key"
                                                value="{{ $profile['key'] }}"
                                                @checked($profile['is_default'])
                                                class="form-check-input"
                                                onchange="this.form.querySelectorAll('[name^=\'tax_profiles\'][name$=\'[is_default]\']').forEach((el) => { el.value = '0'; }); this.form.querySelector('[name=\'tax_profiles[{{ $profileIndex }}][is_default]\']').value = '1';"
                                            >
                                            <span class="form-check-label">Default</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body vstack gap-3">
                                <div class="row g-2">
                                    <div class="col-6 col-md-2">
                                        <label class="form-label" for="tax-profile-state-{{ $profile['key'] }}">State</label>
                                        <input id="tax-profile-state-{{ $profile['key'] }}" class="form-control" maxlength="2" name="tax_profiles[{{ $profileIndex }}][state]" value="{{ $profile['state'] }}">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label" for="tax-profile-counties-{{ $profile['key'] }}">Counties</label>
                                        <input id="tax-profile-counties-{{ $profile['key'] }}" class="form-control" name="tax_profiles[{{ $profileIndex }}][counties]" value="{{ implode(', ', $profile['counties'] ?? []) }}" placeholder="Optional">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label" for="tax-profile-cities-{{ $profile['key'] }}">Cities</label>
                                        <input id="tax-profile-cities-{{ $profile['key'] }}" class="form-control" name="tax_profiles[{{ $profileIndex }}][cities]" value="{{ implode(', ', $profile['cities'] ?? []) }}" placeholder="Comma-separated">
                                    </div>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label" for="tax-profile-zips-{{ $profile['key'] }}">ZIP Codes</label>
                                        <input id="tax-profile-zips-{{ $profile['key'] }}" class="form-control" name="tax_profiles[{{ $profileIndex }}][zip_codes]" value="{{ implode(', ', $profile['zip_codes'] ?? []) }}" placeholder="Suggestive only">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="tax-profile-area-{{ $profile['key'] }}">Service Area Notes</label>
                                        <input id="tax-profile-area-{{ $profile['key'] }}" class="form-control" maxlength="255" name="tax_profiles[{{ $profileIndex }}][service_area_description]" value="{{ $profile['service_area_description'] }}" placeholder="Optional — not used for automatic rate selection">
                                    </div>
                                </div>

                                <fieldset>
                                    <legend class="form-label">Apply This Profile’s Tax To</legend>
                                    <div class="d-flex flex-wrap gap-4">
                                        <label class="form-check mb-0">
                                            <input type="hidden" name="tax_profiles[{{ $profileIndex }}][taxable_labor]" value="0">
                                            <input type="checkbox" class="form-check-input" name="tax_profiles[{{ $profileIndex }}][taxable_labor]" value="1" @checked($profile['taxable_labor'])>
                                            <span class="form-check-label">Tax Labor</span>
                                        </label>
                                        <label class="form-check mb-0">
                                            <input type="hidden" name="tax_profiles[{{ $profileIndex }}][taxable_parts]" value="0">
                                            <input type="checkbox" class="form-check-input" name="tax_profiles[{{ $profileIndex }}][taxable_parts]" value="1" @checked($profile['taxable_parts'])>
                                            <span class="form-check-label">Tax Parts</span>
                                        </label>
                                        <label class="form-check mb-0">
                                            <input type="hidden" name="tax_profiles[{{ $profileIndex }}][taxable_shop_fees]" value="0">
                                            <input type="checkbox" class="form-check-input" name="tax_profiles[{{ $profileIndex }}][taxable_shop_fees]" value="1" @checked($profile['taxable_shop_fees'])>
                                            <span class="form-check-label">Tax Shop Fees</span>
                                        </label>
                                    </div>
                                </fieldset>

                                <div>
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                        <div>
                                            <div class="subheader mb-0">Tax Components</div>
                                            <div class="small text-secondary">Combined rate: <strong>{{ ShopTaxCatalog::combinedRate($profile) }}%</strong></div>
                                        </div>
                                        <button
                                            type="submit"
                                            class="btn btn-sm"
                                            form="tax-add-component-{{ $profile['key'] }}"
                                            @disabled(count($profile['components']) >= ShopTaxCatalog::MAX_COMPONENTS_PER_PROFILE)
                                            data-tax-add-component-button
                                            data-tax-profile-key="{{ $profile['key'] }}"
                                        >
                                            + Add Component
                                        </button>
                                    </div>
                                    <div class="table-responsive border rounded">
                                        <table class="table table-vcenter table-sm mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Jurisdiction</th>
                                                    <th style="width: 7rem">Rate %</th>
                                                    <th style="width: 9rem">Type</th>
                                                    <th>Reporting Code</th>
                                                    <th class="w-1">Active</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($profile['components'] as $componentIndex => $component)
                                                    @php
                                                        $componentFieldPrefix = "tax_profiles[{$profileIndex}][components][{$componentIndex}]";
                                                        $selectedJurisdictionId = $component['jurisdiction_id'] ?? null;
                                                        if ($selectedJurisdictionId === null && in_array($component['id'] ?? '', $jurisdictionIds, true)) {
                                                            $selectedJurisdictionId = $component['id'];
                                                        }
                                                    @endphp
                                                    <tr>
                                                        <td>
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[id]" value="{{ $component['id'] }}">
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[sort_order]" value="{{ $componentIndex + 1 }}">
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[name]" value="{{ $component['name'] }}">
                                                            <select
                                                                class="form-select form-select-sm"
                                                                name="{{ $componentFieldPrefix }}[jurisdiction_id]"
                                                                data-component-field-prefix="{{ $componentFieldPrefix }}"
                                                                @change="applyJurisdictionToRow($event.target)"
                                                                @disabled($jurisdictions === [])
                                                            >
                                                                <option value="" @selected($selectedJurisdictionId === null || $selectedJurisdictionId === '')>Choose Jurisdiction</option>
                                                                @foreach ($jurisdictions as $jurisdictionOption)
                                                                    <option
                                                                        value="{{ $jurisdictionOption['id'] }}"
                                                                        @selected($selectedJurisdictionId === $jurisdictionOption['id'])
                                                                        @disabled(! ($jurisdictionOption['is_active'] ?? true))
                                                                    >
                                                                        {{ $jurisdictionOption['name'] }} ({{ $jurisdictionOption['rate'] }}%)
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </td>
                                                        <td>
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[rate]" value="{{ $component['rate'] }}">
                                                            <span class="font-monospace small" data-jurisdiction-rate-display>{{ $component['rate'] }}%</span>
                                                        </td>
                                                        <td>
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[jurisdiction_type]" value="{{ $component['jurisdiction_type'] ?? 'other' }}">
                                                            <span class="small text-secondary">{{ str_replace('_', ' ', $component['jurisdiction_type'] ?? 'other') }}</span>
                                                        </td>
                                                        <td>
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[reporting_code]" value="{{ $component['reporting_code'] }}">
                                                            <span class="small text-secondary">{{ $component['reporting_code'] ?: '—' }}</span>
                                                        </td>
                                                        <td>
                                                            <input type="hidden" name="{{ $componentFieldPrefix }}[is_active]" value="0">
                                                            <input type="checkbox" class="form-check-input" name="{{ $componentFieldPrefix }}[is_active]" value="1" @checked($component['is_active']) title="Active components count toward the combined rate">
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="form-hint mb-0 mt-2">
                                        Component IDs stay stable. Uncheck Active to deactivate a component without deleting it so historical references remain meaningful.
                                    </p>
                                </div>

                                @unless ($profile['is_default'])
                                    <div class="d-flex flex-wrap gap-2">
                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-ghost-secondary"
                                            form="tax-profile-active-{{ $profile['key'] }}"
                                            data-tax-profile-active-button
                                            data-tax-profile-key="{{ $profile['key'] }}"
                                        >
                                            {{ $profile['is_active'] ? 'Deactivate profile' : 'Reactivate profile' }}
                                        </button>
                                    </div>
                                @endunless
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="border rounded px-3 py-2 mt-3 small text-secondary" data-settings-tax-saved>
        Saved projection for new ROs:
        {{ $settings->tax_enabled ? ShopTaxCatalog::combinedRate($defaultProfile).'% '.$defaultProfile['name'] : 'Tax disabled' }}
        · presentation {{ $settings->taxDocumentPresentation() }}
        · {{ $defaultProfile['taxable_labor'] ? 'labor taxable' : 'labor not taxable' }}
        · {{ $defaultProfile['taxable_parts'] ? 'parts taxable' : 'parts not taxable' }}
        · {{ $defaultProfile['taxable_shop_fees'] ? 'shop fees taxable' : 'shop fees not taxable' }}.
    </div>

    @error('tax_profiles')
        <div class="alert alert-danger mt-3" role="alert">{{ $message }}</div>
    @enderror
    @error('tax_jurisdictions')
        <div class="alert alert-danger mt-3" role="alert">{{ $message }}</div>
    @enderror
    @error('default_tax_rate')
        <div class="invalid-feedback d-block" id="settings-tax-rate-error">{{ $message }}</div>
    @enderror

    <div class="d-flex justify-content-end border-top pt-3 mt-3">
        <button type="submit" class="btn btn-primary">Save Tax Rules</button>
    </div>
</form>

{{-- Sibling forms (not nested): HTML forbids forms inside forms; buttons use the form= attribute. --}}
<form
    id="tax-add-profile"
    method="POST"
    action="{{ route('operations.settings.shop.tax.profiles.store') }}"
    class="d-none"
    data-tax-add-profile
>
    @csrf
</form>
<form
    id="tax-add-jurisdiction"
    method="POST"
    action="{{ route('operations.settings.shop.tax.jurisdictions.store') }}"
    class="d-none"
    data-tax-add-jurisdiction
>
    @csrf
</form>
@foreach ($jurisdictions as $jurisdiction)
    <form
        id="tax-jurisdiction-delete-{{ $jurisdiction['id'] }}"
        method="POST"
        action="{{ route('operations.settings.shop.tax.jurisdictions.destroy', $jurisdiction['id']) }}"
        class="d-none"
        data-tax-jurisdiction-delete
    >
        @csrf
        @method('DELETE')
    </form>
    <form
        id="tax-jurisdiction-active-{{ $jurisdiction['id'] }}"
        method="POST"
        action="{{ route('operations.settings.shop.tax.jurisdictions.active', $jurisdiction['id']) }}"
        class="d-none"
        data-tax-jurisdiction-active
    >
        @csrf
        @method('PATCH')
        <input type="hidden" name="is_active" value="{{ ($jurisdiction['is_active'] ?? true) ? '0' : '1' }}">
    </form>
@endforeach
@foreach ($profiles as $profile)
    <form
        id="tax-add-component-{{ $profile['key'] }}"
        method="POST"
        action="{{ route('operations.settings.shop.tax.components.store', $profile['key']) }}"
        class="d-none"
        data-tax-add-component
        data-tax-profile-key="{{ $profile['key'] }}"
    >
        @csrf
    </form>
    @unless ($profile['is_default'])
        <form
            id="tax-profile-active-{{ $profile['key'] }}"
            method="POST"
            action="{{ route('operations.settings.shop.tax.profiles.active', $profile['key']) }}"
            class="d-none"
            data-tax-profile-active
            data-tax-profile-key="{{ $profile['key'] }}"
        >
            @csrf
            @method('PATCH')
            <input type="hidden" name="is_active" value="{{ $profile['is_active'] ? '0' : '1' }}">
        </form>
    @endunless
@endforeach
