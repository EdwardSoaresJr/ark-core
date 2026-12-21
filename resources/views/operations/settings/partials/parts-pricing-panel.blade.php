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
@endphp

<div
    class="mb-4"
    data-settings-parts-pricing
    x-data="partsPricingPanel(@js($partsPricingMatrices), @js($partsPricingDraft), @js($partsPricingPresets))"
>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="subheader">Parts Pricing</div>
            <div class="text-secondary small">Save a draft to review it. Activate applies the method to new work only.</div>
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

    <div class="subheader">Historical Simulation</div>
    <p class="text-secondary small mb-3">Uses historical quantities and acquisition costs. It does not change repair orders. Results are not a forecast.</p>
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
            </select>
        </div>
        <div class="col-12 col-md-3 d-flex align-items-end">
            <label class="form-check mb-2">
                <input class="form-check-input" type="checkbox" x-model="repriceOverrides">
                <span class="form-check-label">Reprice historical overrides in this scenario</span>
            </label>
        </div>
    </div>
    <div class="mt-3">
        <button type="button" class="btn btn-outline-secondary" @click="simulate()">Run simulation</button>
    </div>
    <div class="mt-3" x-show="simulation" x-cloak>
        <dl class="row small mb-2">
            <dt class="col-7">Historical parts sales</dt><dd class="col-5" x-text="money(simulation?.historical_parts_sales_cents)"></dd>
            <dt class="col-7">Historical known acquisition costs</dt><dd class="col-5" x-text="money(simulation?.historical_known_cost_cents)"></dd>
            <dt class="col-7">Historical gross profit</dt><dd class="col-5" x-text="money(simulation?.historical_gross_profit_cents)"></dd>
            <dt class="col-7">Historical weighted gross margin</dt><dd class="col-5" x-text="percent(simulation?.historical_weighted_margin)"></dd>
            <dt class="col-7">Simulated parts sales</dt><dd class="col-5" x-text="money(simulation?.simulated_parts_sales_cents)"></dd>
            <dt class="col-7">Simulated gross profit</dt><dd class="col-5" x-text="money(simulation?.simulated_gross_profit_cents)"></dd>
            <dt class="col-7">Simulated weighted gross margin</dt><dd class="col-5" x-text="percent(simulation?.simulated_weighted_margin)"></dd>
            <dt class="col-7">Simulated retail gross margin</dt><dd class="col-5" x-text="percent(simulation?.simulated_retail_weighted_margin)"></dd>
            <dt class="col-7">Gross profit difference</dt><dd class="col-5" x-text="money(simulation?.gross_profit_difference_cents)"></dd>
            <dt class="col-7">Revenue difference</dt><dd class="col-5" x-text="money(simulation?.revenue_difference_cents)"></dd>
            <dt class="col-7">Repair orders affected</dt><dd class="col-5" x-text="simulation?.repair_orders_affected"></dd>
            <dt class="col-7">Repair orders cheaper</dt><dd class="col-5" x-text="simulation?.repair_orders_cheaper"></dd>
            <dt class="col-7">Repair orders more expensive</dt><dd class="col-5" x-text="simulation?.repair_orders_more_expensive"></dd>
            <dt class="col-7">Repair orders unchanged</dt><dd class="col-5" x-text="simulation?.repair_orders_unchanged"></dd>
        </dl>
        <div class="mt-3" x-show="simulation?.active_comparison" x-cloak>
            <div class="small text-secondary mb-1">Compared with the active pricing configuration</div>
            <dl class="row small mb-2">
                <dt class="col-7">Active configuration parts sales</dt><dd class="col-5" x-text="money(simulation?.active_comparison?.simulated_parts_sales_cents)"></dd>
                <dt class="col-7">Active configuration gross profit</dt><dd class="col-5" x-text="money(simulation?.active_comparison?.simulated_gross_profit_cents)"></dd>
                <dt class="col-7">Active configuration weighted gross margin</dt><dd class="col-5" x-text="percent(simulation?.active_comparison?.simulated_weighted_margin)"></dd>
                <dt class="col-7">Gross profit versus active configuration</dt><dd class="col-5" x-text="money(simulation?.active_comparison?.gross_profit_difference_cents)"></dd>
                <dt class="col-7">Revenue versus active configuration</dt><dd class="col-5" x-text="money(simulation?.active_comparison?.revenue_difference_cents)"></dd>
            </dl>
        </div>
        <div class="table-responsive mt-3" x-show="simulation?.cost_ranges?.length" x-cloak>
            <div class="small text-secondary mb-1">Acquisition cost range</div>
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Range</th>
                        <th>Lines</th>
                        <th>Historical sales</th>
                        <th>Simulated sales</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="range in simulation.cost_ranges" :key="range.label">
                        <tr>
                            <td x-text="range.label"></td>
                            <td x-text="range.lines"></td>
                            <td x-text="money(range.historical_revenue_cents)"></td>
                            <td x-text="money(range.simulated_revenue_cents)"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div class="table-responsive mt-3" x-show="simulation?.channels?.length" x-cloak>
            <div class="small text-secondary mb-1">Pricing channel</div>
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Channel</th>
                        <th>Lines</th>
                        <th>Historical sales</th>
                        <th>Simulated sales</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="channel in simulation.channels" :key="channel.label">
                        <tr>
                            <td x-text="channel.label"></td>
                            <td x-text="channel.lines"></td>
                            <td x-text="money(channel.historical_revenue_cents)"></td>
                            <td x-text="money(channel.simulated_revenue_cents)"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div class="mt-3" x-show="simulation?.excluded" x-cloak>
            <div class="small text-secondary mb-1">Records not repriced</div>
            <dl class="row small mb-2">
                <template x-for="item in excludedRows()" :key="item.key">
                    <div class="contents">
                        <dt class="col-7" x-text="item.label"></dt>
                        <dd class="col-5" x-text="item.value"></dd>
                    </div>
                </template>
            </dl>
        </div>
        <p class="small text-secondary" x-text="simulation?.policy"></p>
        <p class="small text-secondary" x-text="simulation?.disclaimer"></p>
    </div>

    <div class="mt-4">
        <div class="subheader">Target recommendation</div>
        <div class="row g-3 mt-1">
            <div class="col-12 col-md-4">
                <label class="form-label" for="parts-pricing-recommend-margin">Target blended gross margin</label>
                <div class="input-group">
                    <input id="parts-pricing-recommend-margin" class="form-control" inputmode="decimal" x-model="targetBlend">
                    <span class="input-group-text">%</span>
                </div>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label" for="parts-pricing-recommend-scope">Target applies to</label>
                <select id="parts-pricing-recommend-scope" class="form-select" x-model="targetScope">
                    <option value="repriceable_retail">Repriceable retail parts</option>
                    <option value="entire_population">Entire simulated parts population</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end">
                <button type="button" class="btn btn-outline-secondary" @click="recommend()">Recommend draft</button>
            </div>
        </div>
        <p class="small mt-2" x-show="recommendation" x-cloak x-text="recommendationText()"></p>
    </div>
</div>

<script>
    window.partsPricingPanel = function partsPricingPanel(matrices, draft, presets) {
        const today = new Date();
        const start = new Date(today.getFullYear(), 0, 1);

        return {
            matrices,
            presets: Object.values(presets || {}),
            matrixKey: matrices[0]?.key || '',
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
            simulation: null,
            recommendation: null,
            from: start.toISOString().slice(0, 10),
            to: today.toISOString().slice(0, 10),
            repriceOverrides: true,
            population: 'completed_sold',
            targetBlend: '40.00',
            targetScope: 'entire_population',
            previewTimer: null,
            init() {
                this.loadMatrix();
                if (draft && draft.key) {
                    this.matrixKey = draft.key;
                    this.applyDraft(draft);
                }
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
            async simulate() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/simulate', {
                    from: this.from,
                    to: this.to,
                    reprice_overrides: this.repriceOverrides,
                    population: this.population,
                    matrix: this.payload(),
                });
                this.simulation = response.ok ? payload : null;
                this.errors = response.ok ? [] : [payload.message || 'Simulation could not run.'];
            },
            async recommend() {
                const { response, payload } = await this.post('/app/settings/shop/parts-pricing/recommend', {
                    from: this.from,
                    to: this.to,
                    target_margin: this.targetBlend,
                    scope: this.targetScope,
                    reprice_overrides: this.repriceOverrides,
                    matrix: this.payload(),
                });
                this.recommendation = response.ok ? payload : null;
                this.errors = response.ok ? [] : [payload.message || 'Recommendation could not run.'];
                if (response.ok && payload.draft) {
                    this.applyDraft(payload.draft);
                    this.simulation = payload.simulation;
                    this.statusText = 'Recommendation saved as a draft. Activate when ready.';
                }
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
            recommendationText() {
                if (! this.recommendation) return '';
                const reason = this.recommendation.reason ? ' ' + this.recommendation.reason : '';
                return this.recommendation.scope_label + ': achieved ' + this.recommendation.achieved_margin + '% with a ' + this.recommendation.gross_profit_adjustment + '% gross profit adjustment.' + reason;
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
                return Object.entries(this.simulation?.excluded || {}).map(([key, item]) => ({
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
