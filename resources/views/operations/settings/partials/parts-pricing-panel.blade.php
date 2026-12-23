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
@endphp

<div
    class="mb-4"
    data-settings-parts-pricing
    x-data="partsPricingPanel(@js($partsPricingMatrices), @js($partsPricingDraft), @js($partsPricingPresets), @js($partsCategoryPolicies), @js($partsCategoryDraft), @js($partsCategoryDraftSaved))"
>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="subheader">Parts Pricing</div>
            <div class="text-secondary small">Drafts stay inactive until you activate them. Activation applies to new work only.</div>
        </div>
        <div class="small text-secondary" x-text="statusText" role="status"></div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <label class="form-label" for="parts-pricing-matrix">Pricing category</label>
            <select id="parts-pricing-matrix" class="form-select" x-model="matrixKey" @change="loadMatrix()">
                <template x-for="matrix in matrices" :key="matrix.key">
                    <option :value="matrix.key" x-text="matrix.name"></option>
                </template>
            </select>
        </div>
        <div class="col-12 col-lg-4">
            <label class="form-label" for="parts-pricing-method">Pricing Method</label>
            <select id="parts-pricing-method" class="form-select" x-model="method" @change="queuePreview()">
                <option value="matrix">Parts Matrix</option>
                <option value="target_gross_margin">Target Gross Margin</option>
                <option value="progressive">Progressive Pricing</option>
            </select>
        </div>
        <div class="col-12 col-lg-4" x-show="method === 'progressive'" x-cloak>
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

    <div class="row g-3 mt-1" x-show="method === 'target_gross_margin'" x-cloak>
        <div class="col-12 col-md-4">
            <label class="form-label" for="parts-pricing-target-margin">Target Gross Margin</label>
            <div class="input-group">
                <input id="parts-pricing-target-margin" class="form-control" inputmode="decimal" x-model="targetMargin" @input="queuePreview()">
                <span class="input-group-text">%</span>
            </div>
        </div>
    </div>

    <div class="mt-3" x-show="method === 'progressive'" x-cloak>
        <div class="row g-3 align-items-end mb-2">
            <div class="col-12 col-md-6">
                <label class="form-label" for="parts-pricing-adjustment">Gross profit adjustment</label>
                <div class="input-group">
                    <input id="parts-pricing-adjustment" class="form-control" inputmode="decimal" x-model="adjustment" @input="queuePreview()">
                    <span class="input-group-text">%</span>
                </div>
                <div class="form-hint">100% keeps the curve. 90% keeps 90% of the baseline gross profit.</div>
            </div>
            <div class="col-12 col-md-6 text-md-end">
                <button type="button" class="btn btn-outline-secondary" @click="addPoint()">Add reference point</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th>Acquisition cost</th>
                        <th>Selling price</th>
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
                            <td><input class="form-control form-control-sm" inputmode="decimal" x-model="point.sell" @input="queuePreview()" :aria-label="'Selling price ' + (index + 1)"></td>
                            <td x-text="pointProfit(point)"></td>
                            <td x-text="pointMargin(point)"></td>
                            <td x-text="pointMarkup(point)"></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="removePoint(index)" :disabled="points.length <= 2">Remove</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div class="mt-2" x-show="curve.length" x-cloak>
            <div class="small text-secondary mb-1">Gross margin by acquisition cost</div>
            <svg viewBox="0 0 320 90" width="100%" height="90" role="img" aria-label="Gross margin curve preview">
                <polyline fill="none" stroke="currentColor" stroke-width="2" :points="curvePolyline"></polyline>
            </svg>
        </div>
    </div>

    <div class="row g-3 mt-2">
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

    <div class="alert alert-danger mt-3" role="alert" x-show="errors.length" x-cloak>
        <template x-for="error in errors" :key="error">
            <div x-text="error"></div>
        </template>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="button" class="btn btn-outline-secondary" @click="saveDraft()">Save Changes</button>
        <button type="button" class="btn btn-primary" @click="activate()">Activate</button>
    </div>

    <hr class="my-4">

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="subheader">Category pricing</div>
            <div class="text-secondary small">Review each category’s active policy, draft a change, and simulate the combined strategy before activation. Unconfigured categories inherit the assigned matrix. Markup is optional.</div>
        </div>
        <div class="small text-secondary" x-text="categoryDraftSaved ? 'Category draft saved. Active pricing is unchanged.' : 'No category draft.'"></div>
    </div>
    <div class="table-responsive mb-3">
        <table class="table table-sm align-middle">
            <caption class="visually-hidden">Category pricing policies</caption>
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Active policy</th>
                    <th>Draft policy</th>
                    <th>Enabled</th>
                    <th>Draft setting</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(category, index) in categoryDraft" :key="category.key">
                    <tr>
                        <td>
                            <div x-text="category.name"></div>
                            <div class="small text-secondary" x-text="category.notes || ''"></div>
                        </td>
                        <td x-text="activeCategoryLabel(category.key)"></td>
                        <td>
                            <label class="visually-hidden" :for="'parts-category-policy-' + category.key">Draft policy for <span x-text="category.name"></span></label>
                            <select class="form-select form-select-sm" :id="'parts-category-policy-' + category.key" x-model="category.policy" @change="syncCategoryEnabled(index)">
                                <option value="inherit">Inherit assigned matrix</option>
                                <option value="matrix">Parts Matrix</option>
                                <option value="target_gross_margin">Target Gross Margin</option>
                                <option value="progressive">Progressive Pricing</option>
                                <option value="preserve_historical">Preserve historical prices</option>
                            </select>
                        </td>
                        <td>
                            <label class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" x-model="category.enabled" :disabled="category.policy === 'inherit'">
                                <span class="form-check-label">Use draft policy</span>
                            </label>
                        </td>
                        <td>
                            <template x-if="category.policy === 'matrix'">
                                <div>
                                    <label class="form-label small mb-1" :for="'parts-category-markup-' + category.key">Markup</label>
                                    <div class="input-group input-group-sm">
                                        <input class="form-control" :id="'parts-category-markup-' + category.key" inputmode="decimal" x-model="category.markup_percentage" @input="syncCategoryMarkup(index)">
                                        <span class="input-group-text">%</span>
                                    </div>
                                    <div class="small text-secondary">Optional. Leave blank to keep assigned matrix brackets.</div>
                                </div>
                            </template>
                            <template x-if="category.policy === 'target_gross_margin'">
                                <div>
                                    <label class="form-label small mb-1" :for="'parts-category-margin-' + category.key">Target gross margin</label>
                                    <div class="input-group input-group-sm">
                                        <input class="form-control" :id="'parts-category-margin-' + category.key" inputmode="decimal" x-model="category.target_gross_margin">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </template>
                            <template x-if="category.policy === 'progressive'">
                                <div>
                                    <div class="small text-secondary mb-1">Dedicated progressive curve. Reference points interpolate selling price and avoid bracket cliffs.</div>
                                    <template x-for="(point, pointIndex) in (category.progressive_points || [])" :key="category.key + '-point-' + pointIndex">
                                        <div class="row g-1 mb-1">
                                            <div class="col-6">
                                                <label class="visually-hidden" :for="'parts-category-cost-' + category.key + '-' + pointIndex">Acquisition cost</label>
                                                <input class="form-control form-control-sm" :id="'parts-category-cost-' + category.key + '-' + pointIndex" inputmode="decimal" x-model="point.cost" placeholder="Cost">
                                            </div>
                                            <div class="col-6">
                                                <label class="visually-hidden" :for="'parts-category-sell-' + category.key + '-' + pointIndex">Selling price</label>
                                                <input class="form-control form-control-sm" :id="'parts-category-sell-' + category.key + '-' + pointIndex" inputmode="decimal" x-model="point.sell" placeholder="Sell">
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="category.policy === 'inherit' || category.policy === 'preserve_historical'">
                                <div class="small text-secondary">No extra advisor entry. Classification uses assigned matrices, supplier metadata, and the part description already on the line.</div>
                            </template>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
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
    <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-outline-secondary" @click="saveCategoryDraft()">Save category draft</button>
        <button type="button" class="btn btn-outline-primary" @click="compare()">Simulate combined strategy</button>
        <button type="button" class="btn btn-primary" @click="activateCategoryPolicies()">Activate category pricing</button>
    </div>

    <hr class="my-4">

    <div class="subheader">Scenario comparison</div>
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
        <div class="col-12 col-md-3 d-flex align-items-end">
            <label class="form-check mb-2">
                <input class="form-check-input" type="checkbox" x-model="repriceOverrides">
                <span class="form-check-label">Reprice historical overrides</span>
            </label>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="parts-pricing-compare-target-margin">Target gross margin</label>
            <div class="input-group">
                <input id="parts-pricing-compare-target-margin" class="form-control" inputmode="decimal" x-model="targetMargin">
                <span class="input-group-text">%</span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="parts-pricing-recommend-margin">Blended margin target</label>
            <div class="input-group">
                <input id="parts-pricing-recommend-margin" class="form-control" inputmode="decimal" x-model="targetBlend">
                <span class="input-group-text">%</span>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label" for="parts-pricing-recommend-scope">Blended target applies to</label>
            <select id="parts-pricing-recommend-scope" class="form-select" x-model="targetScope">
                <option value="repriceable_retail">Repriceable retail parts</option>
                <option value="entire_population">Entire simulated population</option>
            </select>
        </div>
    </div>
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
                        <th>Margin</th>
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
</div>

<script>
    window.partsPricingPanel = function partsPricingPanel(matrices, draft, presets, activeCategoryPolicies, categoryDraft, categoryDraftSaved) {
        const today = new Date();
        const start = new Date(today.getFullYear(), 0, 1);

        return {
            matrices,
            presets: Object.values(presets || {}),
            matrixKey: (draft && draft.key) ? draft.key : (matrices[0]?.key || ''),
            method: 'matrix',
            targetMargin: '45.00',
            points: [],
            adjustment: '100.00',
            presetKey: '',
            previewCost: '100.00',
            preview: null,
            curve: [],
            errors: [],
            statusText: '',
            comparison: null,
            selectedKey: 'progressive',
            comparing: false,
            from: start.toISOString().slice(0, 10),
            to: today.toISOString().slice(0, 10),
            repriceOverrides: true,
            population: 'completed_sold',
            targetBlend: '40.00',
            targetScope: 'entire_population',
            previewTimer: null,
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
                { key: 'actual_historical', short: 'Historical' },
                { key: 'current_matrix', short: 'Parts Matrix' },
                { key: 'progressive', short: 'Progressive' },
                { key: 'category_strategy', short: 'Categories' },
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
                this.$nextTick(() => {
                    const select = document.getElementById('parts-pricing-matrix');
                    if (select && this.matrixKey) {
                        select.value = this.matrixKey;
                    }
                });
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
            applyDraft(draft) {
                this.method = draft.pricing_method || this.method;
                this.targetMargin = draft.target_gross_margin || this.targetMargin;
                this.points = (draft.progressive_points || this.points).map((point) => ({ ...point }));
                this.adjustment = draft.gross_profit_adjustment || this.adjustment;
                this.queuePreview();
            },
            loadPreset() {
                const preset = this.presets.find((item) => item.key === this.presetKey);
                if (! preset) return;
                this.method = 'progressive';
                this.points = preset.points.map((point) => ({ ...point }));
                this.adjustment = '100.00';
                this.statusText = 'Preset loaded. Save Changes to keep this draft.';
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
                    return;
                }
                this.errors = [];
                this.preview = payload.preview;
                this.curve = payload.curve || [];
            },
            async saveDraft() {
                const { response, payload } = await this.post(`/app/settings/shop/parts-pricing/${this.matrixKey}/draft`, this.payload());
                this.statusText = response.ok ? (payload.message || 'Draft saved.') : 'Draft was not saved.';
                this.errors = response.ok ? [] : (payload.errors?.parts_pricing || payload.errors || [payload.message]);
            },
            async activate() {
                const { response, payload } = await this.post(`/app/settings/shop/parts-pricing/${this.matrixKey}/activate`, this.payload());
                this.statusText = response.ok ? (payload.message || 'Activated.') : 'Pricing was not activated.';
                this.errors = response.ok ? [] : (payload.errors?.parts_pricing || payload.errors || [payload.message]);
                if (response.ok) {
                    window.location.reload();
                }
            },
            async compare() {
                this.comparing = true;
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/compare', {
                    from: this.from,
                    to: this.to,
                    reprice_overrides: this.repriceOverrides,
                    population: this.population,
                    matrix_key: this.matrixKey,
                    progressive_points: this.points,
                    gross_profit_adjustment: this.adjustment,
                    target_gross_margin: this.targetMargin,
                    blended_target_margin: this.targetBlend,
                    blended_scope: this.targetScope,
                    category_policies: this.categoryPayload(),
                });
                this.comparing = false;
                this.comparison = response.ok ? payload : null;
                this.errors = response.ok ? [] : [payload.message || 'Comparison could not run.'];
                if (response.ok) {
                    this.statusText = 'Comparison complete. Active pricing is unchanged.';
                    if (! this.selectedScenario()) this.selectedKey = 'progressive';
                }
            },
            scenarioRows() {
                return this.scenarioOrder.map((item) => ({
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
                        payload.gross_profit_adjustment = payload.gross_profit_adjustment || this.adjustment;
                    }
                    if (payload.policy === 'matrix' && payload.markup_percentage) {
                        payload.rows = [{ min_cost: '0.00', max_cost: null, markup_percentage: payload.markup_percentage, sort_order: 1 }];
                    }
                    if (payload.policy === 'inherit') {
                        payload.enabled = false;
                    }
                    return payload;
                });
            },
            activeCategoryLabel(key) {
                const policy = this.activeCategoryPolicies.find((item) => item.key === key);
                if (! policy || ! policy.enabled || policy.policy === 'inherit') {
                    return 'Inherit assigned matrix';
                }
                return {
                    matrix: 'Parts Matrix',
                    target_gross_margin: 'Target Gross Margin',
                    progressive: 'Progressive Pricing',
                    preserve_historical: 'Preserve historical prices',
                }[policy.policy] || policy.policy;
            },
            syncCategoryEnabled(index) {
                if (this.categoryDraft[index].policy === 'inherit') {
                    this.categoryDraft[index].enabled = false;
                }
                if (this.categoryDraft[index].policy === 'progressive' && !(this.categoryDraft[index].progressive_points || []).length) {
                    this.categoryDraft[index].progressive_points = this.points.map((point) => ({ ...point }));
                    this.categoryDraft[index].gross_profit_adjustment = this.categoryDraft[index].gross_profit_adjustment || this.adjustment;
                }
            },
            syncCategoryMarkup(index) {
                const markup = this.categoryDraft[index].markup_percentage;
                this.categoryDraft[index].rows = markup
                    ? [{ min_cost: '0.00', max_cost: null, markup_percentage: markup, sort_order: 1 }]
                    : [];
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
                    notes: 'Custom category',
                });
                this.customCategoryName = '';
                this.customCategoryKeywords = '';
            },
            async saveCategoryDraft() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/categories/draft', {
                    policies: this.categoryPayload(),
                });
                this.categoryDraftSaved = response.ok;
                this.statusText = response.ok ? (payload.message || 'Category draft saved.') : 'Category draft was not saved.';
                this.errors = response.ok ? [] : (payload.errors?.parts_category_pricing || payload.errors || [payload.message]);
            },
            async activateCategoryPolicies() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/categories/activate', {
                    policies: this.categoryPayload(),
                });
                this.statusText = response.ok ? (payload.message || 'Activated.') : 'Category pricing was not activated.';
                this.errors = response.ok ? [] : (payload.errors?.parts_category_pricing || payload.errors || [payload.message]);
                if (response.ok) {
                    window.location.reload();
                }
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
            pointProfit(point) {
                const cost = Number(point.cost);
                const sell = Number(point.sell);
                if (! Number.isFinite(cost) || ! Number.isFinite(sell)) return '—';
                return '$' + (sell - cost).toFixed(2);
            },
            pointMargin(point) {
                const cost = Number(point.cost);
                const sell = Number(point.sell);
                if (! Number.isFinite(sell) || sell <= 0) return '—';
                return (((sell - cost) / sell) * 100).toFixed(1) + '%';
            },
            pointMarkup(point) {
                const cost = Number(point.cost);
                const sell = Number(point.sell);
                if (! Number.isFinite(cost) || cost <= 0) return '—';
                return (((sell - cost) / cost) * 100).toFixed(1) + '%';
            },
            configurationLabel() {
                const matrix = this.currentMatrix();
                const method = { matrix: 'Parts Matrix', target_gross_margin: 'Target Gross Margin', progressive: 'Progressive Pricing' }[this.method] || this.method;
                return (matrix?.name || 'Pricing') + ' · ' + method;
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
            get curvePolyline() {
                if (! this.curve.length) return '';
                const margins = this.curve.map((point) => Number(point.margin || 0));
                const max = Math.max(...margins, 1);
                return this.curve.map((point, index) => {
                    const x = (index / Math.max(this.curve.length - 1, 1)) * 320;
                    const y = 80 - ((Number(point.margin || 0) / max) * 70);
                    return x + ',' + y;
                }).join(' ');
            },
        };
    };
</script>
