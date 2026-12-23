@php
    $partsPricingMatrices = collect($settings->partsMatrices())->map(fn (array $matrix): array => [
        'key' => $matrix['key'],
        'name' => $matrix['name'],
        'pricing_method' => $matrix['pricing_method'] ?? 'matrix',
        'pricing_revision' => $matrix['pricing_revision'] ?? 1,
        'target_gross_margin' => $matrix['target_gross_margin'] ?? '45.00',
        'progressive_points' => $matrix['progressive_points'] ?? \App\Ark\Operations\PartsPricing\PartsPricingPresets::find('lugsnplugs-recommended')['points'],
        'gross_profit_adjustment' => $matrix['gross_profit_adjustment'] ?? '100.00',
        'rows' => $matrix['rows'] ?? [],
    ])->values();
    $partsPricingDraft = $settings->parts_pricing_draft;
    $partsPricingPresets = \App\Ark\Operations\PartsPricing\PartsPricingPresets::all();
    $partsCategoryPolicies = $settings->categoryPolicies();
    $partsCategoryDraft = $settings->categoryPolicyDraft();
    $partsCategoryDraftSaved = is_array($settings->parts_category_pricing_draft);
    $partsPricingDefaultMatrix = $settings->defaultPartsMatrix();
    $partsPricingActiveMethod = $partsPricingDefaultMatrix['pricing_method'] ?? 'matrix';
@endphp

<style>
    .ops-parts-pricing-status {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem 1rem;
        align-items: center;
    }
    .ops-parts-pricing-chart {
        width: 100%;
        height: auto;
        color: var(--tblr-primary, #206bc4);
    }
    .ops-parts-pricing-chart text {
        fill: var(--tblr-secondary);
        font-size: 11px;
    }
    .ops-parts-pricing-chart .axis {
        stroke: var(--tblr-border-color);
        stroke-width: 1;
    }
    .ops-parts-pricing-chart .baseline {
        fill: none;
        stroke: var(--tblr-secondary);
        stroke-width: 2;
        stroke-dasharray: 4 3;
    }
    .ops-parts-pricing-chart .adjusted {
        fill: none;
        stroke: currentColor;
        stroke-width: 2.5;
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
            <div class="subheader">Parts Pricing</div>
            <div class="ops-parts-pricing-status small">
                <span>Active: <strong x-text="activeStrategyLabel()"></strong></span>
                <span>Draft: <strong x-text="draftStrategyLabel()"></strong></span>
            </div>
        </div>
        <div class="small text-secondary" x-text="statusText" role="status"></div>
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
        <summary class="fw-medium">How parts pricing works</summary>
        <div class="small text-secondary mt-2">
            <p class="mb-2">Markup is gross profit divided by acquisition cost. Margin is gross profit divided by selling price. A part that costs $100 and sells for $150 has a 50% markup and a 33.3% margin.</p>
            <p class="mb-2">Parts Matrix uses cost brackets. Target Gross Margin aims for one margin on every part. Progressive Pricing follows reference prices, so nearby costs do not jump at a bracket edge.</p>
            <p class="mb-0">Save Draft keeps a proposal. Activate Pricing changes new work only. Existing repair orders keep their stored prices. Traditional matrix shops can stay on Pricing Rules and ignore Categories and Compare.</p>
        </div>
    </details>

    <div class="alert alert-danger mt-3" role="alert" x-show="errors.length" x-cloak>
        <template x-for="error in errors" :key="error">
            <div x-text="error"></div>
        </template>
    </div>

    <section id="parts-pricing-panel-rules" role="tabpanel" aria-labelledby="parts-pricing-tab-rules" x-show="pricingTab === 'rules'" data-parts-pricing-rules>
        <p class="text-secondary small">Select a pricing group, then choose its method. Only the controls for that method are shown.</p>

        <div class="mb-3">
            @include('operations.settings.partials.parts-matrices-panel', ['partsMatricesEmbedded' => true])
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-pricing-method">Pricing Method</label>
                <select id="parts-pricing-method" class="form-select" x-model="method" @change="queuePreview()">
                    <option value="matrix">Parts Matrix</option>
                    <option value="target_gross_margin">Target Gross Margin</option>
                    <option value="progressive">Progressive Pricing</option>
                </select>
            </div>
            <div class="col-12 col-md-4" x-show="method === 'progressive'" x-cloak>
                <label class="form-label" for="parts-pricing-preset">Preset</label>
                <div class="input-group">
                    <select id="parts-pricing-preset" class="form-select" x-model="presetKey">
                        <option value="">Select a preset</option>
                        <template x-for="preset in presets" :key="preset.key">
                            <option :value="preset.key" x-text="preset.name"></option>
                        </template>
                    </select>
                    <button type="button" class="btn btn-outline-secondary" @click="loadPreset()">Load</button>
                </div>
            </div>
        </div>

        <p class="small text-secondary mb-2" x-show="method === 'matrix'">Parts Matrix is the traditional editor. Markup is what you set. Margin is calculated from that markup. Bracket edits save to live matrix policy.</p>

        <div class="row g-3 mt-1" x-show="method === 'target_gross_margin'" x-cloak>
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-pricing-target-margin">Target Gross Margin</label>
                <div class="input-group">
                    <input id="parts-pricing-target-margin" class="form-control" inputmode="decimal" x-model="targetMargin" @input="queuePreview()">
                    <span class="input-group-text">%</span>
                </div>
                <div class="form-hint">A $100 part at 40% margin sells for $166.67. Margin is not markup.</div>
            </div>
        </div>

        <div class="mt-3" x-show="method === 'progressive'" x-cloak>
            <p class="small text-secondary">Reference points are example selling prices at selected costs. ARK interpolates between them. They are not brackets.</p>
            <div class="row g-3 align-items-end mb-2">
                <div class="col-12 col-md-7">
                    <label class="form-label" for="parts-pricing-adjustment">Gross profit adjustment</label>
                    <div class="input-group">
                        <input id="parts-pricing-adjustment" class="form-control" inputmode="decimal" x-model="adjustment" @input="queuePreview()">
                        <span class="input-group-text">%</span>
                    </div>
                    <div class="form-hint" x-text="adjustmentHelp()"></div>
                </div>
                <div class="col-12 col-md-5 text-md-end">
                    <button type="button" class="btn btn-outline-secondary" @click="addPoint()">Add reference point</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Acquisition cost</th>
                            <th>Baseline sell</th>
                            <th>Adjusted sell</th>
                            <th>Gross profit</th>
                            <th>Gross margin</th>
                            <th>Markup</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(point, index) in points" :key="index">
                            <tr>
                                <td><input class="form-control form-control-sm" inputmode="decimal" x-model="point.cost" @input="queuePreview()" :aria-label="'Acquisition cost ' + (index + 1)"></td>
                                <td><input class="form-control form-control-sm" inputmode="decimal" x-model="point.sell" @input="queuePreview()" :aria-label="'Baseline selling price ' + (index + 1)"></td>
                                <td x-text="adjustedSell(point)"></td>
                                <td x-text="adjustedProfit(point)"></td>
                                <td x-text="adjustedMargin(point)"></td>
                                <td x-text="adjustedMarkup(point)"></td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="removePoint(index)" :disabled="points.length <= 2">Remove</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="mt-3" x-show="curve.length" x-cloak>
                <div class="d-flex flex-wrap justify-content-between gap-2 small mb-1">
                    <span>Selling price by acquisition cost</span>
                    <span class="text-secondary">Dashed line is the baseline curve. Solid line is the adjusted selling price.</span>
                </div>
                <svg class="ops-parts-pricing-chart" viewBox="0 0 560 280" role="img" aria-label="Progressive selling price chart with acquisition cost and selling price axes">
                    <line class="axis" x1="52" y1="16" x2="52" y2="236"></line>
                    <line class="axis" x1="52" y1="236" x2="540" y2="236"></line>
                    <text x="8" y="20" x-text="chartMaxSellLabel()"></text>
                    <text x="8" y="128" x-text="chartMidSellLabel()"></text>
                    <text x="8" y="236">$0</text>
                    <text x="52" y="258">$0</text>
                    <text x="286" y="258" x-text="chartMidCostLabel()"></text>
                    <text x="500" y="258" x-text="chartMaxCostLabel()"></text>
                    <text x="250" y="274">Acquisition cost</text>
                    <text transform="translate(14 160) rotate(-90)">Selling price</text>
                    <polyline class="baseline" :points="baselinePolyline"></polyline>
                    <polyline class="adjusted" :points="adjustedPolyline"></polyline>
                </svg>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-outline-secondary" @click="saveDraft()">Save Draft</button>
            <button type="button" class="btn btn-outline-primary" @click="setPricingTab('review')">Review & Activate</button>
        </div>
    </section>

    <section id="parts-pricing-panel-categories" role="tabpanel" aria-labelledby="parts-pricing-tab-categories" x-show="pricingTab === 'categories'" x-cloak>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <p class="text-secondary small mb-0">Inherited categories follow the assigned pricing group. Dedicated rules override that group for matching parts.</p>
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="classificationHelp = !classificationHelp" :aria-expanded="classificationHelp.toString()">How classification works</button>
        </div>
        <div class="alert alert-info" x-show="classificationHelp" x-cloak>
            ARK classifies parts from the assigned matrix, supplier details, and the part description already on the line. Advisors do not enter a category. Unconfigured categories keep the assigned group’s pricing.
        </div>

        <div class="table-responsive mb-3" x-show="!editingCategoryKey">
            <table class="table table-sm align-middle">
                <caption class="visually-hidden">Category pricing policies</caption>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Active rule</th>
                        <th>Draft rule</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="category in categoryDraft" :key="category.key">
                        <tr>
                            <td x-text="category.name"></td>
                            <td x-text="activeCategoryLabel(category.key)"></td>
                            <td>
                                <span x-text="draftCategoryLabel(category)"></span>
                                <span class="badge bg-secondary-lt ms-1" x-text="category.policy === 'inherit' || !category.enabled ? 'Inherited' : 'Dedicated'"></span>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="editCategory(category.key)">Edit</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="card card-sm mb-3" x-show="editingCategory()" x-cloak>
            <div class="card-header">
                <div class="fw-medium" x-text="editingCategory()?.name"></div>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="parts-category-edit-policy">Draft rule</label>
                    <select id="parts-category-edit-policy" class="form-select" :value="editingCategory()?.policy" @change="updateEditingCategory('policy', $event.target.value)">
                        <option value="inherit">Inherit assigned matrix</option>
                        <option value="matrix">Parts Matrix</option>
                        <option value="target_gross_margin">Target Gross Margin</option>
                        <option value="progressive">Progressive Pricing</option>
                        <option value="preserve_historical">Preserve historical prices</option>
                    </select>
                </div>
                <template x-if="editingCategory()?.policy === 'matrix'">
                    <div class="mb-3">
                        <label class="form-label" for="parts-category-edit-markup">Markup</label>
                        <div class="input-group">
                            <input id="parts-category-edit-markup" class="form-control" inputmode="decimal" :value="editingCategory()?.markup_percentage" @input="updateEditingCategory('markup_percentage', $event.target.value)">
                            <span class="input-group-text">%</span>
                        </div>
                        <div class="form-hint">Leave blank to keep the assigned matrix brackets.</div>
                    </div>
                </template>
                <template x-if="editingCategory()?.policy === 'target_gross_margin'">
                    <div class="mb-3">
                        <label class="form-label" for="parts-category-edit-margin">Target gross margin</label>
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
                            <label class="form-label" for="parts-category-edit-adjustment">Gross profit adjustment</label>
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
                                        <th>Acquisition cost</th>
                                        <th>Baseline sell</th>
                                        <th>Adjusted sell</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(point, pointIndex) in (editingCategory()?.progressive_points || [])" :key="'edit-point-' + pointIndex">
                                        <tr>
                                            <td><input class="form-control form-control-sm" :id="'parts-category-edit-cost-' + pointIndex" inputmode="decimal" :value="point.cost" @input="updateEditingPoint(pointIndex, 'cost', $event.target.value)" :aria-label="'Acquisition cost ' + (pointIndex + 1)"></td>
                                            <td><input class="form-control form-control-sm" :id="'parts-category-edit-sell-' + pointIndex" inputmode="decimal" :value="point.sell" @input="updateEditingPoint(pointIndex, 'sell', $event.target.value)" :aria-label="'Baseline selling price ' + (pointIndex + 1)"></td>
                                            <td x-text="categoryAdjustedSell(point)"></td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="removeEditingPoint(pointIndex)" :disabled="(editingCategory()?.progressive_points || []).length <= 2">Remove</button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="addEditingPoint()">Add reference point</button>
                    </div>
                </template>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" @click="editingCategoryKey = null">Done</button>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-category-custom-name">Add a category</label>
                <input id="parts-category-custom-name" class="form-control" x-model="customCategoryName" placeholder="Category name">
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label" for="parts-category-custom-keywords">Classification keywords</label>
                <input id="parts-category-custom-keywords" class="form-control" x-model="customCategoryKeywords" placeholder="Optional keywords, comma separated">
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end">
                <button type="button" class="btn btn-outline-secondary" @click="addCustomCategory()">Add category</button>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary" @click="saveCategoryDraft()">Save Draft</button>
            <button type="button" class="btn btn-outline-primary" @click="setPricingTab('review')">Review & Activate</button>
        </div>
    </section>

    <section id="parts-pricing-panel-compare" role="tabpanel" aria-labelledby="parts-pricing-tab-compare" x-show="pricingTab === 'compare'" x-cloak>
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-pricing-preview-cost">Price Preview</label>
                <div class="input-group">
                    <span class="input-group-text">$</span>
                    <input id="parts-pricing-preview-cost" class="form-control" inputmode="decimal" x-model="previewCost" @input="queuePreview()">
                </div>
            </div>
            <div class="col-12 col-md-8">
                <dl class="row mb-0 small">
                    <dt class="col-6 col-md-4">Acquisition cost</dt>
                    <dd class="col-6 col-md-8" x-text="money(preview?.acquisition_cost_cents)"></dd>
                    <dt class="col-6 col-md-4">Selling price</dt>
                    <dd class="col-6 col-md-8" x-text="money(preview?.suggested_price_cents)"></dd>
                    <dt class="col-6 col-md-4">Gross profit</dt>
                    <dd class="col-6 col-md-8" x-text="money(preview?.gross_profit_cents)"></dd>
                    <dt class="col-6 col-md-4">Gross margin</dt>
                    <dd class="col-6 col-md-8" x-text="percent(preview?.margin_percentage)"></dd>
                    <dt class="col-6 col-md-4">Markup</dt>
                    <dd class="col-6 col-md-8" x-text="percent(preview?.markup_percentage)"></dd>
                    <dt class="col-6 col-md-4">Pricing configuration</dt>
                    <dd class="col-6 col-md-8" x-text="configurationLabel()"></dd>
                </dl>
            </div>
        </div>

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
                    <option value="completed_sold">Completed sold work</option>
                    <option value="posted_sales">Posted sales</option>
                    <option value="payment_based">Payment-based collected work</option>
                </select>
            </div>
        </div>

        <details class="mt-3">
            <summary>Advanced comparison controls</summary>
            <div class="row g-3 mt-1">
                <div class="col-12 col-md-4">
                    <label class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" x-model="repriceOverrides">
                        <span class="form-check-label">Reprice historical overrides</span>
                    </label>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="parts-pricing-compare-target-margin">Target gross margin</label>
                    <div class="input-group">
                        <input id="parts-pricing-compare-target-margin" class="form-control" inputmode="decimal" x-model="targetMargin">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="parts-pricing-recommend-margin">Blended margin target</label>
                    <div class="input-group">
                        <input id="parts-pricing-recommend-margin" class="form-control" inputmode="decimal" x-model="targetBlend" placeholder="Optional">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="parts-pricing-recommend-scope">Blended target applies to</label>
                    <select id="parts-pricing-recommend-scope" class="form-select" x-model="targetScope">
                        <option value="repriceable_retail">Repriceable retail parts</option>
                        <option value="entire_population">Entire simulated population</option>
                    </select>
                </div>
                <div class="col-12">
                    <a href="{{ route('operations.owner.parts-matrix-tune') }}">Matrix tune assistant</a>
                    <span class="small text-secondary"> reviews traditional bracket changes from closed part-line history.</span>
                </div>
            </div>
        </details>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-primary" @click="compare()" :disabled="comparing">
                <span x-text="comparing ? 'Comparing…' : 'Compare scenarios'"></span>
            </button>
            <button type="button" class="btn btn-outline-secondary" @click="saveSelectedDraft()" :disabled="!selectedScenario()?.draftable">Save selected as draft</button>
        </div>

        <div class="mt-4" x-show="comparison" x-cloak>
            <div class="small text-secondary mb-2" x-text="comparisonSummary()"></div>
            <div class="small text-secondary mb-2" x-text="comparison?.population_note || ''"></div>

            <dl class="row small mb-3">
                <dt class="col-7">Comparison population</dt>
                <dd class="col-5" x-text="populationCountLabel()"></dd>
                <dt class="col-7">Total parts revenue</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.total_revenue_cents)"></dd>
                <dt class="col-7">Eligible revenue</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.eligible_revenue_cents)"></dd>
                <dt class="col-7">Excluded revenue</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.excluded_revenue_cents)"></dd>
                <dt class="col-7">Preserved selling prices</dt>
                <dd class="col-5" x-text="preservedPopulationLabel()"></dd>
                <dt class="col-7">Known acquisition cost</dt>
                <dd class="col-5" x-text="money(comparison?.comparison_population?.known_acquisition_cost_cents)"></dd>
                <dt class="col-7">Unposted paid-close work</dt>
                <dd class="col-5" x-text="unpostedPaidCloseLabel()"></dd>
                <dt class="col-7">Payment-status paid lines</dt>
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
                    <caption class="visually-hidden">Profitability on the eligible comparison population</caption>
                    <thead>
                        <tr>
                            <th>Scenario</th>
                            <th>Eligible revenue</th>
                            <th>Known cost</th>
                            <th>Verified profit</th>
                            <th>Gross margin</th>
                            <th>Vs historical</th>
                            <th>Vs active</th>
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
                    <caption class="visually-hidden">Total, eligible, excluded, and preserved revenue by scenario</caption>
                    <thead>
                        <tr>
                            <th>Scenario</th>
                            <th>Total revenue</th>
                            <th>Eligible revenue</th>
                            <th>Excluded revenue</th>
                            <th>Preserved sales</th>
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
                    <dt class="col-7">Total parts revenue</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.total_revenue_cents)"></dd>
                    <dt class="col-7">Eligible revenue</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.eligible_revenue_cents)"></dd>
                    <dt class="col-7">Excluded revenue</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.excluded_revenue_cents)"></dd>
                    <dt class="col-7">Preserved selling prices</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.preserved_revenue_cents)"></dd>
                    <dt class="col-7">Known acquisition cost</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.known_acquisition_cost_cents)"></dd>
                    <dt class="col-7">Verified gross profit</dt>
                    <dd class="col-5" x-text="money(selectedScenario()?.verified_gross_profit_cents)"></dd>
                    <dt class="col-7">Weighted gross margin</dt>
                    <dd class="col-5" x-text="percent(selectedScenario()?.weighted_gross_margin)"></dd>
                    <dt class="col-7">Average repair order impact</dt>
                    <dd class="col-5" x-text="signedMoney(selectedScenario()?.average_repair_order_delta_cents)"></dd>
                    <dt class="col-7">Median repair order impact</dt>
                    <dd class="col-5" x-text="signedMoney(selectedScenario()?.median_repair_order_delta_cents)"></dd>
                    <dt class="col-7">Repair orders increased</dt>
                    <dd class="col-5" x-text="selectedScenario()?.repair_orders_more_expensive"></dd>
                    <dt class="col-7">Repair orders decreased</dt>
                    <dd class="col-5" x-text="selectedScenario()?.repair_orders_cheaper"></dd>
                    <dt class="col-7">Repair orders unchanged</dt>
                    <dd class="col-5" x-text="selectedScenario()?.repair_orders_unchanged"></dd>
                </dl>

                <div class="table-responsive mb-3" x-show="(selectedScenario()?.by_category || []).length">
                    <table class="table table-sm align-middle">
                        <caption class="visually-hidden">Category performance for the selected scenario</caption>
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Lines</th>
                                <th>Simulated revenue</th>
                                <th>Verified profit</th>
                                <th>Vs historical</th>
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
                                <div class="progress" style="height: 8px;" role="img" :aria-label="bucketLabel(bucket.bucket) + ': ' + bucket.count + ' repair orders'">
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
                                <div class="progress" style="height: 8px;" role="img" :aria-label="range.label + ' change ' + signedMoney(range.delta_cents)">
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
                                <th>Historical sales</th>
                                <th>Scenario sales</th>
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
        <p class="text-secondary small">Review the proposed strategy before anything goes live. Saving a draft does not change prices.</p>
        <dl class="row small mb-3">
            <dt class="col-sm-4">Active general pricing</dt>
            <dd class="col-sm-8" x-text="activeStrategyLabel()"></dd>
            <dt class="col-sm-4">Proposed general pricing</dt>
            <dd class="col-sm-8" x-text="proposedStrategyLabel()"></dd>
            <dt class="col-sm-4">Saved general draft</dt>
            <dd class="col-sm-8" x-text="draft ? 'Saved. Active pricing is unchanged.' : 'No saved general draft.'"></dd>
            <dt class="col-sm-4">Category exceptions</dt>
            <dd class="col-sm-8" x-text="categoryReviewLabel()"></dd>
            <dt class="col-sm-4">Activation scope</dt>
            <dd class="col-sm-8">New work only. Existing repair orders keep stored prices. RepairPal, warranty, and other restricted channels keep their billing rules.</dd>
        </dl>

        <div class="mb-3">
            <div class="fw-medium mb-2">Dedicated category rules in this proposal</div>
            <ul class="small mb-0" x-show="dedicatedDraftCategories().length">
                <template x-for="category in dedicatedDraftCategories()" :key="'review-' + category.key">
                    <li><span x-text="category.name"></span>: <span x-text="draftCategoryLabel(category)"></span></li>
                </template>
            </ul>
            <div class="small text-secondary" x-show="!dedicatedDraftCategories().length">No dedicated category rules. Categories inherit the assigned pricing group.</div>
        </div>

        <div class="mb-3" x-show="comparison?.scenarios?.progressive_toward_target?.ok || comparison?.scenarios?.category_strategy?.ok">
            <div class="fw-medium mb-1">Latest comparison</div>
            <div class="small" x-text="reviewImpactLabel()"></div>
        </div>

        <div class="mb-3">
            <label class="form-check">
                <input class="form-check-input" type="checkbox" x-model="activateGeneral">
                <span class="form-check-label">Activate general pricing for <span x-text="currentMatrix()?.name || 'the selected group'"></span></span>
            </label>
            <label class="form-check">
                <input class="form-check-input" type="checkbox" x-model="activateCategories">
                <span class="form-check-label">Activate category policies</span>
            </label>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary" @click="saveReviewedDrafts()">Save Draft</button>
            <button type="button" class="btn btn-primary" @click="activateReviewed()" :disabled="!activateGeneral && !activateCategories">Activate Pricing</button>
        </div>
    </section>
</div>

<script>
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
            matrixKey: (draft && draft.key) ? draft.key : (matrices[0]?.key || ''),
            method: 'matrix',
            targetMargin: '45.00',
            points: [],
            adjustment: '100.00',
            presetKey: '',
            previewCost: '100.00',
            preview: null,
            curve: [],
            baselineCurve: [],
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
                { key: 'actual_historical', short: 'Historical actual' },
                { key: 'current_matrix', short: 'Active pricing' },
                { key: 'progressive', short: 'Draft general' },
                { key: 'category_strategy', short: 'Draft categories' },
                { key: 'category_strategy_preserve_overrides', short: 'Keep overrides' },
                { key: 'target_gross_margin', short: 'Target margin' },
                { key: 'progressive_toward_target', short: 'Blended target' },
            ],
            chartMetrics: [],
            init() {
                this.chartMetrics = [
                    { key: 'revenue', label: 'Eligible parts revenue', format: (scenario) => this.money(scenario?.eligible_revenue_cents), width: (scenario) => this.metricWidth(scenario?.eligible_revenue_cents, 'eligible_revenue_cents') },
                    { key: 'profit', label: 'Verified gross profit', format: (scenario) => this.money(scenario?.verified_gross_profit_cents), width: (scenario) => this.metricWidth(scenario?.verified_gross_profit_cents, 'verified_gross_profit_cents') },
                    { key: 'margin', label: 'Weighted gross margin', format: (scenario) => this.percent(scenario?.weighted_gross_margin), width: (scenario) => this.metricWidth(scenario?.weighted_gross_margin, 'weighted_gross_margin') },
                ];
                if (draft && draft.key) {
                    this.matrixKey = draft.key;
                }
                this.loadMatrix();
                if (draft && draft.key) {
                    this.applyDraft(draft);
                }
                this.activateGeneral = Boolean(draft && draft.key);
                window.addEventListener('ark:parts-matrix-selected', (event) => {
                    const key = event.detail?.key;
                    if (! key || key === this.matrixKey) return;
                    this.matrixKey = key;
                    this.loadMatrix();
                    if (draft && draft.key === key) this.applyDraft(draft);
                });
                this.$nextTick(() => {
                    const tab = document.querySelector('[data-parts-matrix-tab="' + this.matrixKey + '"]');
                    if (tab) tab.click();
                });
                this.queuePreview();
            },
            setPricingTab(tab) {
                this.pricingTab = tab;
                const url = new URL(window.location.href);
                url.searchParams.set('parts-tab', tab);
                window.history.replaceState({}, '', url);
            },
            methodLabel(method) {
                return { matrix: 'Parts Matrix', target_gross_margin: 'Target Gross Margin', progressive: 'Progressive Pricing' }[method] || method;
            },
            activeStrategyLabel() {
                const matrix = this.matrices.find((item) => item.key === (this.strategy.defaultKey || this.matrixKey)) || this.currentMatrix();
                return (matrix?.name || this.strategy.defaultName || 'Parts') + ' · ' + this.methodLabel(matrix?.pricing_method || this.strategy.activeMethod || 'matrix');
            },
            draftStrategyLabel() {
                if (draft && draft.key) {
                    const matrix = this.matrices.find((item) => item.key === draft.key);
                    return (matrix?.name || draft.key) + ' · ' + this.methodLabel(draft.pricing_method) + ' unpublished';
                }
                if (this.categoryDraftSaved) return 'Category draft saved';
                return 'None';
            },
            proposedStrategyLabel() {
                return (this.currentMatrix()?.name || 'Pricing') + ' · ' + this.methodLabel(this.method);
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
                this.queuePreview();
            },
            applyDraft(nextDraft) {
                this.method = nextDraft.pricing_method || this.method;
                this.targetMargin = nextDraft.target_gross_margin || this.targetMargin;
                this.points = (nextDraft.progressive_points || this.points).map((point) => ({ ...point }));
                this.adjustment = nextDraft.gross_profit_adjustment || this.adjustment;
                this.queuePreview();
            },
            loadPreset() {
                const preset = this.presets.find((item) => item.key === this.presetKey);
                if (! preset) return;
                this.method = 'progressive';
                this.points = preset.points.map((point) => ({ ...point }));
                this.adjustment = '100.00';
                this.statusText = 'Preset loaded. Save Draft to keep this proposal.';
                this.queuePreview();
            },
            payload() {
                const matrix = this.currentMatrix() || {};
                return {
                    key: matrix.key,
                    name: matrix.name,
                    rows: matrix.rows || [],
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
                    acquisition_cost: this.previewCost,
                    matrix: this.payload(),
                });
                if (! response.ok) {
                    this.errors = payload.errors || [payload.message || 'Preview could not be calculated.'];
                    this.preview = null;
                    this.curve = [];
                    this.baselineCurve = [];
                    return;
                }
                this.errors = [];
                this.preview = payload.preview;
                this.curve = payload.curve || [];
                if (this.method === 'progressive' && String(this.adjustment) !== '100.00' && String(this.adjustment) !== '100') {
                    const baseline = await this.post('/app/settings/shop/parts-pricing/preview', {
                        acquisition_cost: this.previewCost,
                        matrix: { ...this.payload(), gross_profit_adjustment: '100.00' },
                    });
                    this.baselineCurve = baseline.response.ok ? (baseline.payload.curve || []) : this.curve;
                } else {
                    this.baselineCurve = this.curve;
                }
            },
            async saveDraft() {
                const { response, payload } = await this.post(`/app/settings/shop/parts-pricing/${this.matrixKey}/draft`, this.payload());
                this.statusText = response.ok ? (payload.message || 'Draft saved.') : 'Draft was not saved.';
                this.errors = response.ok ? [] : (payload.errors?.parts_pricing || payload.errors || [payload.message]);
                if (response.ok) {
                    this.draft = payload.draft || this.payload();
                    this.activateGeneral = true;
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
                    if (payload.policy === 'inherit') {
                        payload.enabled = false;
                    } else {
                        payload.enabled = true;
                    }
                    return payload;
                });
            },
            policyDetail(policy) {
                if (! policy || ! policy.enabled || policy.policy === 'inherit') {
                    return 'Inherit assigned matrix';
                }
                if (policy.policy === 'matrix') {
                    const markup = policy.markup_percentage || policy.rows?.[0]?.markup_percentage;
                    return markup ? 'Parts Matrix · ' + markup + '% markup' : 'Parts Matrix';
                }
                if (policy.policy === 'target_gross_margin') {
                    return 'Target Gross Margin' + (policy.target_gross_margin ? ' · ' + policy.target_gross_margin + '%' : '');
                }
                if (policy.policy === 'progressive') {
                    return 'Progressive Pricing';
                }
                if (policy.policy === 'preserve_historical') {
                    return 'Preserve historical prices';
                }
                return policy.policy;
            },
            activeCategoryLabel(key) {
                return this.policyDetail(this.activeCategoryPolicies.find((item) => item.key === key));
            },
            draftCategoryLabel(category) {
                return this.policyDetail(category);
            },
            dedicatedDraftCategories() {
                return this.categoryDraft.filter((category) => category.enabled && category.policy !== 'inherit');
            },
            categoryReviewLabel() {
                const dedicated = this.dedicatedDraftCategories();
                if (! dedicated.length) return this.categoryDraftSaved ? 'Draft saved. All categories inherit.' : 'No category draft.';
                return dedicated.length + ' dedicated rule' + (dedicated.length === 1 ? '' : 's') + (this.categoryDraftSaved ? ' in the saved draft.' : ' not yet saved.');
            },
            editCategory(key) {
                this.editingCategoryKey = key;
                const category = this.editingCategory();
                if (category && category.policy === 'progressive' && !(category.progressive_points || []).length) {
                    category.progressive_points = this.points.map((point) => ({ ...point }));
                    category.gross_profit_adjustment = category.gross_profit_adjustment || '100.00';
                }
            },
            editingCategory() {
                return this.categoryDraft.find((category) => category.key === this.editingCategoryKey) || null;
            },
            updateEditingCategory(field, value) {
                const category = this.editingCategory();
                if (! category) return;
                category[field] = value;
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
            },
            addEditingPoint() {
                const category = this.editingCategory();
                if (! category) return;
                category.progressive_points = [...(category.progressive_points || []), { cost: '', sell: '' }];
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
            categoryAdjustedSell(point) {
                const cost = Number(point.cost);
                const sell = Number(point.sell);
                const adjustment = Number(this.editingCategory()?.gross_profit_adjustment || '100.00');
                if (! Number.isFinite(cost) || ! Number.isFinite(sell) || ! Number.isFinite(adjustment)) return '—';
                return '$' + (cost + ((sell - cost) * (adjustment / 100))).toFixed(2);
            },
            removeEditingPoint(index) {
                const category = this.editingCategory();
                if (! category || (category.progressive_points || []).length <= 2) return;
                category.progressive_points.splice(index, 1);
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
            adjustmentHelp() {
                const value = Number(this.adjustment);
                if (! Number.isFinite(value)) {
                    return '100% keeps baseline gross profit dollars. This is not a markup or margin.';
                }
                const delta = (value - 100).toFixed(2).replace(/\.00$/, '');
                const sampleCost = 100;
                const sampleBaselineSell = 185;
                const sampleProfit = sampleBaselineSell - sampleCost;
                const adjustedProfit = sampleProfit * (value / 100);
                const adjustedSell = sampleCost + adjustedProfit;
                if (value === 100) {
                    return '100% keeps baseline gross profit dollars. A $100 part with $85 baseline profit still sells for $185. This is not a markup or margin.';
                }
                const direction = value > 100 ? 'adds ' + delta + '%' : 'keeps ' + value + '%';
                return value + '% ' + direction + ' of baseline gross profit dollars. A $100 part with $85 baseline profit would sell for $' + adjustedSell.toFixed(2) + '. This is not a ' + value + '% markup or margin.';
            },
            adjustedSellValue(point) {
                const cost = Number(point.cost);
                const sell = Number(point.sell);
                const adjustment = Number(this.adjustment);
                if (! Number.isFinite(cost) || ! Number.isFinite(sell) || ! Number.isFinite(adjustment)) return null;
                return cost + ((sell - cost) * (adjustment / 100));
            },
            adjustedSell(point) {
                const value = this.adjustedSellValue(point);
                return value === null ? '—' : '$' + value.toFixed(2);
            },
            adjustedProfit(point) {
                const cost = Number(point.cost);
                const sell = this.adjustedSellValue(point);
                if (! Number.isFinite(cost) || sell === null) return '—';
                return '$' + (sell - cost).toFixed(2);
            },
            adjustedMargin(point) {
                const cost = Number(point.cost);
                const sell = this.adjustedSellValue(point);
                if (sell === null || sell <= 0) return '—';
                return (((sell - cost) / sell) * 100).toFixed(1) + '%';
            },
            adjustedMarkup(point) {
                const cost = Number(point.cost);
                const sell = this.adjustedSellValue(point);
                if (! Number.isFinite(cost) || cost <= 0 || sell === null) return '—';
                return (((sell - cost) / cost) * 100).toFixed(1) + '%';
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
            chartScale() {
                const points = [...(this.baselineCurve || []), ...(this.curve || [])];
                const maxCost = Math.max(...points.map((point) => Number(point.cost_cents || 0)), 1);
                const maxSell = Math.max(...points.map((point) => Number(point.sell_cents || 0)), 1);
                return { maxCost, maxSell };
            },
            polylineFor(points) {
                if (! points.length) return '';
                const { maxCost, maxSell } = this.chartScale();
                return points.map((point) => {
                    const x = 52 + ((Number(point.cost_cents || 0) / maxCost) * 488);
                    const y = 236 - ((Number(point.sell_cents || 0) / maxSell) * 220);
                    return x + ',' + y;
                }).join(' ');
            },
            chartMaxCostLabel() {
                return this.money(this.chartScale().maxCost);
            },
            chartMaxSellLabel() {
                return this.money(this.chartScale().maxSell);
            },
            chartMidCostLabel() {
                return this.money(Math.round(this.chartScale().maxCost / 2));
            },
            chartMidSellLabel() {
                return this.money(Math.round(this.chartScale().maxSell / 2));
            },
            get baselinePolyline() {
                return this.polylineFor(this.baselineCurve || []);
            },
            get adjustedPolyline() {
                return this.polylineFor(this.curve || []);
            },
        };
    };
</script>
