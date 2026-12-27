@php
    $partsPricingMatrices = collect($settings->partsMatrices())->map(fn (array $matrix): array => [
        'key' => $matrix['key'],
        'name' => $matrix['name'],
        'pricing_method' => $matrix['pricing_method'] ?? 'matrix',
        'pricing_revision' => $matrix['pricing_revision'] ?? 1,
        'target_gross_margin' => $matrix['target_gross_margin'] ?? '45.00',
        'progressive_points' => $matrix['progressive_points'] ?? \App\Ark\Operations\PartsPricing\PartsPricingPresets::find('lugsnplugs-recommended')['points'],
        'gross_profit_adjustment' => $matrix['gross_profit_adjustment'] ?? '100.00',
        'is_default' => (bool) ($matrix['is_default'] ?? false),
        'rows' => $matrix['rows'] ?? [],
    ])->values();
    $partsPricingDefaultMatrix = $settings->defaultPartsMatrix();
    $partsPricingDraft = $settings->parts_pricing_draft;
    $partsPricingPresets = \App\Ark\Operations\PartsPricing\PartsPricingPresets::catalog($partsPricingDefaultMatrix);
    $partsCategoryPolicies = $settings->categoryPolicies();
    $partsCategoryDraft = $settings->categoryPolicyDraft();
    $partsCategoryDraftSaved = is_array($settings->parts_category_pricing_draft);
    $partsPricingActiveMethod = $partsPricingDefaultMatrix['pricing_method'] ?? 'matrix';
    $partsPricingLearnMore = route('operations.learn.show', ['role' => 'admin', 'article' => 'parts-pricing']);
@endphp

<style>
    .ark-parts-pricing-status {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0;
        border: 1px solid var(--tblr-border-color);
        border-radius: .5rem;
        background: var(--tblr-bg-surface, #fff);
        margin-bottom: 1rem;
    }
    .ark-parts-pricing-status__cell {
        padding: .85rem 1rem;
        min-width: 0;
    }
    .ark-parts-pricing-status__cell + .ark-parts-pricing-status__cell {
        border-left: 1px solid var(--tblr-border-color);
    }
    .ark-parts-pricing-status__label {
        font-size: .7rem;
        font-weight: 650;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: var(--tblr-secondary);
    }
    .ark-parts-pricing-dot {
        display: inline-block;
        width: .55rem;
        height: .55rem;
        border-radius: 50%;
        background: #2fb344;
        margin-right: .35rem;
    }
    .ark-parts-pricing-dot.is-draft { background: #f59f00; }
    .ark-parts-pricing-dot.is-unsaved { background: #d63939; }
    .ark-parts-pricing-groupbar {
        display: flex;
        flex-wrap: wrap;
        gap: .75rem 1rem;
        align-items: flex-end;
        margin-bottom: 1rem;
    }
    .ark-parts-pricing-groupbar .form-select { min-width: 12rem; }
    .ark-parts-pricing-config {
        display: grid;
        grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
        gap: 1rem;
        align-items: start;
    }
    .ark-parts-pricing-surface {
        border: 1px solid var(--tblr-border-color);
        border-radius: .5rem;
        background: var(--tblr-bg-surface, #fff);
        padding: 1rem 1.1rem;
        min-width: 0;
    }
    .ark-parts-pricing-kpis {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .75rem;
        background: var(--tblr-bg-surface-secondary, #f6f8fb);
        border-radius: .4rem;
        padding: .85rem;
        margin: .75rem 0;
    }
    .ark-parts-pricing-kpis strong {
        display: block;
        font-size: 1.55rem;
        letter-spacing: -.03em;
        line-height: 1.2;
    }
    .ark-parts-pricing-footer {
        position: sticky;
        bottom: 0;
        z-index: 4;
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: .75rem;
        align-items: center;
        margin-top: 1rem;
        padding: .75rem 1rem;
        border: 1px solid var(--tblr-border-color);
        border-radius: .5rem;
        background: color-mix(in srgb, var(--tblr-bg-surface, #fff) 94%, transparent);
    }
    .ark-parts-pricing-chart {
        width: 100%;
        height: auto;
        max-height: 16.5rem;
        color: var(--tblr-primary, #206bc4);
    }
    @media (max-width: 1199.98px) {
        .ark-parts-pricing-status,
        .ark-parts-pricing-config,
        .ark-parts-pricing-kpis {
            grid-template-columns: 1fr;
        }
        .ark-parts-pricing-status__cell + .ark-parts-pricing-status__cell {
            border-left: 0;
            border-top: 1px solid var(--tblr-border-color);
        }
    }
    .ark-parts-pricing-chart text {
        fill: var(--tblr-secondary);
        font-size: 12px;
    }
    .ark-parts-pricing-calculated {
        background: var(--tblr-bg-surface-secondary, #f6f8fb);
        color: var(--tblr-secondary);
        border-radius: 0.25rem;
        padding: 0.25rem 0.4rem;
        display: inline-block;
        min-width: 4.5rem;
    }
    .ark-parts-pricing-adjustment-example {
        max-width: 28rem;
    }
    .ark-parts-pricing-adjustment-example table {
        margin-bottom: 0.35rem;
    }
    .ark-parts-pricing-adjustment-example th,
    .ark-parts-pricing-adjustment-example td {
        padding: 0.2rem 0.45rem;
        white-space: nowrap;
    }
    .ark-parts-pricing-adjustment-help .ark-help-tip__content {
        max-width: 20rem;
    }
    .ark-parts-pricing-adjustment-help .ark-help-tip__content ul {
        margin: 0.4rem 0;
        padding-left: 1.1rem;
    }
    .ark-parts-pricing-rules-detail .table-responsive {
        max-width: 100%;
    }
    .ark-parts-pricing-rules-detail .form-control-sm {
        min-width: 4.75rem;
    }
    .ark-parts-pricing-rules-detail {
        min-width: 0;
    }
    .ark-parts-category-drawer {
        position: fixed;
        inset: 0;
        z-index: 1050;
    }
    .ark-parts-category-drawer__backdrop {
        position: absolute;
        inset: 0;
        background: rgb(15 23 42 / 0.35);
    }
    .ark-parts-category-drawer__panel {
        position: absolute;
        top: 0;
        right: 0;
        height: 100%;
        width: min(36rem, 100%);
        background: var(--tblr-bg-surface, #fff);
        box-shadow: -8px 0 24px rgb(15 23 42 / 0.16);
        display: flex;
        flex-direction: column;
    }
    .ark-parts-category-drawer__body {
        overflow: auto;
        padding: 1rem;
        flex: 1 1 auto;
    }
    @media (max-width: 767.98px) {
        .ark-parts-category-drawer__panel {
            width: 100%;
        }
    }
    .ark-parts-pricing-chart .axis {
        stroke: var(--tblr-border-color);
        stroke-width: 1;
    }
    .ark-parts-pricing-chart .baseline {
        fill: none;
        stroke: var(--tblr-secondary);
        stroke-width: 2;
        stroke-dasharray: 4 3;
    }
    .ark-parts-pricing-chart .active {
        fill: none;
        stroke: #6c757d;
        stroke-width: 2;
        stroke-dasharray: 2 3;
    }
    .ark-parts-pricing-chart .adjusted {
        fill: none;
        stroke: currentColor;
        stroke-width: 2.5;
    }
    .ark-parts-pricing-legend {
        display: inline-block;
        width: 1.25rem;
        height: 0;
        border-top: 2px solid currentColor;
        margin-right: 0.35rem;
        vertical-align: middle;
    }
    .ark-parts-pricing-legend.baseline {
        border-top-style: dashed;
        color: var(--tblr-secondary);
    }
    .ark-parts-pricing-legend.active {
        border-top-style: dotted;
        color: var(--tblr-secondary);
    }
    [data-parts-pricing-method="progressive"] [data-parts-matrix-brackets],
    [data-parts-pricing-method="progressive"] [data-parts-matrix-bracket-actions],
    [data-parts-pricing-method="progressive"] [data-parts-matrix-mobile-hint],
    [data-parts-pricing-method="target_gross_margin"] [data-parts-matrix-brackets],
    [data-parts-pricing-method="target_gross_margin"] [data-parts-matrix-bracket-actions],
    [data-parts-pricing-method="target_gross_margin"] [data-parts-matrix-mobile-hint] {
        display: none;
    }
    [data-parts-pricing-method="progressive"] [data-parts-matrix-editor] .card,
    [data-parts-pricing-method="target_gross_margin"] [data-parts-matrix-editor] .card {
        min-height: 0;
    }
</style>

<div
    class="mb-4"
    data-settings-parts-pricing
    x-data="partsPricingPanel(@js($partsPricingMatrices), @js($partsPricingDraft), @js($partsPricingPresets), @js($partsCategoryPolicies), @js($partsCategoryDraft), @js($partsCategoryDraftSaved), @js([
        'defaultKey' => $partsPricingDefaultMatrix['key'] ?? 'aft-parts',
        'defaultName' => $partsPricingDefaultMatrix['name'] ?? 'Parts',
        'activeMethod' => $partsPricingActiveMethod,
    ]))"
    :data-parts-pricing-method="method"
>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <p class="small text-secondary mb-0">Configure the selected group, then save a draft. Active prices stay unchanged until activation.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="small text-secondary" x-text="statusText" role="status"></div>
            <a href="{{ $partsPricingLearnMore }}" class="btn btn-sm btn-outline-secondary">Pricing Guide</a>
        </div>
    </div>

    <div class="ark-parts-pricing-status" role="status">
        <div class="ark-parts-pricing-status__cell">
            <div class="ark-parts-pricing-status__label"><span class="ark-parts-pricing-dot" aria-hidden="true"></span>Active Pricing · <span x-text="strategy.defaultName || 'Parts'"></span></div>
            <strong x-text="activeStrategyLabel()"></strong>
            <div class="small text-secondary">Used on new part lines today</div>
        </div>
        <div class="ark-parts-pricing-status__cell">
            <div class="ark-parts-pricing-status__label"><span class="ark-parts-pricing-dot" :class="hasUnsavedEdits() ? 'is-unsaved' : 'is-draft'" aria-hidden="true"></span><span x-text="hasUnsavedEdits() ? 'Unsaved Changes' : 'Saved Draft'"></span> · <span x-text="strategy.defaultName || 'Parts'"></span></div>
            <strong x-text="draftStrategyLabel()"></strong>
            <div class="small text-secondary" x-text="hasUnsavedEdits() ? 'Unsaved edits are not stored until Save Draft.' : 'Drafts do not change live prices.'"></div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist" aria-label="Parts Pricing">
        @foreach ([
            'rules' => 'Pricing Rules',
            'categories' => 'Categories',
            'compare' => 'Compare',
            'review' => 'Review & Activate',
        ] as $partsTabKey => $partsTabLabel)
            <li class="nav-item" role="presentation">
                <button
                    type="button"
                    class="nav-link"
                    role="tab"
                    id="parts-pricing-tab-{{ $partsTabKey }}"
                    aria-controls="parts-pricing-panel-{{ $partsTabKey }}"
                    :class="{ 'active': pricingTab === @js($partsTabKey) }"
                    :aria-selected="(pricingTab === @js($partsTabKey)).toString()"
                    @click="setPricingTab(@js($partsTabKey))"
                >{{ $partsTabLabel }}</button>
            </li>
        @endforeach
    </ul>

    <details class="mb-3">
        <summary class="fw-medium">How Parts Pricing Works</summary>
        <div class="small mt-2">
            <p class="mb-2">A part that costs $100 and sells for $150 has $50 gross profit. Markup is 50% because $50 ÷ $100. Gross margin is 33.33% because $50 ÷ $150. Those percentages differ because markup uses cost and margin uses selling price.</p>
            <p class="mb-2"><strong>Parts Matrix</strong> is the traditional bracket method. Choose it when the shop already prices by cost bands. <strong>Target Gross Margin</strong> aims for one margin on every part. A $100 part at 40% margin sells for $166.67. <strong>Progressive Pricing</strong> follows reference selling prices so nearby costs do not jump at a bracket edge.</p>
            <p class="mb-2">A gross profit adjustment changes only the profit dollars from the selected curve. 100% keeps the original gross profit. 110% increases gross profit by 10%. 90% reduces gross profit by 10%. This percentage is neither markup nor gross margin.</p>
            <p class="mb-2">Use Categories for commodity exceptions such as a 50% battery markup. Compare one part immediately, then run a historical simulation if the shop has closed work. Historical results replay past jobs. They are not a forecast.</p>
            <p class="mb-0">Save Draft keeps a proposal. Activate Pricing changes new work only. Existing repair orders, manual selling-price overrides, and restricted billing channels keep their stored prices. <a href="{{ $partsPricingLearnMore }}">Learn more</a></p>
        </div>
    </details>

    <div class="alert alert-danger mt-3" role="alert" x-show="errors.length" x-cloak>
        <template x-for="error in errors" :key="error">
            <div x-text="error"></div>
        </template>
    </div>

    @foreach ($partsPricingMatrices as $matrix)
        <form id="delete-parts-matrix-{{ $matrix['key'] }}" method="POST" action="{{ route('operations.settings.shop.parts-matrices.destroy', $matrix['key']) }}" class="d-none">
            @csrf
            @method('DELETE')
        </form>
    @endforeach

    <section id="parts-pricing-panel-rules" role="tabpanel" aria-labelledby="parts-pricing-tab-rules" x-show="pricingTab === 'rules'" data-parts-pricing-rules>
        <div class="ark-parts-pricing-rules-detail">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div>
                    <h3 class="h3 mb-1">Configure Pricing Rules</h3>
                    <p class="text-secondary small mb-0">Choose the pricing group, then configure its draft method. Only the controls for that method are shown.</p>
                </div>
            </div>

            <div class="ark-parts-pricing-groupbar">
                <div>
                    <label class="form-label" for="parts-pricing-group">
                        Pricing Group
                        <x-operations.question-help label="Pricing Groups" text="A pricing group prices parts assigned to it. Select a group to edit that group’s draft. Dedicated category rules can replace the assigned group for matching parts." :learn-more="$partsPricingLearnMore" />
                    </label>
                    <select
                        id="parts-pricing-group"
                        class="form-select"
                        x-init="$nextTick(() => { $el.value = matrixKey })"
                        x-effect="$el.value = matrixKey"
                        @change="selectGroup($event.target.value); $event.target.value = matrixKey"
                    >
                        <template x-for="matrix in matrices" :key="matrix.key">
                            <option :value="matrix.key" :selected="matrix.key === matrixKey" x-text="matrix.name + (matrix.key === strategy.defaultKey ? ' (Default)' : '')"></option>
                        </template>
                    </select>
                </div>
                <button type="button" class="btn btn-outline-secondary" @click="openManageGroups()">Manage Groups</button>
                <div class="ms-lg-auto small text-secondary">
                    Selected group: <strong x-text="currentMatrix()?.name || 'Pricing group'"></strong><br>
                    Active: <strong x-text="methodLabel(currentMatrix()?.pricing_method || 'matrix')"></strong>
                    · Draft: <strong x-text="selectedGroupDraftLabel()"></strong>
                </div>
            </div>

            <div class="ark-parts-pricing-config mb-3">
                <div class="ark-parts-pricing-surface">
                    <div class="mb-3">
                        <label class="form-label" for="parts-pricing-method">
                            Pricing Method
                            <x-operations.question-help label="Pricing Methods" text="Parts Matrix uses cost brackets. Target Gross Margin aims for one margin. Progressive Pricing follows reference selling prices. A $100 part sold for $150 has 50% markup and 33.33% margin." :learn-more="$partsPricingLearnMore" />
                        </label>
                        <select id="parts-pricing-method" class="form-select" x-model="method" @change="queuePreview()">
                            <option value="matrix">Parts Matrix</option>
                            <option value="target_gross_margin">Target Gross Margin</option>
                            <option value="progressive">Progressive Pricing</option>
                        </select>
                        <div class="form-hint d-block" x-text="methodDescription()"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="parts-pricing-preset">
                            Preset
                            <x-operations.question-help label="Pricing Presets" text="A preset is an editable starting point for the selected pricing method and group. Loading it changes only this draft. Save Draft to keep the proposal. It does not activate pricing or change other categories." :learn-more="$partsPricingLearnMore" />
                        </label>
                        <div class="input-group">
                            <select id="parts-pricing-preset" class="form-select" x-model="presetKey">
                                <option value="">Select a Preset</option>
                                <template x-for="preset in groupPresets()" :key="preset.key">
                                    <option :value="preset.key" x-text="preset.name"></option>
                                </template>
                            </select>
                            <button type="button" class="btn btn-outline-secondary" @click="loadPreset()">Load</button>
                        </div>
                        <div class="form-hint" x-show="selectedGroupPreset()" x-cloak>
                            <div class="fw-medium" x-text="selectedGroupPreset()?.name"></div>
                            <div x-text="selectedGroupPreset()?.description"></div>
                            <div x-text="(selectedGroupPreset()?.category_label || currentMatrix()?.name || 'Pricing group') + ' · ' + methodLabel(selectedGroupPreset()?.method)"></div>
                            <div x-text="selectedGroupPreset()?.replaces_label"></div>
                            <div x-text="presetExampleLabel(selectedGroupPreset())"></div>
                        </div>
                    </div>

                    <div x-show="method === 'matrix'" x-cloak>
                        <div class="alert alert-info py-2 small mb-0">Edit the draft brackets below. Active brackets stay unchanged until activation.</div>
                    </div>

                    <div x-show="method === 'target_gross_margin'" x-cloak>
                        <label class="form-label" for="parts-pricing-target-margin">
                            Target Gross Margin
                            <x-operations.question-help label="Target Gross Margin" text="Selling price = acquisition cost ÷ (1 − margin). A $100 part at 40% margin sells for $166.67. Margin is not markup." :learn-more="$partsPricingLearnMore" />
                        </label>
                        <div class="input-group" style="max-width: 12rem;">
                            <input id="parts-pricing-target-margin" class="form-control" inputmode="decimal" x-model="targetMargin" @input="queuePreview()">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>

                    <div x-show="method === 'progressive'" x-cloak>
                        <label class="form-label" for="parts-pricing-adjustment">
                            Gross Profit Adjustment
                            <x-operations.question-help class="ark-parts-pricing-adjustment-help" label="Gross Profit Adjustment" :learn-more="$partsPricingLearnMore">
                                Adjust how much gross profit you earn from your selected pricing curve without changing its reference points.
                                <ul>
                                    <li>100% — Keep the original gross profit.</li>
                                    <li>110% — Increase gross profit by 10%.</li>
                                    <li>90% — Reduce gross profit by 10%.</li>
                                </ul>
                                Only the profit dollars change, not your acquisition cost. This percentage is neither markup nor gross margin.
                            </x-operations.question-help>
                        </label>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <div class="input-group" style="max-width: 10rem;">
                                <input id="parts-pricing-adjustment" class="form-control" inputmode="decimal" x-model="adjustment" @input="refreshAdjustmentPreview()">
                                <span class="input-group-text">%</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" x-show="adjustmentDiffersFromHundred()" x-cloak @click="resetAdjustment()">Reset to 100%</button>
                        </div>
                        <p class="form-hint mb-0 mt-2">Adjust profit dollars without editing the reference points. This is not markup or gross margin.</p>
                    </div>
                </div>

                <div class="ark-parts-pricing-surface">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="fw-medium">
                            Live Price Preview
                            <x-operations.question-help label="Live Price Preview" text="Uses the selected pricing group and the current draft. Category-specific policies are shown under Categories." :learn-more="$partsPricingLearnMore" />
                        </div>
                        <label class="d-flex align-items-center gap-2 mb-0 small" for="parts-pricing-rules-cost">
                            Cost ($)
                            <input id="parts-pricing-rules-cost" class="form-control form-control-sm" style="width: 6.5rem;" inputmode="decimal" x-model="previewCost" @input="queuePreview(); queuePartPreview()">
                        </label>
                    </div>
                    <div class="ark-parts-pricing-kpis">
                        <div>
                            <div class="small text-secondary">Active Selling Price</div>
                            <strong x-text="money(partPreview?.current?.suggested_price_cents)"></strong>
                        </div>
                        <div>
                            <div class="small text-secondary">Draft Selling Price</div>
                            <strong x-text="money(preview?.suggested_price_cents)"></strong>
                            <div class="small" x-text="previewDeltaLabel()"></div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-2">
                            <thead>
                                <tr>
                                    <th>Per Part</th>
                                    <th class="text-end">Active</th>
                                    <th class="text-end">Draft</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <th scope="row">Acquisition Cost</th>
                                    <td class="text-end" x-text="moneyFromDollars(previewCost)"></td>
                                    <td class="text-end" x-text="moneyFromDollars(previewCost)"></td>
                                </tr>
                                <tr>
                                    <th scope="row">Gross Profit</th>
                                    <td class="text-end" x-text="money(partPreview?.current?.gross_profit_cents)"></td>
                                    <td class="text-end" x-text="money(preview?.gross_profit_cents)"></td>
                                </tr>
                                <tr>
                                    <th scope="row">Gross Margin</th>
                                    <td class="text-end" x-text="percent(partPreview?.current?.margin_percentage)"></td>
                                    <td class="text-end" x-text="percent(preview?.margin_percentage)"></td>
                                </tr>
                                <tr>
                                    <th scope="row">Markup</th>
                                    <td class="text-end" x-text="percent(partPreview?.current?.markup_percentage)"></td>
                                    <td class="text-end" x-text="percent(preview?.markup_percentage)"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="ark-parts-pricing-adjustment-example" x-show="method === 'progressive' && adjustmentExample" x-cloak>
                        <div class="table-responsive">
                            <table class="table table-sm table-borderless mb-1">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th class="text-end">Original</th>
                                        <th class="text-end">Adjusted</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row">Selling Price</th>
                                        <td class="text-end" x-text="money(adjustmentExample?.original?.suggested_price_cents)"></td>
                                        <td class="text-end" x-text="money(adjustmentExample?.adjusted?.suggested_price_cents)"></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Gross Profit</th>
                                        <td class="text-end" x-text="money(adjustmentExample?.original?.gross_profit_cents)"></td>
                                        <td class="text-end" x-text="money(adjustmentExample?.adjusted?.gross_profit_cents)"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="form-hint" x-text="adjustmentExampleSummary()"></div>
                    </div>
                    <div class="small text-secondary">Stored repair-order prices are not changed.</div>
                </div>
            </div>

            <div class="ark-parts-pricing-surface mb-3" x-show="curve.length" x-cloak>
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="fw-medium">Pricing Curve</div>
                        <div class="small text-secondary">Active versus draft for <span x-text="currentMatrix()?.name || 'the selected group'"></span></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <select id="parts-pricing-chart-view" class="form-select form-select-sm w-auto" x-model="chartView" @change="queuePreview(); $nextTick(() => renderChartPoints())" aria-label="Chart View">
                            <option value="sell">Selling Price by Acquisition Cost</option>
                            <option value="margin">Gross Margin by Acquisition Cost</option>
                            <option value="markup">Markup by Acquisition Cost</option>
                        </select>
                        <select id="parts-pricing-chart-range" class="form-select form-select-sm w-auto" x-model="chartRange" @change="queuePreview()" aria-label="Cost Range">
                            <option value="inexpensive">Inexpensive Parts</option>
                            <option value="replacement">General Replacement Parts</option>
                            <option value="expensive">Expensive Assemblies</option>
                            <option value="all">All Sampled Costs</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-3 small text-secondary mb-1">
                    <span x-show="method === 'progressive'"><span class="ark-parts-pricing-legend baseline"></span> Baseline</span>
                    <span><span class="ark-parts-pricing-legend adjusted"></span> Draft</span>
                    <span x-show="activeCurve.length"><span class="ark-parts-pricing-legend active"></span> Active</span>
                </div>
                <svg class="ark-parts-pricing-chart" viewBox="0 0 640 250" role="img" :aria-label="'Pricing Chart for ' + (currentMatrix()?.name || 'The Selected Group')">
                    <line class="axis" x1="78" y1="16" x2="78" y2="196"></line>
                    <line class="axis" x1="78" y1="196" x2="612" y2="196"></line>
                    <text x="72" y="20" text-anchor="end" x-text="chartMaxValueLabel()"></text>
                    <text x="72" y="108" text-anchor="end" x-text="chartMidValueLabel()"></text>
                    <text x="72" y="196" text-anchor="end" x-text="chartMinValueLabel()"></text>
                    <text x="78" y="216" x-text="chartMinCostLabel()"></text>
                    <text x="345" y="216" text-anchor="middle" x-text="chartMidCostLabel()"></text>
                    <text x="612" y="216" text-anchor="end" x-text="chartMaxCostLabel()"></text>
                    <text x="300" y="240">Acquisition Cost</text>
                    <text transform="translate(14 150) rotate(-90)" x-text="chartViewLabel()"></text>
                    <polyline class="baseline" :points="baselinePolyline"></polyline>
                    <polyline class="adjusted" :points="adjustedPolyline"></polyline>
                    <polyline class="active" :points="activePolyline"></polyline>
                    <g x-ref="chartPoints"></g>
                </svg>
                <div class="small mt-2" x-show="inspectedPoint" x-cloak>
                    Acquisition Cost <strong x-text="money(inspectedPoint?.cost_cents)"></strong>
                    · Selling price <strong x-text="money(inspectedPoint?.sell_cents)"></strong>
                    · Gross profit <strong x-text="money(inspectedPoint?.gross_profit_cents)"></strong>
                    · Markup <strong x-text="percent(inspectedPoint?.markup)"></strong>
                    · Gross margin <strong x-text="percent(inspectedPoint?.margin)"></strong>
                </div>
            </div>

            <details class="ark-parts-pricing-surface mb-3" x-show="method === 'matrix'" x-cloak open>
                <summary class="fw-medium">Draft Cost Brackets</summary>
                <p class="small text-secondary mt-2">Markup is what you set. Margin is calculated from that markup. These brackets stay unpublished until activation.</p>
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="addDraftRow()">Add Bracket</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>From Cost</th>
                                <th>To Cost</th>
                                <th>Markup</th>
                                <th>Gross Margin</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, index) in draftRows" :key="'draft-row-' + index">
                                <tr>
                                    <td><input class="form-control form-control-sm" inputmode="decimal" x-model="row.min_cost" @input="queuePreview()" :aria-label="'Bracket Start ' + (index + 1)"></td>
                                    <td><input class="form-control form-control-sm" inputmode="decimal" x-model="row.max_cost" @input="queuePreview()" :aria-label="'Bracket End ' + (index + 1)"></td>
                                    <td><input class="form-control form-control-sm" inputmode="decimal" x-model="row.markup_percentage" @input="queuePreview()" :aria-label="'Bracket Markup ' + (index + 1)"></td>
                                    <td><span class="ark-parts-pricing-calculated" x-text="bracketMargin(row)"></span></td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="removeDraftRow(index)" :disabled="draftRows.length <= 1">Remove</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </details>

            <details class="ark-parts-pricing-surface mb-3" x-show="method === 'progressive'" x-cloak open>
                <summary class="fw-medium">Reference Points</summary>
                <p class="small text-secondary mt-2">
                    Reference points are example selling prices at selected costs. ARK interpolates between them. They are not brackets.
                    <x-operations.question-help label="Progressive Pricing" text="ARK interpolates selling price between reference points. Costs above the last point continue that point’s selling-price-to-cost ratio." :learn-more="$partsPricingLearnMore" />
                </p>
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="addPoint()">Add Reference Point</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>Acquisition Cost <x-operations.question-help label="Acquisition Cost" text="What the shop paid for the part. A $100 acquisition cost is the starting point for profit, markup, and margin." /></th>
                                <th>Baseline Sell <x-operations.question-help label="Baseline Selling Price" text="Each row is a reference selling price at that acquisition cost. A $50 cost selling for $90 and a $100 cost selling for $150 means a $75 part is priced halfway between those selling prices before any gross profit adjustment. These cells are editable." /></th>
                                <th>Adjusted Sell <x-operations.question-help label="Adjusted Selling Price" text="Calculated selling price after the gross profit adjustment. This is not typed in." /></th>
                                <th>Gross Profit <x-operations.question-help label="Gross Profit Dollars" text="Adjusted selling price minus acquisition cost. These figures use the adjusted price." /></th>
                                <th>Gross Margin <x-operations.question-help label="Gross Margin Percentage" text="Gross profit divided by selling price. These figures use the adjusted price." /></th>
                                <th>Markup <x-operations.question-help label="Markup Percentage" text="Gross profit divided by acquisition cost. These figures use the adjusted price." /></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(point, index) in points" :key="index">
                                <tr>
                                    <td><input class="form-control form-control-sm" inputmode="decimal" x-model="point.cost" @input="queuePreview()" :aria-label="'Acquisition Cost ' + (index + 1)"></td>
                                    <td><input class="form-control form-control-sm" inputmode="decimal" x-model="point.sell" @input="queuePreview()" :aria-label="'Baseline Selling Price ' + (index + 1)"></td>
                                    <td><span class="ark-parts-pricing-calculated" x-text="adjustedSell(point, index)"></span></td>
                                    <td><span class="ark-parts-pricing-calculated" x-text="adjustedProfit(point, index)"></span></td>
                                    <td><span class="ark-parts-pricing-calculated" x-text="adjustedMargin(point, index)"></span></td>
                                    <td><span class="ark-parts-pricing-calculated" x-text="adjustedMarkup(point, index)"></span></td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="removePoint(index)" :disabled="points.length <= 2">Remove</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p class="small text-secondary mt-1 mb-0">Gross profit, margin, and markup above use the adjusted selling price.</p>
            </details>

            <div class="ark-parts-pricing-footer">
                <span class="small text-secondary" x-text="draftStatusLabel()"></span>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" @click="saveDraft()">Save Draft</button>
                    <button type="button" class="btn btn-primary" @click="setPricingTab('review')">Review & Activate</button>
                </div>
            </div>
        </div>
    </section>

    <div class="ark-parts-category-drawer" x-show="manageGroupsOpen" x-cloak @keydown.escape.window="manageGroupsOpen = false">
        <div class="ark-parts-category-drawer__backdrop" @click="manageGroupsOpen = false"></div>
        <div class="ark-parts-category-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="parts-manage-groups-title">
            <div class="d-flex justify-content-between align-items-center border-bottom p-3">
                <h2 class="h3 mb-0" id="parts-manage-groups-title">Manage Pricing Groups</h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="manageGroupsOpen = false">Close</button>
            </div>
            <div class="ark-parts-category-drawer__body">
                <p class="small text-secondary">Rename groups, choose the default, or delete a group that is not the default. Edit prices in Pricing Rules. Group names and the default do not change live bracket prices by themselves.</p>
                <template x-for="matrix in matrices" :key="'manage-' + matrix.key">
                    <div class="border rounded p-3 mb-2">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <strong x-text="matrix.name"></strong>
                            <span class="badge bg-secondary-lt" x-show="matrix.key === strategy.defaultKey" x-cloak>Default</span>
                        </div>
                        <label class="form-label" :for="'parts-group-name-' + matrix.key">Group Name</label>
                        <input class="form-control mb-2" maxlength="64" :id="'parts-group-name-' + matrix.key" x-model="matrix.name">
                        <p class="small mb-2">
                            Active: <span x-text="methodLabel(matrix.pricing_method || 'matrix')"></span>
                            · Draft: <span x-text="groupDraftMethodLabel(matrix)"></span>
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="makeDefaultGroup(matrix.key)" :disabled="matrix.key === strategy.defaultKey">Make Default</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" x-show="canDeleteGroup(matrix)" x-cloak @click="openGroupDelete(matrix)">Delete Group…</button>
                        </div>
                        <div class="mt-2" x-show="deleteGroupKey === matrix.key" x-cloak>
                            <p class="small mb-2">Type <strong x-text="matrix.name"></strong> to permanently delete this group. Billing classes using it fall back to the shop default. Existing part lines keep stored pricing.</p>
                            <input class="form-control mb-2" x-model="deleteGroupTypedName" autocomplete="off" :aria-label="'Confirm Delete ' + matrix.name">
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm" @click="cancelGroupDelete()">Cancel</button>
                                <button type="button" class="btn btn-sm btn-danger" :disabled="deleteGroupTypedName.trim() !== (matrix.name || '').trim()" @click="submitGroupDelete()">Delete Permanently</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
            <div class="border-top p-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary" @click="manageGroupsOpen = false">Cancel</button>
                <button type="button" class="btn btn-primary" @click="saveGroupMetadata()">Save Group Names</button>
            </div>
        </div>
    </div>

    <section id="parts-pricing-panel-categories" role="tabpanel" aria-labelledby="parts-pricing-tab-categories" x-show="pricingTab === 'categories'" x-cloak>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="h3 mb-1">Category Pricing</h3>
                <p class="text-secondary small mb-0">
                    Keep the assigned pricing rule or set a dedicated policy for matching parts. Other categories inherit their assigned group.
                    <x-operations.question-help label="Inherited Versus Dedicated Category Rules" text="Use assigned pricing rule keeps the group method. A dedicated rule prices only matching parts. A battery at 50% markup is a flat markup, not a full bracket matrix." :learn-more="$partsPricingLearnMore" />
                </p>
            </div>
            <label class="form-check mb-0">
                <input class="form-check-input" type="checkbox" x-model="showArchivedCategories">
                <span class="form-check-label">Show Archived</span>
            </label>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <input class="form-control" style="max-width: 16rem;" placeholder="Search categories" x-model="categoryQuery" aria-label="Search Categories">
            <select class="form-select" style="max-width: 14rem;" x-model="categoryFilter" aria-label="Category Filter">
                <option value="all">All Categories</option>
                <option value="dedicated">Dedicated Draft Rules</option>
                <option value="inherited">Inherited Rules</option>
            </select>
        </div>

        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Category Pricing Policies</caption>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Active Rule</th>
                        <th>Draft Rule</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="category in visibleCategories()" :key="category.key">
                        <tr :class="editingCategoryKey === category.key ? 'table-active' : ''">
                            <td>
                                <span x-text="category.name"></span>
                                <span class="badge bg-warning-lt ms-1" x-show="category.archived" x-cloak>Archived</span>
                                <span class="badge bg-secondary-lt ms-1" x-show="category.custom" x-cloak>Shop</span>
                            </td>
                            <td x-text="activeCategoryLabel(category.key)"></td>
                            <td>
                                <span x-text="draftCategoryLabel(category)"></span>
                                <span class="badge bg-azure-lt ms-1" x-show="category.policy !== 'inherit' && category.enabled && !category.archived" x-cloak>Dedicated</span>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="editCategory(category.key)">Edit</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-category-custom-name">Add a Category</label>
                <input id="parts-category-custom-name" class="form-control" x-model="customCategoryName" placeholder="Category Name">
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label" for="parts-category-custom-keywords">
                    Classification Keywords
                    <x-operations.question-help label="Classification Keywords" text="ARK matches these words in the part description already on the line. Advisors do not enter a category. Built-in matches still take precedence." :learn-more="$partsPricingLearnMore" />
                </label>
                <input id="parts-category-custom-keywords" class="form-control" x-model="customCategoryKeywords" placeholder="Optional keywords, comma separated">
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end">
                <button type="button" class="btn btn-outline-secondary" @click="addCustomCategory()">Add Category</button>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary" @click="saveCategoryDraft()">Save Draft</button>
            <button type="button" class="btn btn-outline-primary" @click="setPricingTab('review')">Review & Activate</button>
        </div>

        <div class="ark-parts-category-drawer" x-show="editingCategory()" x-cloak @keydown.escape.window="cancelCategoryEdit()">
            <div class="ark-parts-category-drawer__backdrop" @click="cancelCategoryEdit()"></div>
            <div class="ark-parts-category-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="parts-category-editor-title">
                <div class="d-flex justify-content-between align-items-center border-bottom p-3">
                    <h2 class="h3 mb-0" id="parts-category-editor-title" x-text="editingCategory()?.name"></h2>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="cancelCategoryEdit()">Close</button>
                </div>
                <div class="ark-parts-category-drawer__body">
                    <div class="mb-3">
                        <label class="form-label" for="parts-category-edit-name">Category Name</label>
                        <input id="parts-category-edit-name" class="form-control" :value="editingCategory()?.name" @input="updateEditingCategory('name', $event.target.value)">
                    </div>
                    <dl class="row small mb-3">
                        <dt class="col-5">Active Pricing Rule</dt>
                        <dd class="col-7" x-text="activeCategoryLabel(editingCategory()?.key)"></dd>
                        <dt class="col-5">Proposed Pricing Rule</dt>
                        <dd class="col-7" x-text="draftCategoryLabel(editingCategory())"></dd>
                        <dt class="col-5">Inherited Method</dt>
                        <dd class="col-7" x-text="inheritedMethodLabel()"></dd>
                    </dl>
                    <div class="mb-3">
                        <label class="form-label" for="parts-category-edit-policy">
                            Draft Rule
                            <x-operations.question-help label="Use Assigned Pricing Rule" text="Use assigned pricing rule follows the pricing group method. Dedicated rules apply only to matching parts." :learn-more="$partsPricingLearnMore" />
                        </label>
                        <select id="parts-category-edit-policy" class="form-select" :value="editingCategory()?.policy" @change="updateEditingCategory('policy', $event.target.value)">
                            <option value="inherit">Use Assigned Pricing Rule</option>
                            <option value="matrix">Parts Matrix</option>
                            <option value="target_gross_margin">Target Gross Margin</option>
                            <option value="progressive">Progressive Pricing</option>
                            <option value="preserve_historical">Preserve Historical Prices</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="parts-category-preset">
                            Category Preset
                            <x-operations.question-help label="Category Presets" text="A category preset loads a starting rule for this category only. Other category policies stay unchanged. Save Draft to keep the proposal." :learn-more="$partsPricingLearnMore" />
                        </label>
                        <div class="input-group">
                            <select id="parts-category-preset" class="form-select" x-model="categoryPresetKey">
                                <option value="">Select a Preset</option>
                                <template x-for="preset in categoryPresets()" :key="preset.key">
                                    <option :value="preset.key" x-text="preset.name"></option>
                                </template>
                            </select>
                            <button type="button" class="btn btn-outline-secondary" @click="loadCategoryPreset()">Load</button>
                        </div>
                        <div class="form-hint" x-show="selectedCategoryPreset()" x-cloak>
                            <div x-text="selectedCategoryPreset()?.description"></div>
                            <div x-text="selectedCategoryPreset()?.replaces_label"></div>
                            <div x-text="presetExampleLabel(selectedCategoryPreset())"></div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="parts-category-edit-keywords">Classification Keywords</label>
                        <input id="parts-category-edit-keywords" class="form-control" :value="keywordText(editingCategory())" @input="updateEditingCategory('classification_keywords', $event.target.value)">
                        <div class="form-hint" x-text="editingCategory()?.notes || 'System categories also keep their built-in matching.'"></div>
                    </div>
                    <template x-if="editingCategory()?.policy === 'matrix'">
                        <div class="mb-3">
                            <label class="form-label" for="parts-category-edit-markup">Markup</label>
                            <div class="input-group">
                                <input id="parts-category-edit-markup" class="form-control" inputmode="decimal" :value="editingCategory()?.markup_percentage" @input="updateEditingCategory('markup_percentage', $event.target.value)">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-hint">A single markup is a flat percentage, not a full bracket matrix.</div>
                        </div>
                    </template>
                    <template x-if="editingCategory()?.policy === 'target_gross_margin'">
                        <div class="mb-3">
                            <label class="form-label" for="parts-category-edit-margin">Target Gross Margin</label>
                            <div class="input-group">
                                <input id="parts-category-edit-margin" class="form-control" inputmode="decimal" :value="editingCategory()?.target_gross_margin" @input="updateEditingCategory('target_gross_margin', $event.target.value)">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </template>
                    <template x-if="editingCategory()?.policy === 'progressive'">
                        <div class="mb-3">
                            <div class="form-hint mb-2">Dedicated reference points stay with this category. The general progressive adjustment does not rewrite them.</div>
                            <div class="mb-3">
                                <label class="form-label" for="parts-category-edit-adjustment">Gross Profit Adjustment</label>
                                <div class="input-group">
                                    <input id="parts-category-edit-adjustment" class="form-control" inputmode="decimal" :value="editingCategory()?.gross_profit_adjustment || '100.00'" @input="updateEditingCategory('gross_profit_adjustment', $event.target.value)">
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="form-hint" x-text="categoryAdjustmentHelp()"></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Acquisition Cost</th>
                                            <th>Baseline Sell</th>
                                            <th>Adjusted Sell</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="(point, pointIndex) in (editingCategory()?.progressive_points || [])" :key="'edit-point-' + pointIndex">
                                            <tr>
                                                <td><input class="form-control form-control-sm" inputmode="decimal" :value="point.cost" @input="updateEditingPoint(pointIndex, 'cost', $event.target.value)" :aria-label="'Acquisition Cost ' + (pointIndex + 1)"></td>
                                                <td><input class="form-control form-control-sm" inputmode="decimal" :value="point.sell" @input="updateEditingPoint(pointIndex, 'sell', $event.target.value)" :aria-label="'Baseline Selling Price ' + (pointIndex + 1)"></td>
                                                <td><span class="ark-parts-pricing-calculated" x-text="categoryAdjustedSell(point, pointIndex)"></span></td>
                                                <td class="text-end">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="removeEditingPoint(pointIndex)" :disabled="(editingCategory()?.progressive_points || []).length <= 2">Remove</button>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="addEditingPoint()">Add Reference Point</button>
                        </div>
                    </template>

                    <div class="border rounded p-3 mb-3">
                        <div class="fw-medium mb-2">Sample Price</div>
                        <div class="input-group mb-2">
                            <span class="input-group-text">$</span>
                            <input class="form-control" inputmode="decimal" x-model="categorySampleCost" @input="queueCategorySample()">
                        </div>
                        <div class="small" x-text="categorySampleLabel()"></div>
                    </div>

                    <div class="border rounded p-3 mb-3">
                        <div class="fw-medium mb-2">
                            Classification Preview
                            <x-operations.question-help label="Classification Preview" text="Type a representative part description. ARK uses the same classifier as live pricing and reports why a rule matched." :learn-more="$partsPricingLearnMore" />
                        </div>
                        <input class="form-control mb-2" x-model="classificationSample" @input="queueClassificationPreview()" placeholder="Example: Group 35 AGM battery">
                        <div class="small" x-text="classificationPreviewLabel()"></div>
                        <ul class="small mb-0 mt-2" x-show="(classificationPreview?.overlaps || []).length">
                            <template x-for="overlap in classificationPreview?.overlaps || []" :key="overlap.category + overlap.reason">
                                <li x-text="overlap.reason"></li>
                            </template>
                        </ul>
                    </div>

                    <div class="alert alert-warning" x-show="categoryActionConfirm" x-cloak>
                        <div x-text="categoryActionConfirm?.message"></div>
                        <div class="d-flex gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-danger" @click="confirmCategoryAction()">Confirm</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="categoryActionConfirm = null">Cancel</button>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" @click="saveCategoryDraft()">Apply to Draft</button>
                        <button type="button" class="btn btn-outline-secondary" @click="cancelCategoryEdit()">Cancel</button>
                        <button type="button" class="btn btn-outline-secondary" @click="resetEditingCategory()">Reset to Assigned Rule</button>
                        <button type="button" class="btn btn-outline-danger" x-show="editingCategory()?.custom && !editingCategory()?.archived" @click="requestDeleteCategory()">Delete</button>
                        <button type="button" class="btn btn-outline-danger" x-show="!editingCategory()?.archived" @click="requestArchiveCategory()">Archive</button>
                        <button type="button" class="btn btn-outline-secondary" x-show="editingCategory()?.archived" @click="restoreEditingCategory()">Restore</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="parts-pricing-panel-compare" role="tabpanel" aria-labelledby="parts-pricing-tab-compare" x-show="pricingTab === 'compare'" x-cloak>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="h3 mb-1">Compare Pricing Strategies</h3>
                <p class="text-secondary small mb-0">Replay the same completed sold work with alternative pricing rules. Historical results are not a forecast.</p>
            </div>
        </div>
        <details class="mb-3">
            <summary class="fw-medium">Part Calculator</summary>
        <p class="small text-secondary mt-2">Compare one part before running a historical simulation. Shops without history can still use this calculator.</p>
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-3">
                <label class="form-label" for="parts-pricing-preview-cost">Acquisition Cost</label>
                <div class="input-group">
                    <span class="input-group-text">$</span>
                    <input id="parts-pricing-preview-cost" class="form-control" inputmode="decimal" x-model="previewCost" @input="queuePartPreview()">
                </div>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-pricing-preview-category">Pricing Group or Category</label>
                <select id="parts-pricing-preview-category" class="form-select" x-model="previewCategoryKey" @change="queuePartPreview()">
                    <option value="">Assigned Pricing Group</option>
                    <template x-for="category in visibleCategories()" :key="'preview-' + category.key">
                        <option :value="category.key" x-text="category.name"></option>
                    </template>
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label" for="parts-pricing-preview-description">Optional Part Description</label>
                <input id="parts-pricing-preview-description" class="form-control" x-model="previewDescription" @input="queuePartPreview()" placeholder="Used only to classify this sample">
            </div>
        </div>
        <div class="table-responsive mb-4">
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Current and Proposed Price for One Part</caption>
                <thead>
                    <tr>
                        <th></th>
                        <th>Current</th>
                        <th>Proposed</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th>Selling Price</th>
                        <td x-text="money(partPreview?.current?.suggested_price_cents)"></td>
                        <td x-text="money(partPreview?.proposed?.suggested_price_cents)"></td>
                    </tr>
                    <tr>
                        <th>Gross Profit</th>
                        <td x-text="money(partPreview?.current?.gross_profit_cents)"></td>
                        <td x-text="money(partPreview?.proposed?.gross_profit_cents)"></td>
                    </tr>
                    <tr>
                        <th>Gross Margin</th>
                        <td x-text="percent(partPreview?.current?.margin_percentage)"></td>
                        <td x-text="percent(partPreview?.proposed?.margin_percentage)"></td>
                    </tr>
                    <tr>
                        <th>Rule</th>
                        <td x-text="partPreview?.current?.rule || '—'"></td>
                        <td x-text="partPreview?.proposed?.rule || '—'"></td>
                    </tr>
                </tbody>
            </table>
            <div class="small" x-text="partPreviewDeltaLabel()"></div>
        </div>
        </details>

        <div class="fw-medium mb-2">Historical Business Impact</div>
        <p class="small text-secondary">
            Historical comparison replays closed work. It is not a guaranteed forecast of future revenue.
            <x-operations.question-help label="Historical Comparison Populations" text="Completed sold work includes posted sales and unposted paid closes. Posted sales uses posted dates. Payment-based collected work requires paid status." :learn-more="$partsPricingLearnMore" />
        </p>
        <div class="row g-3">
            <div class="col-6 col-md-3">
                <label class="form-label" for="parts-pricing-from">From</label>
                <input id="parts-pricing-from" type="date" class="form-control" x-model="from">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="parts-pricing-to">To</label>
                <input id="parts-pricing-to" type="date" class="form-control" x-model="to">
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="parts-pricing-population">Population</label>
                <select id="parts-pricing-population" class="form-select" x-model="population">
                    <option value="completed_sold">Completed Sold Work</option>
                    <option value="posted_sales">Posted Sales</option>
                    <option value="payment_based">Payment-Based Collected Work</option>
                </select>
            </div>
        </div>

        <details class="mt-3">
            <summary>Advanced Comparison Controls</summary>
            <div class="row g-3 mt-1">
                <div class="col-12 col-md-4">
                    <label class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" x-model="repriceOverrides">
                        <span class="form-check-label">
                            Reprice Historical Overrides
                            <x-operations.question-help label="Historical Manual Overrides" text="When this is off, recorded manual selling prices stay as sold. When it is on, those lines are repriced with the proposed rule." />
                        </span>
                    </label>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="parts-pricing-compare-target-margin">Target Gross Margin</label>
                    <div class="input-group">
                        <input id="parts-pricing-compare-target-margin" class="form-control" inputmode="decimal" x-model="targetMargin">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="parts-pricing-recommend-margin">
                        Blended Margin Target
                        <x-operations.question-help label="Blended Margin Targets" text="A blended target searches a gross profit adjustment that moves the historical weighted margin toward the chosen percentage. It does not activate pricing." />
                    </label>
                    <div class="input-group">
                        <input id="parts-pricing-recommend-margin" class="form-control" inputmode="decimal" x-model="targetBlend" placeholder="Optional">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="parts-pricing-recommend-scope">Blended Target Applies To</label>
                    <select id="parts-pricing-recommend-scope" class="form-select" x-model="targetScope">
                        <option value="repriceable_retail">Repriceable Retail Parts</option>
                        <option value="entire_population">Entire Simulated Population</option>
                    </select>
                </div>
                <div class="col-12">
                    <a href="{{ route('operations.owner.parts-matrix-tune') }}">Matrix Tune Assistant</a>
                    <span class="small text-secondary"> reviews traditional bracket changes from closed part-line history.</span>
                </div>
            </div>
        </details>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-primary" @click="compare()" :disabled="comparing">
                <span x-text="comparing ? 'Comparing…' : 'Compare Scenarios'"></span>
            </button>
            <button type="button" class="btn btn-outline-secondary" @click="saveSelectedDraft()" :disabled="!selectedScenario()?.draftable">Save Selected as Draft</button>
        </div>

        <div class="mt-4" x-show="comparison" x-cloak>
            <div class="small text-secondary mb-2" x-text="comparisonSummary()"></div>
            <div class="small text-secondary mb-2" x-text="comparison?.population_note || ''"></div>
            <p class="small">These figures describe historical work under each rule. They are not a forecast of future revenue.</p>

            <dl class="row small mb-3">
                <dt class="col-7">Comparison Population</dt>
                <dd class="col-5" x-text="populationCountLabel()"></dd>
                <dt class="col-7">Total Parts Revenue</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.total_revenue_cents)"></dd>
                <dt class="col-7">Eligible Revenue</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.eligible_revenue_cents)"></dd>
                <dt class="col-7">Excluded Revenue</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.excluded_revenue_cents)"></dd>
                <dt class="col-7">Preserved Selling Prices</dt>
                <dd class="col-5" x-text="preservedPopulationLabel()"></dd>
                <dt class="col-7">Known Acquisition Cost</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.known_acquisition_cost_cents)"></dd>
                <dt class="col-7">Unposted Paid-Close Work</dt>
                <dd class="col-5" x-text="unpostedPaidCloseLabel()"></dd>
                <dt class="col-7">Payment-Status Paid Lines</dt>
                <dd class="col-5" x-text="paymentStatusPaidLabel()"></dd>
            </dl>

            <div class="row g-3 mb-3">
                <template x-for="metric in chartMetrics" :key="metric.key">
                    <div class="col-12 col-xl-4">
                        <div class="border rounded p-3 h-100">
                            <div class="small text-secondary mb-2" x-text="metric.label"></div>
                            <template x-for="row in scenarioRows()" :key="metric.key + row.key">
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between small">
                                        <span x-text="row.short"></span>
                                        <span x-text="metric.format(row.scenario)"></span>
                                    </div>
                                    <div class="progress" style="height: 8px;" role="img" :aria-label="row.short + ' ' + metric.label + ' ' + metric.format(row.scenario)">
                                        <div class="progress-bar" :class="selectedKey === row.key ? 'bg-primary' : 'bg-secondary'" :style="'width:' + metric.width(row.scenario) + '%'"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <caption class="visually-hidden">Profitability on the Eligible Comparison Population</caption>
                    <thead>
                        <tr>
                            <th>Scenario</th>
                            <th>Eligible Revenue</th>
                            <th>Known Cost</th>
                            <th>Verified Profit</th>
                            <th>Gross Margin</th>
                            <th>Vs Historical</th>
                            <th>Vs Active</th>
                            <th>RO +/−/=</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in scenarioRows()" :key="row.key">
                            <tr :class="selectedKey === row.key ? 'table-active' : ''">
                                <td>
                                    <button type="button" class="btn btn-link p-0 text-start" @click="selectedKey = row.key" x-text="row.short"></button>
                                    <div class="small text-danger" x-show="row.scenario.ok === false" x-text="row.scenario.message"></div>
                                </td>
                                <td x-text="money(row.scenario.eligible_revenue_cents)"></td>
                                <td x-text="money(row.scenario.known_acquisition_cost_cents)"></td>
                                <td x-text="money(row.scenario.verified_gross_profit_cents)"></td>
                                <td x-text="percent(row.scenario.weighted_gross_margin)"></td>
                                <td x-text="signedMoney(row.scenario.gross_profit_vs_historical_cents)"></td>
                                <td x-text="signedMoney(row.scenario.gross_profit_vs_active_cents)"></td>
                                <td x-text="orderMoveLabel(row.scenario)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="table-responsive mt-2">
                <table class="table table-sm align-middle">
                    <caption class="visually-hidden">Total, Eligible, Excluded, and Preserved Revenue by Scenario</caption>
                    <thead>
                        <tr>
                            <th>Scenario</th>
                            <th>Total Revenue</th>
                            <th>Eligible Revenue</th>
                            <th>Excluded Revenue</th>
                            <th>Preserved Sales</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in scenarioRows()" :key="'rev-' + row.key">
                            <tr :class="selectedKey === row.key ? 'table-active' : ''">
                                <td x-text="row.short"></td>
                                <td x-text="money(row.scenario.total_revenue_cents)"></td>
                                <td x-text="money(row.scenario.eligible_revenue_cents)"></td>
                                <td x-text="money(row.scenario.excluded_revenue_cents)"></td>
                                <td x-text="money(row.scenario.preserved_revenue_cents)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="mt-3" x-show="selectedScenario()?.ok" x-cloak>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="subheader mb-0" x-text="selectedScenario()?.label"></div>
                    <div class="small text-secondary" x-text="selectedScenario()?.draft_note || ''"></div>
                </div>
                <div class="small text-secondary mb-2" x-show="selectedScenario()?.recommendation" x-text="recommendationSummary()"></div>
                <dl class="row small mb-3">
                    <dt class="col-7">Total Parts Revenue</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.total_revenue_cents)"></dd>
                    <dt class="col-7">Eligible Revenue</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.eligible_revenue_cents)"></dd>
                    <dt class="col-7">Excluded Revenue</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.excluded_revenue_cents)"></dd>
                    <dt class="col-7">Preserved Selling Prices</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.preserved_revenue_cents)"></dd>
                    <dt class="col-7">Known Acquisition Cost</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.known_acquisition_cost_cents)"></dd>
                    <dt class="col-7">Verified Gross Profit</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.verified_gross_profit_cents)"></dd>
                    <dt class="col-7">Weighted Gross Margin</dt>
                    <dd class="col-5" x-text="percent(selectedScenario()?.weighted_gross_margin)"></dd>
                    <dt class="col-7">Average Repair Order Impact</dt>
                    <dd class="col-5" x-text="signedMoney(selectedScenario()?.average_repair_order_delta_cents)"></dd>
                    <dt class="col-7">Median Repair Order Impact</dt>
                    <dd class="col-5" x-text="signedMoney(selectedScenario()?.median_repair_order_delta_cents)"></dd>
                    <dt class="col-7">Repair Orders Increased</dt>
                    <dd class="col-5" x-text="selectedScenario()?.repair_orders_more_expensive"></dd>
                    <dt class="col-7">Repair Orders Decreased</dt>
                    <dd class="col-5" x-text="selectedScenario()?.repair_orders_cheaper"></dd>
                    <dt class="col-7">Repair Orders Unchanged</dt>
                    <dd class="col-5" x-text="selectedScenario()?.repair_orders_unchanged"></dd>
                </dl>

                <div class="table-responsive mb-3" x-show="(selectedScenario()?.by_category || []).length">
                    <table class="table table-sm align-middle">
                        <caption class="visually-hidden">Category Performance for the Selected Scenario</caption>
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Lines</th>
                                <th>Simulated Revenue</th>
                                <th>Verified Profit</th>
                                <th>Vs Historical</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="category in selectedScenario()?.by_category || []" :key="category.key">
                                <tr>
                                    <td x-text="category.label"></td>
                                    <td x-text="category.lines"></td>
                                    <td x-text="money(category.simulated_revenue_cents)"></td>
                                    <td x-text="money(category.gross_profit_cents)"></td>
                                    <td x-text="signedMoney(category.delta_cents)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="mb-3" x-show="(selectedScenario()?.review_flags || []).length">
                    <div class="small text-secondary mb-1">Review flags</div>
                    <template x-for="flag in selectedScenario()?.review_flags || []" :key="(flag.kind || '') + (flag.line_id || flag.repair_order_id || '') + (flag.delta_cents || 0)">
                        <div class="small" x-text="(flag.reason || '') + ' ' + (flag.description || ('RO ' + (flag.repair_order_id || ''))) + ' ' + signedMoney(flag.delta_cents)"></div>
                    </template>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <div class="small text-secondary mb-1">Repair order impact</div>
                        <template x-for="bucket in selectedScenario()?.repair_order_delta_distribution || []" :key="bucket.bucket">
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small">
                                    <span x-text="bucketLabel(bucket.bucket)"></span>
                                    <span x-text="bucket.count"></span>
                                </div>
                                <div class="progress" style="height: 8px;" role="img" :aria-label="bucketLabel(bucket.bucket) + ': ' + bucket.count + ' Repair Orders'">
                                    <div class="progress-bar bg-primary" :style="'width:' + bucketWidth(bucket.count) + '%'"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="small text-secondary mb-1">Price change by acquisition cost</div>
                        <template x-for="range in selectedScenario()?.cost_ranges || []" :key="range.label">
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small">
                                    <span x-text="range.label"></span>
                                    <span x-text="signedMoney(range.delta_cents)"></span>
                                </div>
                                <div class="progress" style="height: 8px;" role="img" :aria-label="range.label + ' Change ' + signedMoney(range.delta_cents)">
                                    <div class="progress-bar" :class="range.delta_cents < 0 ? 'bg-azure' : 'bg-primary'" :style="'width:' + rangeWidth(range.delta_cents) + '%'"></div>
                                </div>
                            </div>
                        </template>
                        <div class="small text-secondary" x-show="!(selectedScenario()?.cost_ranges || []).length">No repriced lines in this scenario.</div>
                    </div>
                </div>

                <div class="table-responsive mt-3">
                    <div class="small text-secondary mb-1">Billing channel</div>
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Channel</th>
                                <th>Lines</th>
                                <th>Historical Sales</th>
                                <th>Scenario Sales</th>
                                <th>Difference</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="channel in selectedScenario()?.by_channel_group || []" :key="channel.label">
                                <tr>
                                    <td x-text="channel.label"></td>
                                    <td x-text="channel.lines"></td>
                                    <td x-text="money(channel.historical_revenue_cents)"></td>
                                    <td x-text="money(channel.simulated_revenue_cents)"></td>
                                    <td x-text="signedMoney(channel.delta_cents)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-12 col-lg-6">
                        <div class="small text-secondary mb-1">Repair orders for review</div>
                        <div class="small" x-show="!(selectedScenario()?.exceptional_repair_orders || []).length">None above $100.</div>
                        <ul class="small mb-0" x-show="(selectedScenario()?.exceptional_repair_orders || []).length">
                            <template x-for="row in selectedScenario()?.exceptional_repair_orders || []" :key="'ro-' + row.repair_order_id">
                                <li>
                                    <a :href="'/app/repair-orders/' + row.repair_order_id" x-text="'RO ' + row.repair_order_id"></a>
                                    <span x-text="' · ' + signedMoney(row.delta_cents)"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="small text-secondary mb-1">Part lines for review</div>
                        <div class="small" x-show="!(selectedScenario()?.exceptional_lines || []).length">None above $50.</div>
                        <ul class="small mb-0" x-show="(selectedScenario()?.exceptional_lines || []).length">
                            <template x-for="row in selectedScenario()?.exceptional_lines || []" :key="'line-' + row.line_id">
                                <li>
                                    <a :href="'/app/repair-orders/' + row.repair_order_id" x-text="row.description || ('Line ' + row.line_id)"></a>
                                    <span x-text="' · ' + signedMoney(row.delta_cents)"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>

                <div class="mt-3">
                    <div class="small text-secondary mb-1">Excluded costs and preserved selling prices</div>
                    <dl class="row small mb-2">
                        <template x-for="item in excludedRows()" :key="item.key">
                            <div class="contents">
                                <dt class="col-7" x-text="item.label"></dt>
                                <dd class="col-5" x-text="item.value"></dd>
                            </div>
                        </template>
                    </dl>
                </div>
            </div>
        </div>
    </section>

    <section id="parts-pricing-panel-review" role="tabpanel" aria-labelledby="parts-pricing-tab-review" x-show="pricingTab === 'review'" x-cloak>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="h3 mb-1">Review Proposed Changes</h3>
                <p class="text-secondary small mb-0">
                    Confirm the rules that would change for new work before activating. Saving a draft does not change prices.
                    <x-operations.question-help label="Draft Saving and Activation" text="Save Draft stores a proposal. Activate Pricing applies the selected scope to new work only. Existing repair orders keep stored prices." :learn-more="$partsPricingLearnMore" />
                </p>
            </div>
            <span class="badge bg-warning-lt">Not Activated</span>
        </div>
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Before and After Pricing Configuration</caption>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Current Active Configuration</th>
                        <th>Proposed Saved Configuration</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th>General Pricing</th>
                        <td x-text="activeStrategyLabel()"></td>
                        <td x-text="proposedStrategyLabel()"></td>
                    </tr>
                    <template x-for="row in reviewChangeRows()" :key="row.key">
                        <tr>
                            <th x-text="row.name"></th>
                            <td x-text="row.active"></td>
                            <td x-text="row.proposed"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <dl class="row small mb-3">
            <dt class="col-sm-4">Saved General Draft</dt>
            <dd class="col-sm-8" x-text="draft ? 'Saved. Active pricing is unchanged.' : 'No saved general draft.'"></dd>
            <dt class="col-sm-4">Unpublished Changes</dt>
            <dd class="col-sm-8" x-text="unpublishedChangeLabel()"></dd>
            <dt class="col-sm-4">Activation Scope</dt>
            <dd class="col-sm-8">
                New work only. Existing repair orders keep stored prices. Manual selling-price overrides remain available. RepairPal, warranty, and other restricted channels keep recorded selling prices.
                <x-operations.question-help label="Restricted Billing Channels" text="RepairPal, warranty, internal, comeback, and warranty-no-markup lines keep their recorded selling prices." />
            </dd>
        </dl>

        <div class="mb-3" x-show="comparisonMatchesDraft()">
            <div class="fw-medium mb-1">Matching Draft Simulation</div>
            <div class="small" x-text="reviewImpactLabel()"></div>
        </div>
        <div class="small text-secondary mb-3" x-show="comparison && !comparisonMatchesDraft()" x-cloak>The last comparison does not match this edited draft. Run Compare again before using those figures.</div>

        <div class="mb-3">
            <div class="fw-medium mb-2">Changes Included in Activation</div>
            <label class="form-check">
                <input class="form-check-input" type="checkbox" x-model="activateGeneral">
                <span class="form-check-label">Activate General Pricing For <span x-text="currentMatrix()?.name || 'the selected group'"></span></span>
            </label>
            <label class="form-check">
                <input class="form-check-input" type="checkbox" x-model="activateCategories">
                <span class="form-check-label">Activate Category Policies</span>
            </label>
            <p class="small text-secondary mb-0">Leaving a scope unchecked keeps that saved draft unpublished. Category rules that depend on a new general method should be activated together.</p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary" @click="saveReviewedDrafts()">Save Draft</button>
            <button type="button" class="btn btn-primary" @click="activateReviewed()" :disabled="!activateGeneral && !activateCategories">Activate Pricing</button>
        </div>
    </section>
</div>

<script>
    if (typeof window.opsQuestionHelp !== 'function') {
        window.opsQuestionHelp = function opsQuestionHelp() {
            return {
                open: false,
                pinned: false,
                panelStyle: '',
                show() { this.open = true; this.$nextTick(() => this.place()); },
                close() { this.open = false; this.pinned = false; },
                toggle() { if (this.open && this.pinned) { this.close(); return; } this.pinned = true; this.show(); },
                hideUnlessPinned() { if (! this.pinned) this.open = false; },
                place() {
                    const panel = this.$refs.content;
                    if (! panel) return;
                    const rect = panel.getBoundingClientRect();
                    let shiftX = 0;
                    if (rect.right > window.innerWidth - 8) shiftX = window.innerWidth - 8 - rect.right;
                    if (rect.left + shiftX < 8) shiftX = 8 - rect.left;
                    this.panelStyle = 'left:' + shiftX + 'px;right:auto;';
                },
            };
        };
    }
    window.partsPricingPanel = function partsPricingPanel(matrices, draft, presets, activeCategoryPolicies, categoryDraft, categoryDraftSaved, strategy) {
        const today = new Date();
        const start = new Date(today.getFullYear(), 0, 1);
        const initialTab = new URLSearchParams(window.location.search).get('parts-tab');

        return {
            matrices,
            draft,
            strategy: strategy || {},
            presets: Object.values(presets || {}),
            tabs: [
                { key: 'rules', label: 'Pricing Rules' },
                { key: 'categories', label: 'Categories' },
                { key: 'compare', label: 'Compare' },
                { key: 'review', label: 'Review & Activate' },
            ],
            pricingTab: ['rules', 'categories', 'compare', 'review'].includes(initialTab) ? initialTab : 'rules',
            matrixKey: (draft && draft.key) ? draft.key : (((strategy || {}).defaultKey) || (matrices.find((matrix) => matrix.is_default)?.key) || (matrices[0]?.key || '')),
            method: 'matrix',
            targetMargin: '45.00',
            points: [],
            adjustment: '100.00',
            presetKey: '',
            categoryPresetKey: '',
            draftRows: [],
            editorBaseline: '',
            previewCost: '100.00',
            manageGroupsOpen: false,
            deleteGroupKey: null,
            deleteGroupTypedName: '',
            categoryQuery: '',
            categoryFilter: 'all',
            preview: null,
            curve: [],
            baselineCurve: [],
            activeCurve: [],
            pointPreviews: [],
            adjustmentExample: null,
            chartView: 'sell',
            chartRange: 'replacement',
            inspectedPoint: null,
            partPreview: null,
            previewCategoryKey: '',
            previewDescription: '',
            partPreviewTimer: null,
            comparisonFingerprint: '',
            showArchivedCategories: false,
            categorySampleCost: '100.00',
            categorySample: null,
            categoryPointPreviews: [],
            classificationSample: '',
            classificationPreview: null,
            categoryActionConfirm: null,
            editingCategorySnapshot: null,
            classificationTimer: null,
            categorySampleTimer: null,
            errors: [],
            statusText: '',
            comparison: null,
            selectedKey: 'current_matrix',
            comparing: false,
            from: start.toISOString().slice(0, 10),
            to: today.toISOString().slice(0, 10),
            repriceOverrides: true,
            population: 'completed_sold',
            targetBlend: '',
            targetScope: 'entire_population',
            previewTimer: null,
            classificationHelp: false,
            editingCategoryKey: null,
            activateGeneral: true,
            activateCategories: Boolean(categoryDraftSaved),
            activeCategoryPolicies: activeCategoryPolicies || [],
            categoryDraft: (categoryDraft || []).map((policy) => ({
                ...policy,
                markup_percentage: policy.markup_percentage || policy.rows?.[0]?.markup_percentage || '',
                progressive_points: (policy.progressive_points || []).map((point) => ({ ...point })),
            })),
            categoryDraftSaved: Boolean(categoryDraftSaved),
            customCategoryName: '',
            customCategoryKeywords: '',
            scenarioOrder: [
                { key: 'actual_historical', short: 'Historical Actual' },
                { key: 'current_matrix', short: 'Active Pricing' },
                { key: 'progressive', short: 'Draft General' },
                { key: 'category_strategy', short: 'Draft Categories' },
                { key: 'category_strategy_preserve_overrides', short: 'Keep Overrides' },
                { key: 'target_gross_margin', short: 'Target Margin' },
                { key: 'progressive_toward_target', short: 'Blended Target' },
            ],
            chartMetrics: [],
            init() {
                this.chartMetrics = [
                    { key: 'revenue', label: 'Eligible Parts Revenue', format: (scenario) => this.money(scenario?.eligible_revenue_cents), width: (scenario) => this.metricWidth(scenario?.eligible_revenue_cents, 'eligible_revenue_cents') },
                    { key: 'profit', label: 'Verified Gross Profit', format: (scenario) => this.money(scenario?.verified_gross_profit_cents), width: (scenario) => this.metricWidth(scenario?.verified_gross_profit_cents, 'verified_gross_profit_cents') },
                    { key: 'margin', label: 'Weighted Gross Margin', format: (scenario) => this.percent(scenario?.weighted_gross_margin), width: (scenario) => this.metricWidth(scenario?.weighted_gross_margin, 'weighted_gross_margin') },
                ];
                if (draft && draft.key) {
                    this.matrixKey = draft.key;
                } else if (this.strategy.defaultKey) {
                    this.matrixKey = this.strategy.defaultKey;
                }
                this.loadMatrix();
                if (draft && draft.key) {
                    this.applyDraft(draft);
                }
                this.activateGeneral = Boolean(draft && draft.key);
                window.addEventListener('beforeunload', (event) => {
                    if (! this.hasUnsavedEdits()) return;
                    event.preventDefault();
                    event.returnValue = '';
                });
                this.queuePreview();
                this.queuePartPreview();
            },
            hasUnsavedEdits() {
                return Boolean(this.editorBaseline) && this.editorFingerprint() !== this.editorBaseline;
            },
            draftStatusLabel() {
                if (this.hasUnsavedEdits()) return 'Unsaved draft edits · Active pricing unchanged';
                if (this.draft) return 'Draft saved · Active pricing unchanged';
                return 'Active pricing unchanged';
            },
            previewDeltaLabel() {
                const active = Number(this.partPreview?.current?.suggested_price_cents);
                const draftPrice = Number(this.preview?.suggested_price_cents);
                if (! Number.isFinite(active) || ! Number.isFinite(draftPrice)) return '';
                const delta = draftPrice - active;
                if (delta === 0) return '$0.00 vs active';
                return (delta > 0 ? '+' : '−') + this.money(Math.abs(delta)) + ' vs active';
            },
            moneyFromDollars(value) {
                const amount = Number(value);
                if (! Number.isFinite(amount)) return '—';
                return '$' + amount.toFixed(2);
            },
            bracketMargin(row) {
                const markup = Number(row?.markup_percentage);
                if (! Number.isFinite(markup)) return '—';
                return (100 * markup / (100 + markup)).toFixed(2) + '%';
            },
            selectedGroupDraftLabel() {
                if (this.hasUnsavedEdits()) {
                    return this.methodLabel(this.method);
                }
                if (this.draft && this.draft.key === this.matrixKey) {
                    return this.methodLabel(this.draft.pricing_method || this.method);
                }
                return 'None';
            },
            groupDraftMethodLabel(matrix) {
                if (this.draft && this.draft.key === matrix.key) {
                    return this.methodLabel(this.draft.pricing_method || matrix.pricing_method || 'matrix');
                }
                if (matrix.key === this.matrixKey && this.hasUnsavedEdits()) {
                    return this.methodLabel(this.method);
                }
                return 'same as active';
            },
            selectGroup(key) {
                if (! key || key === this.matrixKey) return;
                if (this.hasUnsavedEdits() && ! window.confirm('This group has unsaved draft edits. Switch groups and discard them?')) {
                    return;
                }
                this.matrixKey = key;
                this.presetKey = '';
                this.loadMatrix();
                if (this.draft && this.draft.key === key) this.applyDraft(this.draft);
                this.queuePreview();
                this.queuePartPreview();
            },
            openManageGroups() {
                this.manageGroupsOpen = true;
                this.cancelGroupDelete();
            },
            canDeleteGroup(matrix) {
                return this.matrices.length > 1 && matrix.key !== this.strategy.defaultKey;
            },
            makeDefaultGroup(key) {
                this.strategy.defaultKey = key;
                this.strategy.defaultName = this.matrices.find((matrix) => matrix.key === key)?.name || this.strategy.defaultName;
            },
            openGroupDelete(matrix) {
                this.deleteGroupKey = matrix.key;
                this.deleteGroupTypedName = '';
            },
            cancelGroupDelete() {
                this.deleteGroupKey = null;
                this.deleteGroupTypedName = '';
            },
            submitGroupDelete() {
                const form = document.getElementById('delete-parts-matrix-' + this.deleteGroupKey);
                if (! form || ! this.deleteGroupKey) return;
                let input = form.querySelector('[name=confirm_name]');
                if (! input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'confirm_name';
                    form.appendChild(input);
                }
                input.value = this.deleteGroupTypedName.trim();
                form.submit();
            },
            async saveGroupMetadata() {
                const body = {
                    default_parts_matrix_key: this.strategy.defaultKey,
                    parts_matrices: this.matrices.map((matrix) => ({
                        key: matrix.key,
                        name: matrix.name,
                        rows: (matrix.rows || []).map((row, index) => ({
                            min_cost: row.min_cost,
                            max_cost: row.max_cost === '' ? null : row.max_cost,
                            markup_percentage: row.markup_percentage,
                            sort_order: row.sort_order || (index + 1),
                        })),
                    })),
                };
                const response = await fetch('/app/settings/shop/parts-matrices/' + (this.strategy.defaultKey || this.matrixKey), {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.token(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(body),
                });
                const payload = await response.json().catch(() => ({}));
                if (! response.ok || payload.committed !== true) {
                    this.errors = payload.errors?.parts_matrices || payload.errors || [payload.message || 'Group names were not saved.'];
                    this.statusText = 'Group names were not saved.';
                    return;
                }
                this.errors = [];
                this.statusText = 'Group names saved. Active pricing brackets are unchanged.';
                if (payload.default_parts_matrix_key) this.strategy.defaultKey = payload.default_parts_matrix_key;
                this.manageGroupsOpen = false;
            },
            setPricingTab(tab) {
                if (tab !== this.pricingTab && this.hasUnsavedEdits() && ! window.confirm('This draft has unsaved edits. Change tabs anyway?')) {
                    return;
                }
                this.pricingTab = tab;
                const url = new URL(window.location.href);
                url.searchParams.set('parts-tab', tab);
                window.history.replaceState({}, '', url);
            },
            methodLabel(method) {
                return { matrix: 'Parts Matrix', target_gross_margin: 'Target Gross Margin', progressive: 'Progressive Pricing' }[method] || method;
            },
            methodDescription() {
                return {
                    matrix: 'Parts Matrix uses cost brackets. Choose it when the shop already prices by cost bands.',
                    target_gross_margin: 'Target Gross Margin aims for one margin on every part. A $100 part at 40% margin sells for $166.67.',
                    progressive: 'Progressive Pricing follows reference selling prices so nearby costs do not jump at a bracket edge.',
                }[this.method] || '';
            },
            inheritedMethodLabel() {
                return this.assignedRuleLabel(this.editingCategory(), true).replace(/^Assigned rule · /, '');
            },
            assignedMatrixFor(category) {
                const key = category?.assigned_matrix_key || this.strategy.defaultKey || this.matrixKey;
                return this.matrices.find((matrix) => matrix.key === key) || this.currentMatrix();
            },
            assignedRuleLabel(category, proposed) {
                const matrix = this.assignedMatrixFor(category);
                const method = proposed && this.draft && this.draft.key === matrix?.key
                    ? (this.draft.pricing_method || matrix?.pricing_method || 'matrix')
                    : (matrix?.pricing_method || 'matrix');
                let label = 'Assigned rule · ' + (matrix?.name || 'Pricing group') + ' · ' + this.methodLabel(method);
                if (method === 'matrix' && (matrix?.rows || []).length === 1 && matrix.rows[0]?.markup_percentage) {
                    label += ' · ' + matrix.rows[0].markup_percentage + '% markup';
                }
                if (proposed && method === 'progressive' && this.draft?.key === matrix?.key && this.draft?.gross_profit_adjustment) {
                    label += ' · ' + this.draft.gross_profit_adjustment + '% gross profit adjustment';
                }
                return label;
            },
            activeStrategyLabel() {
                const matrix = this.matrices.find((item) => item.key === (this.strategy.defaultKey || this.matrixKey)) || this.currentMatrix();
                return (matrix?.name || this.strategy.defaultName || 'Parts') + ' · ' + this.methodLabel(matrix?.pricing_method || this.strategy.activeMethod || 'matrix');
            },
            draftStrategyLabel() {
                if (this.hasUnsavedEdits()) {
                    return this.proposedStrategyLabel() + ' · unsaved';
                }
                if (draft && draft.key) {
                    const matrix = this.matrices.find((item) => item.key === draft.key);
                    return (matrix?.name || draft.key) + ' · ' + this.methodLabel(draft.pricing_method) + ' unpublished';
                }
                if (this.categoryDraftSaved) return 'Category draft saved';
                return 'None';
            },
            proposedStrategyLabel() {
                const label = (this.currentMatrix()?.name || 'Pricing') + ' · ' + this.methodLabel(this.method);
                return this.method === 'progressive' && this.adjustment
                    ? label + ' · ' + this.adjustment + '% gross profit adjustment'
                    : label;
            },
            currentMatrix() {
                return this.matrices.find((matrix) => matrix.key === this.matrixKey) || this.matrices[0];
            },
            loadMatrix() {
                const matrix = this.currentMatrix();
                if (! matrix) return;
                this.method = matrix.pricing_method || 'matrix';
                this.targetMargin = matrix.target_gross_margin || '45.00';
                this.points = (matrix.progressive_points || []).map((point) => ({ ...point }));
                this.adjustment = matrix.gross_profit_adjustment || '100.00';
                this.draftRows = (matrix.rows || []).map((row) => ({ ...row }));
                this.rememberEditorBaseline();
                this.queuePreview();
            },
            applyDraft(nextDraft) {
                this.method = nextDraft.pricing_method || this.method;
                this.targetMargin = nextDraft.target_gross_margin || this.targetMargin;
                this.points = (nextDraft.progressive_points || this.points).map((point) => ({ ...point }));
                this.adjustment = nextDraft.gross_profit_adjustment || this.adjustment;
                if (Array.isArray(nextDraft.rows) && nextDraft.rows.length) {
                    this.draftRows = nextDraft.rows.map((row) => ({ ...row }));
                }
                this.rememberEditorBaseline();
                this.queuePreview();
            },
            groupPresets() {
                return this.presets.filter((preset) => preset.scope === 'group' && preset.method === this.method);
            },
            categoryPresets() {
                const key = this.editingCategory()?.key;
                return this.presets.filter((preset) => preset.scope === 'category' && (! preset.category_keys?.length || preset.category_keys.includes(key)));
            },
            selectedGroupPreset() {
                return this.groupPresets().find((preset) => preset.key === this.presetKey) || null;
            },
            selectedCategoryPreset() {
                return this.categoryPresets().find((preset) => preset.key === this.categoryPresetKey) || null;
            },
            presetExampleLabel(preset) {
                const examples = preset?.examples || [];
                if (! examples.length) return 'Load the preset to preview selling prices.';
                return examples.map((example) => '$' + example.cost + ' cost sells for $' + example.sell).join(' · ');
            },
            editorFingerprint() {
                return JSON.stringify({
                    method: this.method,
                    targetMargin: this.targetMargin,
                    adjustment: this.adjustment,
                    points: this.points,
                    rows: this.draftRows,
                });
            },
            rememberEditorBaseline() {
                this.editorBaseline = this.editorFingerprint();
            },
            confirmPresetLoad(message) {
                if (this.editorBaseline && this.editorFingerprint() !== this.editorBaseline) {
                    return window.confirm(message + ' Unsaved changes on this draft will be replaced.');
                }
                return window.confirm(message);
            },
            loadPreset() {
                const preset = this.selectedGroupPreset();
                if (! preset) return;
                if (! this.confirmPresetLoad((preset.replaces_label || 'Load this preset?') + ' Active pricing stays unchanged until activation.')) {
                    return;
                }
                this.method = preset.method;
                if (preset.method === 'progressive') {
                    this.points = (preset.points || []).map((point) => ({ ...point }));
                    this.adjustment = preset.gross_profit_adjustment || '100.00';
                }
                if (preset.method === 'matrix') {
                    this.draftRows = (preset.rows || []).map((row) => ({ ...row }));
                }
                if (preset.method === 'target_gross_margin') {
                    this.targetMargin = preset.target_gross_margin || this.targetMargin;
                }
                this.statusText = preset.name + ' loaded into the draft. Save Draft to keep this proposal. Active pricing is unchanged.';
                this.queuePreview();
                this.queuePartPreview();
            },
            loadCategoryPreset() {
                const preset = this.selectedCategoryPreset();
                const category = this.editingCategory();
                if (! preset || ! category) return;
                const changed = this.editingCategorySnapshot && JSON.stringify(category) !== JSON.stringify(this.editingCategorySnapshot);
                const message = (preset.replaces_label || 'Load this category preset?') + ' Only ' + category.name + ' changes. Other category policies stay unchanged.';
                if (! window.confirm(changed ? message + ' Unsaved edits to this category will be replaced.' : message)) {
                    return;
                }
                category.policy = preset.policy;
                category.enabled = preset.policy !== 'inherit';
                if (preset.policy === 'matrix') {
                    category.markup_percentage = preset.markup_percentage || '';
                    category.rows = (preset.rows || []).map((row) => ({ ...row }));
                }
                if (preset.policy === 'progressive') {
                    category.progressive_points = (preset.points || []).map((point) => ({ ...point }));
                    category.gross_profit_adjustment = preset.gross_profit_adjustment || '100.00';
                }
                if (preset.policy === 'target_gross_margin') {
                    category.target_gross_margin = preset.target_gross_margin || '';
                }
                this.queueCategorySample();
                this.queueCategoryPointPreview();
            },
            addDraftRow() {
                const last = this.draftRows[this.draftRows.length - 1] || {};
                this.draftRows.push({
                    min_cost: last.max_cost ? (Number(last.max_cost) + 0.01).toFixed(2) : '0.00',
                    max_cost: '',
                    markup_percentage: last.markup_percentage || '',
                    sort_order: this.draftRows.length + 1,
                });
                this.queuePreview();
            },
            removeDraftRow(index) {
                if (this.draftRows.length <= 1) return;
                this.draftRows.splice(index, 1);
                this.queuePreview();
            },
            payload() {
                const matrix = this.currentMatrix() || {};
                return {
                    key: matrix.key,
                    name: matrix.name,
                    rows: this.draftRows.length ? this.draftRows : (matrix.rows || []),
                    pricing_method: this.method,
                    target_gross_margin: this.targetMargin,
                    progressive_points: this.points,
                    gross_profit_adjustment: this.adjustment,
                    extrapolation: 'final_ratio',
                };
            },
            token() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            },
            async post(url, body) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.token(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(body),
                });
                const payload = await response.json().catch(() => ({}));
                return { response, payload };
            },
            queuePreview() {
                clearTimeout(this.previewTimer);
                this.previewTimer = setTimeout(() => this.refreshPreview(), 250);
            },
            async refreshPreview() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/preview', {
                    acquisition_cost: this.previewCost || '100.00',
                    matrix: this.payload(),
                    chart_range: this.chartRange,
                    include_active: true,
                    reference_points: this.points,
                });
                if (! response.ok) {
                    this.errors = payload.errors || [payload.message || 'Preview could not be calculated.'];
                    this.preview = null;
                    this.curve = [];
                    this.baselineCurve = [];
                    this.activeCurve = [];
                    this.pointPreviews = [];
                    this.adjustmentExample = null;
                    return;
                }
                this.errors = [];
                this.preview = payload.preview;
                this.curve = payload.curve || [];
                this.baselineCurve = payload.baseline_curve || this.curve;
                this.activeCurve = payload.active_curve || [];
                this.pointPreviews = payload.point_previews || [];
                this.adjustmentExample = payload.adjustment_example || null;
                this.$nextTick(() => this.renderChartPoints());
                this.queuePartPreview();
            },
            renderChartPoints() {
                const group = this.$refs.chartPoints;
                if (! group) return;
                group.replaceChildren();
                (this.curve || []).forEach((point) => {
                    const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                    circle.setAttribute('r', '4');
                    circle.setAttribute('fill', 'currentColor');
                    circle.setAttribute('cx', String(this.chartX(point)));
                    circle.setAttribute('cy', String(this.chartY(point)));
                    circle.setAttribute('tabindex', '0');
                    circle.setAttribute('role', 'button');
                    circle.setAttribute('aria-label', this.inspectLabel(point));
                    circle.addEventListener('click', () => { this.inspectedPoint = point; });
                    circle.addEventListener('focus', () => { this.inspectedPoint = point; });
                    group.appendChild(circle);
                });
            },
            queuePartPreview() {
                clearTimeout(this.partPreviewTimer);
                this.partPreviewTimer = setTimeout(() => this.refreshPartPreview(), 250);
            },
            async refreshPartPreview() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/part-preview', {
                    acquisition_cost: this.previewCost || '100.00',
                    matrix_key: this.matrixKey,
                    category_key: this.previewCategoryKey || null,
                    description: this.previewDescription || null,
                    proposed_matrix: this.payload(),
                    category_policies: this.categoryPayload(),
                });
                this.partPreview = response.ok ? payload : null;
            },
            partPreviewDeltaLabel() {
                if (! this.partPreview) return '';
                const delta = this.signedMoney(this.partPreview.delta_cents);
                const percent = this.partPreview.delta_percent === null || this.partPreview.delta_percent === undefined
                    ? ''
                    : ' · ' + this.partPreview.delta_percent + '%';
                return 'Difference: ' + delta + percent + '. Current rule: ' + (this.partPreview.current?.rule || '—') + '. Proposed rule: ' + (this.partPreview.proposed?.rule || '—') + '.';
            },
            async saveDraft() {
                const { response, payload } = await this.post(`/app/settings/shop/parts-pricing/${this.matrixKey}/draft`, this.payload());
                this.statusText = response.ok ? (payload.message || 'Draft saved.') : 'Draft was not saved.';
                this.errors = response.ok ? [] : (payload.errors?.parts_pricing || payload.errors || [payload.message]);
                if (response.ok) {
                    this.draft = payload.draft || this.payload();
                    this.activateGeneral = true;
                    this.rememberEditorBaseline();
                }
            },
            async activate() {
                const { response, payload } = await this.post(`/app/settings/shop/parts-pricing/${this.matrixKey}/activate`, this.payload());
                this.statusText = response.ok ? (payload.message || 'Activated.') : 'Pricing was not activated.';
                this.errors = response.ok ? [] : (payload.errors?.parts_pricing || payload.errors || [payload.message]);
                return response.ok;
            },
            async compare() {
                this.comparing = true;
                const body = {
                    from: this.from,
                    to: this.to,
                    reprice_overrides: this.repriceOverrides,
                    population: this.population,
                    matrix_key: this.matrixKey,
                    progressive_points: this.points,
                    gross_profit_adjustment: this.adjustment,
                    target_gross_margin: this.targetMargin,
                    blended_scope: this.targetScope,
                    category_policies: this.categoryPayload(),
                };
                if (String(this.targetBlend || '').trim() !== '') {
                    body.blended_target_margin = this.targetBlend;
                }
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/compare', body);
                this.comparing = false;
                this.comparison = response.ok ? payload : null;
                this.comparisonFingerprint = response.ok ? this.draftFingerprint() : '';
                this.errors = response.ok ? [] : [payload.message || 'Comparison could not run.'];
                if (response.ok) {
                    this.statusText = 'Comparison complete. Active pricing is unchanged.';
                    if (! this.selectedScenario()) this.selectedKey = 'current_matrix';
                }
            },
            scenarioRows() {
                return this.scenarioOrder
                    .filter((item) => item.key !== 'progressive_toward_target' || String(this.targetBlend || '').trim() !== '')
                    .map((item) => ({
                        ...item,
                        scenario: this.comparison?.scenarios?.[item.key] || {},
                    }));
            },
            selectedScenario() {
                return this.comparison?.scenarios?.[this.selectedKey] || null;
            },
            categoryPayload() {
                return this.categoryDraft.map((category) => {
                    const payload = { ...category };
                    if (payload.policy === 'progressive') {
                        payload.progressive_points = (payload.progressive_points && payload.progressive_points.length)
                            ? payload.progressive_points
                            : this.points;
                        payload.gross_profit_adjustment = payload.gross_profit_adjustment || '100.00';
                    }
                    if (payload.policy === 'matrix' && payload.markup_percentage) {
                        payload.rows = [{ min_cost: '0.00', max_cost: null, markup_percentage: payload.markup_percentage, sort_order: 1 }];
                    }
                    if (payload.archived) {
                        payload.enabled = false;
                    } else if (payload.policy === 'inherit') {
                        payload.enabled = false;
                    } else {
                        payload.enabled = true;
                    }
                    return payload;
                });
            },
            policyDetail(policy, proposed = false) {
                if (! policy) return this.assignedRuleLabel(null, proposed);
                if (policy.archived) return 'Archived · falls back to ' + this.assignedRuleLabel(policy, proposed).replace(/^Assigned rule · /, '');
                if (! policy.enabled || policy.policy === 'inherit') {
                    return this.assignedRuleLabel(policy, proposed);
                }
                if (policy.policy === 'matrix') {
                    const markup = policy.markup_percentage || policy.rows?.[0]?.markup_percentage;
                    const rows = policy.rows || [];
                    if (markup && rows.length <= 1) return markup + '% markup';
                    return markup ? 'Parts Matrix · ' + markup + '% markup' : 'Parts Matrix';
                }
                if (policy.policy === 'target_gross_margin') {
                    return 'Target Gross Margin' + (policy.target_gross_margin ? ' · ' + policy.target_gross_margin + '%' : '');
                }
                if (policy.policy === 'progressive') {
                    return 'Progressive Pricing';
                }
                if (policy.policy === 'preserve_historical') {
                    return 'Preserve Historical Prices';
                }
                return policy.policy;
            },
            activeCategoryLabel(key) {
                const active = this.activeCategoryPolicies.find((item) => item.key === key);
                if (active) return this.policyDetail(active, false);
                const known = this.categoryDraft.find((item) => item.key === key);
                return this.assignedRuleLabel(known || null, false);
            },
            draftCategoryLabel(category) {
                return this.policyDetail(category, true);
            },
            dedicatedDraftCategories() {
                return this.categoryDraft.filter((category) => category.enabled && category.policy !== 'inherit');
            },
            categoryReviewLabel() {
                const dedicated = this.dedicatedDraftCategories();
                if (! dedicated.length) return this.categoryDraftSaved ? 'Draft saved. All categories inherit.' : 'No category draft.';
                return dedicated.length + ' dedicated rule' + (dedicated.length === 1 ? '' : 's') + (this.categoryDraftSaved ? ' in the saved draft.' : ' not yet saved.');
            },
            visibleCategories() {
                const query = this.categoryQuery.trim().toLowerCase();
                return this.categoryDraft.filter((category) => {
                    if (! this.showArchivedCategories && category.archived) return false;
                    if (query && ! String(category.name || '').toLowerCase().includes(query)) return false;
                    const dedicated = category.policy && category.policy !== 'inherit' && category.enabled;
                    if (this.categoryFilter === 'dedicated') return dedicated;
                    if (this.categoryFilter === 'inherited') return ! dedicated;
                    return true;
                });
            },
            keywordText(category) {
                const keywords = category?.classification_keywords || [];
                return Array.isArray(keywords) ? keywords.join(', ') : String(keywords || '');
            },
            editCategory(key) {
                this.editingCategoryKey = key;
                this.categoryPresetKey = '';
                this.categoryActionConfirm = null;
                const category = this.editingCategory();
                this.editingCategorySnapshot = category ? JSON.parse(JSON.stringify(category)) : null;
                if (category && category.policy === 'progressive' && !(category.progressive_points || []).length) {
                    category.progressive_points = this.points.map((point) => ({ ...point }));
                    category.gross_profit_adjustment = category.gross_profit_adjustment || '100.00';
                }
                this.queueCategorySample();
                this.queueCategoryPointPreview();
            },
            cancelCategoryEdit() {
                if (this.editingCategorySnapshot && this.editingCategoryKey) {
                    const index = this.categoryDraft.findIndex((category) => category.key === this.editingCategoryKey);
                    if (index >= 0) this.categoryDraft[index] = JSON.parse(JSON.stringify(this.editingCategorySnapshot));
                }
                this.editingCategoryKey = null;
                this.editingCategorySnapshot = null;
                this.categoryActionConfirm = null;
            },
            resetEditingCategory() {
                this.updateEditingCategory('policy', 'inherit');
                this.updateEditingCategory('enabled', false);
            },
            requestArchiveCategory() {
                const category = this.editingCategory();
                if (! category) return;
                const active = this.activeCategoryLabel(category.key);
                this.categoryActionConfirm = {
                    type: 'archive',
                    message: 'Archive ' + category.name + '? Matching parts will fall back to ' + this.inheritedMethodLabel() + '. Active rule: ' + active + '. This stays in draft until activation. Historical repair orders keep stored prices.',
                };
            },
            requestDeleteCategory() {
                const category = this.editingCategory();
                if (! category || ! category.custom) return;
                const active = this.activeCategoryPolicies.find((item) => item.key === category.key);
                if (active) {
                    this.categoryActionConfirm = {
                        type: 'archive',
                        message: category.name + ' is an active shop category. Archive it instead of deleting it so historical references stay intact. Matching parts will fall back to ' + this.inheritedMethodLabel() + '.',
                    };
                    return;
                }
                this.categoryActionConfirm = {
                    type: 'delete',
                    message: 'Delete unused shop category ' + category.name + '? Classification keywords and any draft pricing rule for this category will be removed. Save Draft to keep the change. Active pricing is unchanged until activation.',
                };
            },
            confirmCategoryAction() {
                const category = this.editingCategory();
                if (! category || ! this.categoryActionConfirm) return;
                if (this.categoryActionConfirm.type === 'delete') {
                    this.categoryDraft = this.categoryDraft.filter((item) => item.key !== category.key);
                    this.editingCategoryKey = null;
                } else {
                    category.archived = true;
                    category.enabled = false;
                }
                this.categoryActionConfirm = null;
            },
            restoreEditingCategory() {
                const category = this.editingCategory();
                if (! category) return;
                category.archived = false;
            },
            queueCategorySample() {
                clearTimeout(this.categorySampleTimer);
                this.categorySampleTimer = setTimeout(() => this.refreshCategorySample(), 250);
            },
            async refreshCategorySample() {
                const category = this.editingCategory();
                if (! category) return;
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/part-preview', {
                    acquisition_cost: this.categorySampleCost || '100.00',
                    matrix_key: this.matrixKey,
                    category_key: category.key,
                    proposed_matrix: this.payload(),
                    category_policies: this.categoryPayload(),
                });
                this.categorySample = response.ok ? payload : null;
            },
            categorySampleLabel() {
                if (! this.categorySample) return 'Enter a sample acquisition cost.';
                return 'Proposed selling price ' + this.money(this.categorySample.proposed?.suggested_price_cents) + ' from ' + (this.categorySample.proposed?.rule || 'the assigned rule') + '.';
            },
            queueClassificationPreview() {
                clearTimeout(this.classificationTimer);
                this.classificationTimer = setTimeout(() => this.refreshClassificationPreview(), 250);
            },
            async refreshClassificationPreview() {
                if (! String(this.classificationSample || '').trim()) {
                    this.classificationPreview = null;
                    return;
                }
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/classify', {
                    description: this.classificationSample,
                    matrix_key: this.matrixKey,
                    category_policies: this.categoryPayload(),
                });
                this.classificationPreview = response.ok ? payload : null;
            },
            classificationPreviewLabel() {
                if (! this.classificationPreview) return 'Enter a part description to test matching.';
                const classification = this.classificationPreview.classification || {};
                return (this.classificationPreview.category_name || classification.category) + ' · ' + (classification.reason || '') + ' · Fallback or rule: ' + (this.classificationPreview.fallback_rule || '');
            },
            editingCategory() {
                return this.categoryDraft.find((category) => category.key === this.editingCategoryKey) || null;
            },
            updateEditingCategory(field, value) {
                const category = this.editingCategory();
                if (! category) return;
                category[field] = value;
                if (field === 'gross_profit_adjustment' || field === 'policy') this.queueCategoryPointPreview();
                if (field === 'policy') {
                    category.enabled = value !== 'inherit';
                    if (value === 'progressive' && !(category.progressive_points || []).length) {
                        category.progressive_points = this.points.map((point) => ({ ...point }));
                        category.gross_profit_adjustment = category.gross_profit_adjustment || '100.00';
                    }
                }
                if (field === 'markup_percentage') {
                    category.rows = value
                        ? [{ min_cost: '0.00', max_cost: null, markup_percentage: value, sort_order: 1 }]
                        : [];
                }
            },
            updateEditingPoint(index, field, value) {
                const category = this.editingCategory();
                if (! category || ! category.progressive_points?.[index]) return;
                category.progressive_points[index][field] = value;
                this.queueCategoryPointPreview();
            },
            addEditingPoint() {
                const category = this.editingCategory();
                if (! category) return;
                category.progressive_points = [...(category.progressive_points || []), { cost: '', sell: '' }];
                this.queueCategoryPointPreview();
            },
            addCustomCategory() {
                const name = String(this.customCategoryName || '').trim();
                if (! name) return;
                const key = name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
                if (! key || this.categoryDraft.some((category) => category.key === key)) return;
                this.categoryDraft.push({
                    key,
                    name,
                    enabled: false,
                    policy: 'inherit',
                    custom: true,
                    classification_keywords: this.customCategoryKeywords,
                    notes: '',
                });
                this.customCategoryName = '';
                this.customCategoryKeywords = '';
                this.editCategory(key);
            },
            draftFingerprint() {
                return JSON.stringify({
                    method: this.method,
                    adjustment: this.adjustment,
                    targetMargin: this.targetMargin,
                    points: this.points,
                    categories: this.categoryPayload(),
                });
            },
            comparisonMatchesDraft() {
                return Boolean(this.comparison) && this.comparisonFingerprint === this.draftFingerprint();
            },
            reviewChangeRows() {
                return this.categoryDraft.map((category) => ({
                    key: category.key,
                    name: category.name,
                    active: this.activeCategoryLabel(category.key),
                    proposed: this.draftCategoryLabel(category),
                })).filter((row) => row.active !== row.proposed || this.categoryDraft.find((category) => category.key === row.key)?.archived);
            },
            unpublishedChangeLabel() {
                const rows = this.reviewChangeRows();
                if (! this.draft && ! this.categoryDraftSaved && ! rows.length) return 'No unpublished changes.';
                return (this.draft ? 'General draft saved. ' : '') + (this.categoryDraftSaved ? 'Category draft saved. ' : '') + (rows.length ? rows.length + ' category change' + (rows.length === 1 ? '' : 's') + ' in this proposal.' : 'Category policies match the last saved or active set.');
            },
            async saveReviewedDrafts() {
                await this.saveDraft();
                if (this.errors.length) return;
                await this.saveCategoryDraft();
            },
            categoryAdjustmentHelp() {
                const value = Number(this.editingCategory()?.gross_profit_adjustment || '100.00');
                if (! Number.isFinite(value)) {
                    return '100% keeps baseline gross profit dollars. This is not a markup or margin.';
                }
                const delta = (value - 100).toFixed(2).replace(/\.00$/, '');
                if (value === 100) {
                    return '100% keeps this category’s baseline gross profit dollars. This is not a markup or margin.';
                }
                const direction = value > 100 ? 'adds ' + delta + '%' : 'keeps ' + value + '%';
                return value + '% ' + direction + ' of this category’s baseline gross profit dollars. This is not a ' + value + '% markup or margin.';
            },
            categoryAdjustedSell(point, index) {
                const preview = (this.categoryPointPreviews || []).find((item) => Number(item.index) === Number(index));
                return preview ? this.money(preview.suggested_price_cents) : '—';
            },
            queueCategoryPointPreview() {
                clearTimeout(this.categoryPointTimer);
                this.categoryPointTimer = setTimeout(() => this.refreshCategoryPointPreviews(), 250);
            },
            async refreshCategoryPointPreviews() {
                const category = this.editingCategory();
                if (! category || category.policy !== 'progressive') {
                    this.categoryPointPreviews = [];
                    return;
                }
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/preview', {
                    acquisition_cost: this.categorySampleCost || '100.00',
                    matrix: {
                        key: category.key,
                        name: category.name,
                        pricing_method: 'progressive',
                        progressive_points: category.progressive_points || [],
                        gross_profit_adjustment: category.gross_profit_adjustment || '100.00',
                        rows: this.currentMatrix()?.rows || [],
                    },
                    reference_points: category.progressive_points || [],
                });
                this.categoryPointPreviews = response.ok ? (payload.point_previews || []) : [];
            },
            removeEditingPoint(index) {
                const category = this.editingCategory();
                if (! category || (category.progressive_points || []).length <= 2) return;
                category.progressive_points.splice(index, 1);
                this.queueCategoryPointPreview();
            },
            async saveCategoryDraft() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/categories/draft', {
                    policies: this.categoryPayload(),
                });
                this.categoryDraftSaved = response.ok;
                this.statusText = response.ok ? (payload.message || 'Category draft saved.') : 'Category draft was not saved.';
                this.errors = response.ok ? [] : (payload.errors?.parts_category_pricing || payload.errors || [payload.message]);
                if (response.ok) this.activateCategories = true;
            },
            async activateCategoryPolicies() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/categories/activate', {
                    policies: this.categoryPayload(),
                });
                this.statusText = response.ok ? (payload.message || 'Activated.') : 'Category pricing was not activated.';
                this.errors = response.ok ? [] : (payload.errors?.parts_category_pricing || payload.errors || [payload.message]);
                return response.ok;
            },
            async activateReviewed() {
                if (! this.activateGeneral && ! this.activateCategories) return;
                const scopes = [
                    this.activateGeneral ? 'general pricing for ' + (this.currentMatrix()?.name || 'the selected group') : null,
                    this.activateCategories ? 'category policies' : null,
                ].filter(Boolean).join(' and ');
                if (! window.confirm('Activate ' + scopes + ' for new work? Existing repair orders keep their stored prices.')) {
                    return;
                }
                if (this.activateGeneral) {
                    await this.saveDraft();
                    if (! await this.activate()) return;
                }
                if (this.activateCategories) {
                    await this.saveCategoryDraft();
                    if (! await this.activateCategoryPolicies()) return;
                }
                window.location.reload();
            },
            async saveSelectedDraft() {
                const scenario = this.selectedScenario();
                if (! scenario?.draftable || ! scenario.draft) return;
                this.applyDraft(scenario.draft);
                await this.saveDraft();
                if (scenario.draft_note) this.statusText = scenario.draft_note + ' Active pricing is unchanged.';
            },
            comparisonSummary() {
                if (! this.comparison) return '';
                return (this.comparison.line_count || 0) + ' part lines · ' + (this.comparison.repair_order_count || 0) + ' repair orders · ' + (this.comparison.population_label || '');
            },
            reviewImpactLabel() {
                const scenario = this.comparison?.scenarios?.category_strategy || this.comparison?.scenarios?.progressive_toward_target;
                if (! scenario?.ok) return '';
                return 'Draft comparison: ' + this.money(scenario.eligible_revenue_cents) + ' eligible revenue, ' + this.money(scenario.verified_gross_profit_cents) + ' verified profit, ' + this.percent(scenario.weighted_gross_margin) + ' gross margin.';
            },
            populationCountLabel() {
                const population = this.comparison?.comparison_population || {};
                return (population.eligible_line_count || 0) + ' eligible · ' + (population.excluded_line_count || 0) + ' excluded · ' + (population.preserved_line_count || 0) + ' preserved';
            },
            preservedPopulationLabel() {
                const population = this.comparison?.comparison_population || {};
                return (population.preserved_line_count || 0) + ' lines · ' + this.money(population.preserved_revenue_cents || 0);
            },
            unpostedPaidCloseLabel() {
                const population = this.comparison?.comparison_population || {};
                return (population.unposted_paid_close_line_count || 0) + ' lines · ' + this.money(population.unposted_paid_close_revenue_cents || 0) + ' completed sold, not verified collected revenue';
            },
            paymentStatusPaidLabel() {
                const population = this.comparison?.comparison_population || {};
                return (population.payment_status_paid_line_count || 0) + ' lines · ' + this.money(population.payment_status_paid_revenue_cents || 0);
            },
            recommendationSummary() {
                const recommendation = this.selectedScenario()?.recommendation;
                if (! recommendation) return '';
                const reason = recommendation.reason ? ' ' + recommendation.reason : '';
                return 'Achieved ' + recommendation.achieved_margin + '% with a ' + recommendation.gross_profit_adjustment + '% gross profit adjustment.' + reason;
            },
            orderMoveLabel(scenario) {
                if (scenario?.repair_orders_more_expensive === undefined) return '—';
                return scenario.repair_orders_more_expensive + ' / ' + scenario.repair_orders_cheaper + ' / ' + scenario.repair_orders_unchanged;
            },
            signedMoney(cents) {
                if (cents === null || cents === undefined || cents === '') return '—';
                const amount = Number(cents) / 100;
                const formatted = '$' + Math.abs(amount).toFixed(2);
                if (amount > 0) return '+' + formatted;
                if (amount < 0) return '−' + formatted;
                return formatted;
            },
            metricWidth(value, field) {
                const values = this.scenarioRows().map((row) => Number(row.scenario?.[field] || 0));
                const max = Math.max(...values, 1);
                return Math.max(4, Math.round((Number(value || 0) / max) * 100));
            },
            bucketWidth(count) {
                const counts = (this.selectedScenario()?.repair_order_delta_distribution || []).map((bucket) => Number(bucket.count || 0));
                const max = Math.max(...counts, 1);
                return Math.max(count ? 4 : 0, Math.round((Number(count || 0) / max) * 100));
            },
            rangeWidth(delta) {
                const values = (this.selectedScenario()?.cost_ranges || []).map((range) => Math.abs(Number(range.delta_cents || 0)));
                const max = Math.max(...values, 1);
                return Math.max(delta ? 4 : 0, Math.round((Math.abs(Number(delta || 0)) / max) * 100));
            },
            bucketLabel(bucket) {
                return {
                    down_100_plus: 'Down $100+',
                    down_25_to_99: 'Down $25–$99',
                    down_1_to_24: 'Down $1–$24',
                    unchanged: 'Unchanged',
                    up_1_to_24: 'Up $1–$24',
                    up_25_to_99: 'Up $25–$99',
                    up_100_plus: 'Up $100+',
                }[bucket] || bucket;
            },
            addPoint() {
                this.points.push({ cost: '', sell: '' });
            },
            removePoint(index) {
                if (this.points.length > 2) this.points.splice(index, 1);
                this.queuePreview();
            },
            money(cents) {
                if (cents === null || cents === undefined || cents === '') return '—';
                return '$' + (Number(cents) / 100).toFixed(2);
            },
            percent(value) {
                if (value === null || value === undefined || value === '') return '—';
                return value + '%';
            },
            refreshAdjustmentPreview() {
                clearTimeout(this.previewTimer);
                this.refreshPreview();
            },
            adjustmentDiffersFromHundred() {
                const value = Number(this.adjustment);
                return Number.isFinite(value) && value !== 100;
            },
            resetAdjustment() {
                this.adjustment = '100.00';
                this.refreshAdjustmentPreview();
            },
            adjustmentExampleSummary() {
                const example = this.adjustmentExample;
                if (! example?.original || ! example?.adjusted) return '';
                const adjustment = Number(example.adjustment);
                const delta = Number(example.adjusted.suggested_price_cents) - Number(example.original.suggested_price_cents);
                if (! Number.isFinite(adjustment) || adjustment === 100 || delta === 0) {
                    return 'Keeps the original gross profit. This example’s selling price stays ' + this.money(example.original.suggested_price_cents) + '.';
                }
                const change = Math.abs(adjustment - 100).toFixed(2).replace(/\.00$/, '');
                if (delta > 0) {
                    return 'Increases gross profit by ' + change + '%, adding ' + this.money(delta) + ' to this example’s selling price.';
                }
                return 'Reduces gross profit by ' + change + '%, subtracting ' + this.money(Math.abs(delta)) + ' from this example’s selling price.';
            },
            adjustedSellValue(point) {
                const cost = Number(point.cost);
                const sell = Number(point.sell);
                const adjustment = Number(this.adjustment);
                if (! Number.isFinite(cost) || ! Number.isFinite(sell) || ! Number.isFinite(adjustment)) return null;
                return cost + ((sell - cost) * (adjustment / 100));
            },
            pointPreview(index) {
                return this.pointPreviews.find((item) => Number(item.index) === Number(index)) || null;
            },
            adjustedSell(point, index) {
                const preview = this.pointPreview(index);
                return preview ? this.money(preview.suggested_price_cents) : '—';
            },
            adjustedProfit(point, index) {
                const preview = this.pointPreview(index);
                return preview ? this.money(preview.gross_profit_cents) : '—';
            },
            adjustedMargin(point, index) {
                const preview = this.pointPreview(index);
                return preview ? this.percent(preview.margin_percentage) : '—';
            },
            adjustedMarkup(point, index) {
                const preview = this.pointPreview(index);
                return preview && preview.markup_percentage !== null && preview.markup_percentage !== undefined
                    ? this.percent(preview.markup_percentage)
                    : '—';
            },
            configurationLabel() {
                const matrix = this.currentMatrix();
                return (matrix?.name || 'Pricing') + ' · ' + this.methodLabel(this.method);
            },
            excludedRows() {
                const labels = {
                    unknown_cost: 'Unknown acquisition cost',
                    zero_cost: 'Zero acquisition cost',
                    customer_supplied: 'Customer-supplied parts',
                    missing_quantity: 'Missing quantity',
                    invalid: 'Invalid historical records',
                    restricted_channel: 'Restricted channels preserved',
                    returns: 'Returns and credits',
                };
                return Object.entries(this.selectedScenario()?.excluded || {}).map(([key, item]) => ({
                    key,
                    label: labels[key] || key,
                    value: (item?.count || 0) + ' lines · ' + this.money(item?.revenue_cents || 0),
                }));
            },
            chartValue(point) {
                if (this.chartView === 'margin') return Number(point.margin || 0);
                if (this.chartView === 'markup') return Number(point.markup || 0);
                return Number(point.sell_cents || 0);
            },
            chartScale() {
                const points = [...(this.baselineCurve || []), ...(this.curve || []), ...(this.activeCurve || [])];
                const costs = points.map((point) => Number(point.cost_cents || 0));
                const values = points.map((point) => this.chartValue(point));
                const minCost = Math.min(...costs);
                const maxCost = Math.max(...costs, minCost + 1);
                const rawMin = Math.min(...values);
                const rawMax = Math.max(...values);
                const minValue = this.chartView === 'sell' ? Math.min(rawMin, 0) : Math.max(0, rawMin - Math.max((rawMax - rawMin) * 0.08, 1));
                const maxValue = Math.max(rawMax + Math.max((rawMax - rawMin) * 0.08, 1), minValue + 1);
                return { minCost, maxCost, minValue, maxValue };
            },
            chartX(point) {
                const { minCost, maxCost } = this.chartScale();
                const span = Math.max(maxCost - minCost, 1);
                return 78 + (((Number(point.cost_cents || 0) - minCost) / span) * 534);
            },
            chartY(point) {
                const { minValue, maxValue } = this.chartScale();
                const span = Math.max(maxValue - minValue, 1);
                return 196 - (((this.chartValue(point) - minValue) / span) * 180);
            },
            polylineFor(points) {
                if (! points.length) return '';
                return points.map((point) => this.chartX(point) + ',' + this.chartY(point)).join(' ');
            },
            chartViewLabel() {
                return { sell: 'Selling price', margin: 'Gross margin', markup: 'Markup' }[this.chartView] || 'Selling price';
            },
            chartMinCostLabel() {
                return this.money(this.chartScale().minCost);
            },
            chartMaxCostLabel() {
                return this.money(this.chartScale().maxCost);
            },
            chartMidCostLabel() {
                const { minCost, maxCost } = this.chartScale();
                return this.money(Math.round((minCost + maxCost) / 2));
            },
            chartMinValueLabel() {
                return this.chartView === 'sell' ? this.money(this.chartScale().minValue) : this.chartScale().minValue.toFixed(1) + '%';
            },
            chartMaxValueLabel() {
                return this.chartView === 'sell' ? this.money(this.chartScale().maxValue) : this.chartScale().maxValue.toFixed(1) + '%';
            },
            chartMidValueLabel() {
                const { minValue, maxValue } = this.chartScale();
                const mid = (minValue + maxValue) / 2;
                return this.chartView === 'sell' ? this.money(Math.round(mid)) : mid.toFixed(1) + '%';
            },
            inspectLabel(point) {
                return 'Cost ' + this.money(point.cost_cents) + ', sell ' + this.money(point.sell_cents);
            },
            get baselinePolyline() {
                return this.polylineFor(this.baselineCurve || []);
            },
            get adjustedPolyline() {
                return this.polylineFor(this.curve || []);
            },
            get activePolyline() {
                return this.polylineFor(this.activeCurve || []);
            },
        };
    };
</script>
