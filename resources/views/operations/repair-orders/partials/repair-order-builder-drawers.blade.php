@php
    use App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog;
    use App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter;
    use App\Ark\Operations\Financial\EstimateTotalsCalculator;
    use App\Ark\Operations\Inspections\InspectionFindingCardProjection;
    use App\Ark\Operations\Inspections\InspectionItem;
    use App\Ark\Operations\RepairOrders\RepairOrderLineType;
    use App\Ark\Operations\Settings\ShopSettings;
    use App\Ark\Operations\WorkTemplates\WorkTemplate;
    use App\Ark\Runtime\Authorization\ArkCapability;
    use App\Ark\Runtime\Authorization\PricingAuthority;

    $repairOrder->loadMissing(['customer', 'vehicle', 'assignedTechnician', 'warrantyOrganization', 'concerns.lines', 'lines.concern']);
    $settings = ShopSettings::current();
    $customerName = trim(($repairOrder->customer?->first_name ?? '').' '.($repairOrder->customer?->last_name ?? '')) ?: 'Customer';
    $vehicleTitle = $repairOrder->vehicle?->display_name ?? 'Vehicle';
    $canEdit = ! $isTerminal && (bool) auth()->user()?->can(ArkCapability::RepairOrdersManage->value);
    $canSeeFinancials = (bool) auth()->user()?->can(ArkCapability::FinancialView->value);
    $canSeeProfit = PricingAuthority::allows(auth()->user()) || $canSeeFinancials;
    $mayCustomize = PricingAuthority::allows(auth()->user()) || auth()->user()?->can('settings.manage') === true;
    $laborCategories = $settings->activeLaborCategories();
    $defaultLaborCategoryKey = $settings->defaultLaborCategory()['key'] ?? null;
    $billingOptions = CanonicalBillingClassCatalog::selectableForConcerns($settings);
    $financialPresenter = app(LineFinancialOptionsPresenter::class);
    $cannedJobs = $canEdit
        ? WorkTemplate::query()->active()->orderBy('position')->orderBy('title')->orderBy('id')->limit(40)->get(['id', 'title', 'description', 'lock_version'])
        : collect();
    $recordedFindings = InspectionItem::query()
        ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
        ->with(['measurements', 'photos'])
        ->orderBy('id')
        ->get()
        ->filter(fn (InspectionItem $item): bool => InspectionFindingCardProjection::isRecorded($item))
        ->values();
    $concernPayload = $repairOrder->concerns->sortBy('position')->map(function ($concern) use ($repairOrder, $financialPresenter, $settings, $mayCustomize, $totals) {
        $lines = $concern->lines;
        $partLines = $lines->where('type', RepairOrderLineType::Part);
        $unknownCost = $partLines->contains(fn ($line): bool => $line->profitabilityIsUnknown() || $line->part_cost_cents === null);
        $partsCents = (int) $partLines->sum('total_cents');
        $partsCostCents = $unknownCost
            ? null
            : (int) $partLines->sum(fn ($line): int => (int) round(((float) $line->quantity) * (int) $line->part_cost_cents));

        return [
            'id' => $concern->id,
            'summary' => $concern->summary,
            'customer_states' => $concern->customer_states,
            'billing_label' => $concern->billingClassLabel(),
            'inherits_billing' => $concern->inheritsCustomerBilling(),
            'billing_key' => $concern->effectiveBillingClassKey(),
            'financial' => $financialPresenter->forLine($repairOrder, $concern, null, $settings, $mayCustomize),
            'warranty_summary' => $concern->inheritsClassWarranty() ? 'Class warranty' : 'Override',
            'labor' => $lines->where('type', RepairOrderLineType::Labor)->map(fn ($line) => [
                'id' => $line->id,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'entered' => $line->labor_entered_hours ?? $line->quantity,
                'rate' => number_format(((int) $line->unit_price_cents) / 100, 2, '.', ''),
                'category' => $line->labor_category_key,
                'override_reason' => $line->labor_override_reason,
                'rate_reason' => $line->labor_rate_override_reason,
                'guide_hours' => $line->operation_id && $line->labor_billed_hours !== null
                    ? number_format((float) $line->labor_billed_hours, 2, '.', '')
                    : null,
                'customer_description' => $line->customer_description,
                'pricing_mode' => $line->pricing_mode,
                'matrix_price' => $line->matrix_suggested_price_cents !== null
                    ? number_format(((int) $line->matrix_suggested_price_cents) / 100, 2, '.', '')
                    : ($line->policy_resolved_labor_rate_cents !== null
                        ? number_format(((int) $line->policy_resolved_labor_rate_cents) / 100, 2, '.', '')
                        : null),
                'is_overridden' => (bool) $line->is_overridden,
                'labor_amount' => $totals->format((int) round(((float) $line->quantity) * (int) $line->unit_price_cents)),
                'total' => $totals->format((int) $line->total_cents),
            ])->values(),
            'parts' => $partLines->map(fn ($line) => [
                'id' => $line->id,
                'description' => $line->description,
                'part_number' => $line->part_number,
                'quantity' => $line->quantity,
                'cost' => $line->part_cost_cents === null ? '' : number_format(((int) $line->part_cost_cents) / 100, 2, '.', ''),
                'sell' => number_format(((int) $line->unit_price_cents) / 100, 2, '.', ''),
                'vendor' => $line->vendor_name,
                'source' => $line->part_source instanceof \BackedEnum ? $line->part_source->value : $line->part_source,
                'unknown_cost' => $line->part_cost_cents === null,
                'margin' => $line->part_cost_cents === null || (int) $line->unit_price_cents <= 0
                    ? null
                    : (int) round((((int) $line->unit_price_cents - (int) $line->part_cost_cents) / (int) $line->unit_price_cents) * 100),
                'pricing_mode' => $line->pricing_mode,
                'matrix_price' => $line->matrix_suggested_price_cents === null
                    ? null
                    : number_format(((int) $line->matrix_suggested_price_cents) / 100, 2, '.', ''),
                'is_overridden' => (bool) $line->is_overridden,
                'total' => $totals->format((int) $line->total_cents),
            ])->values(),
            'parts_sales' => $totals->format($partsCents),
            'parts_cost' => $partsCostCents === null ? 'Unknown' : $totals->format($partsCostCents),
            'parts_margin' => $partsCostCents === null ? 'Unknown' : $totals->format($partsCents - $partsCostCents),
            'labor_sales' => $totals->format((int) $lines->where('type', RepairOrderLineType::Labor)->sum('total_cents')),
            'subtotal' => $totals->format($totals->concernSubtotalCents($concern->id)),
        ];
    })->values();
    $partLines = $repairOrder->lines->where('type', RepairOrderLineType::Part);
    $orderUnknownCost = $partLines->contains(fn ($line): bool => $line->profitabilityIsUnknown() || $line->part_cost_cents === null);
    $orderPartsCost = $orderUnknownCost
        ? null
        : (int) $partLines->sum(fn ($line): int => (int) round(((float) $line->quantity) * (int) $line->part_cost_cents));
    $billedHours = (float) app(EstimateTotalsCalculator::class)
        ->billableEstimateLines($repairOrder->lines)
        ->where('type', RepairOrderLineType::Labor)
        ->sum('quantity');
    $salesExTax = $totals->subtotalBeforeTaxCents();
    $effectiveLaborRate = $billedHours > 0
        ? $totals->format((int) round($totals->laborCents() / $billedHours)).'/hr'
        : 'Not recorded';
    $partsGrossProfit = $orderPartsCost === null ? null : $totals->partsCents() - $orderPartsCost;
    $partsMargin = ($partsGrossProfit === null || $totals->partsCents() <= 0)
        ? 'Unknown'
        : number_format(($partsGrossProfit / $totals->partsCents()) * 100, 1).'%';
    $previewUrlTemplate = route('operations.repair-orders.work-templates.preview', [$repairOrder, '__TEMPLATE__']);
@endphp
@unless ($isTerminal)
<div
    class="ark-ro-builder-drawers"
    data-ro-builder-drawers
    x-data="{
        panel: null,
        concernId: @js($concernPayload->first()['id'] ?? null),
        addTab: 'canned',
        cannedQuery: '',
        cannedId: null,
        cannedPreview: null,
        cannedError: '',
        partTab: 'manual',
        partId: null,
        laborId: null,
        pricingLineId: null,
        concerns: @js($concernPayload),
        previewUrlTemplate: @js($previewUrlTemplate),
        open(panel, concernId = null) {
            this.panel = panel;
            if (concernId) this.concernId = concernId;
            if (panel === 'parts') {
                const concern = this.currentConcern();
                this.partId = concern?.parts?.[0]?.id ?? null;
            }
            if (panel === 'labor') {
                const concern = this.currentConcern();
                this.laborId = concern?.labor?.[0]?.id ?? null;
            }
            if (panel === 'pricing') {
                const concern = this.currentConcern();
                this.pricingLineId = concern?.parts?.[0]?.id ?? concern?.labor?.[0]?.id ?? null;
            }
        },
        close() { this.panel = null; this.cannedPreview = null; this.cannedError = ''; },
        currentConcern() { return this.concerns.find((concern) => concern.id === this.concernId) ?? this.concerns[0] ?? null; },
        currentPart() { return this.currentConcern()?.parts?.find((part) => part.id === this.partId) ?? null; },
        currentLabor() { return this.currentConcern()?.labor?.find((line) => line.id === this.laborId) ?? null; },
        pricingLines() {
            const concern = this.currentConcern();
            return [...(concern?.parts ?? []), ...(concern?.labor ?? [])];
        },
        currentPricingLine() { return this.pricingLines().find((line) => line.id === this.pricingLineId) ?? this.pricingLines()[0] ?? null; },
        matchesCanned(title) {
            const query = this.cannedQuery.trim().toLowerCase();
            return query === '' || String(title).toLowerCase().includes(query);
        },
        async previewCanned(id) {
            this.cannedId = id;
            this.cannedError = '';
            this.cannedPreview = null;
            const url = this.previewUrlTemplate.replace('__TEMPLATE__', String(id));
            const response = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (! response.ok) {
                this.cannedError = 'The canned job preview could not be loaded.';
                return;
            }
            this.cannedPreview = await response.json();
        },
    }"
    x-on:ark-ro-builder-open.window="open($event.detail.panel, $event.detail.concernId ?? null)"
    x-on:keydown.escape.window="close()"
>
    <div class="ark-ro-builder-drawer" data-ro-builder-add-drawer x-show="panel === 'add'" x-cloak>
        <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
        <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-add-title">
            <div class="ark-ro-builder-drawer__header">
                <div>
                    <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-add-title">Add job</h2>
                    <div class="text-secondary">{{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close add job">Close</button>
            </div>
            <div class="ark-ro-builder-drawer__tabs" role="tablist">
                <button type="button" class="btn btn-sm" x-bind:class="addTab === 'canned' ? 'btn-primary' : ''" x-on:click="addTab = 'canned'">Canned jobs</button>
                <button type="button" class="btn btn-sm" x-bind:class="addTab === 'custom' ? 'btn-primary' : ''" x-on:click="addTab = 'custom'">Custom job</button>
                <button type="button" class="btn btn-sm" x-bind:class="addTab === 'findings' ? 'btn-primary' : ''" x-on:click="addTab = 'findings'">Inspection findings <span class="badge bg-secondary-lt">{{ $recordedFindings->count() }}</span></button>
            </div>
            <div x-show="addTab === 'canned'">
                <label class="form-label" for="ro-builder-canned-search">Search canned jobs</label>
                <input id="ro-builder-canned-search" class="form-control mb-2" x-model="cannedQuery" placeholder="Search canned jobs">
                <div class="list-group mb-3">
                    @forelse ($cannedJobs as $cannedJob)
                        <button type="button" class="list-group-item list-group-item-action" x-show="matchesCanned(@js($cannedJob->title))" x-on:click="previewCanned({{ $cannedJob->id }})">
                            <span class="fw-semibold">{{ $cannedJob->title }}</span>
                            @if (filled($cannedJob->description))
                                <span class="d-block small text-secondary">{{ $cannedJob->description }}</span>
                            @endif
                        </button>
                    @empty
                        <div class="list-group-item text-secondary">No canned jobs are available.</div>
                    @endforelse
                </div>
                @if ($cannedJobs->isEmpty())
                    <div class="border rounded p-3 mb-3">
                        <div class="fw-semibold mb-2">Job preview not recorded</div>
                        <div class="small text-secondary">No canned job is selected.</div>
                    </div>
                    <div class="d-flex justify-content-between gap-3 mb-3">
                        <div>
                            <div class="small text-secondary">Job type</div>
                            <div class="fw-semibold">Not recorded</div>
                        </div>
                        <div class="text-end">
                            <div class="small text-secondary">Customer note</div>
                            <div class="fw-semibold">Not recorded</div>
                        </div>
                    </div>
                    <div class="ark-ro-builder-drawer__footer">
                        <button type="button" class="btn" x-on:click="close()">Cancel</button>
                    </div>
                @endif
                <p class="text-danger" x-show="cannedError" x-text="cannedError"></p>
                <template x-if="cannedPreview">
                    <form method="post" action="{{ route('operations.repair-orders.work-templates.apply', $repairOrder) }}" data-ro-builder-canned-apply>
                        @csrf
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <input type="hidden" name="return_to" value="builder">
                        <input type="hidden" name="work_template_id" x-bind:value="cannedPreview.template_id">
                        <input type="hidden" name="lock_version" x-bind:value="cannedPreview.lock_version">
                        <input type="hidden" name="preview_fingerprint" x-bind:value="cannedPreview.preview_fingerprint">
                        <div class="border rounded p-3 mb-3">
                            <div class="fw-semibold mb-2">Job preview: <span x-text="cannedPreview.preview.title"></span></div>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Type</th>
                                            <th>Description</th>
                                            <th>Qty / hrs</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="line in cannedPreview.preview.lines" :key="line.id">
                                            <tr>
                                                <td x-text="line.type_label"></td>
                                                <td x-text="line.description"></td>
                                                <td x-text="line.hours || line.quantity"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <template x-if="cannedPreview.duplicates && cannedPreview.duplicates.length">
                                <label class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="confirm_duplicate" value="1">
                                    <span class="form-check-label">This canned job is already on this repair order. Apply it again.</span>
                                </label>
                            </template>
                        </div>
                        <div class="ark-ro-builder-drawer__footer">
                            <button type="button" class="btn" x-on:click="close()">Cancel</button>
                            <button type="submit" class="btn btn-primary">Add job</button>
                        </div>
                    </form>
                </template>
            </div>
            <div x-show="addTab === 'custom'">
                <form method="post" action="{{ route('operations.repair-orders.concerns.store', $repairOrder) }}" data-ro-builder-custom-job>
                    @csrf
                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                    <input type="hidden" name="return_to" value="builder">
                    <label class="form-label" for="ro-builder-custom-summary">Job</label>
                    <input id="ro-builder-custom-summary" name="summary" class="form-control mb-2" required maxlength="2000">
                    <label class="form-label" for="ro-builder-custom-type">Job type</label>
                    <select id="ro-builder-custom-type" name="disposition" class="form-select mb-2">
                        <option value="recommended" selected>Recommended</option>
                        <option value="draft">Draft</option>
                    </select>
                    <label class="form-label" for="ro-builder-custom-concern">Customer note (optional)</label>
                    <textarea id="ro-builder-custom-concern" name="customer_states" class="form-control mb-3" rows="2" placeholder="Add a note for this job..."></textarea>
                    <div class="ark-ro-builder-drawer__footer">
                        <button type="button" class="btn" x-on:click="close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add job</button>
                    </div>
                </form>
            </div>
            <div x-show="addTab === 'findings'">
                <p class="text-secondary">Recorded findings stay on the inspection. Adding a finding to the estimate uses the existing recommendation path.</p>
                <div class="list-group mb-3">
                    @forelse ($recordedFindings as $finding)
                        @php $findingCard = InspectionFindingCardProjection::forItem($finding, $repairOrder); @endphp
                        <div class="list-group-item">
                            <div class="fw-semibold">{{ $findingCard['label'] }}</div>
                            <div class="small text-secondary">{{ $findingCard['category'] }}@if ($findingCard['intent']) · {{ $findingCard['intent'] }}@endif</div>
                            @if ($finding->repair_order_concern_id)
                                <div class="small">Already linked to a job on this repair order.</div>
                            @else
                                <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="btn btn-sm mt-2">Open inspection finding</a>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No recorded inspection findings.</div>
                    @endforelse
                </div>
                <button type="button" class="btn" x-on:click="close()">Cancel</button>
            </div>
        </aside>
    </div>

    <div class="ark-ro-builder-drawer" data-ro-builder-parts-drawer x-show="panel === 'parts'" x-cloak>
        <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
        <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-parts-title">
            <div class="ark-ro-builder-drawer__header">
                <div>
                    <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-parts-title">Select parts</h2>
                    <div class="text-secondary">{{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close select parts">Close</button>
            </div>
            <label class="form-label" for="ro-builder-parts-job">Job</label>
            <select id="ro-builder-parts-job" class="form-select mb-3" x-model.number="concernId" x-on:change="partId = currentConcern()?.parts?.[0]?.id ?? null">
                @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                    <option value="{{ $concern->id }}">{{ $concern->summary }}</option>
                @endforeach
            </select>
            <div class="ark-ro-builder-drawer__tabs mb-3">
                <button type="button" class="btn btn-sm" x-bind:class="partTab === 'supplier' ? 'btn-primary' : ''" x-on:click="partTab = 'supplier'">Supplier search</button>
                <button type="button" class="btn btn-sm" x-bind:class="partTab === 'inventory' ? 'btn-primary' : ''" x-on:click="partTab = 'inventory'">Inventory</button>
                <button type="button" class="btn btn-sm" x-bind:class="partTab === 'manual' ? 'btn-primary' : ''" x-on:click="partTab = 'manual'">Manual entry</button>
            </div>
            <div x-show="partTab === 'supplier'" class="mb-3">
                <p class="text-secondary">Supplier results stay on the existing Parts tab. Updating a line here does not place an order.</p>
                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#parts" class="btn btn-sm">Open Parts</a>
            </div>
            <div x-show="partTab === 'inventory'" class="mb-3">
                <p class="text-secondary mb-0">No inventory quantity is recorded for this line. Use manual entry to update the estimate.</p>
            </div>
            <div x-show="partTab === 'manual'">
                <template x-if="currentConcern() && currentConcern().parts.length">
                    <div class="mb-3">
                        <label class="form-label" for="ro-builder-part-line">Part line</label>
                        <select id="ro-builder-part-line" class="form-select" x-model.number="partId">
                            <template x-for="part in currentConcern().parts" :key="part.id">
                                <option x-bind:value="part.id" x-text="part.description"></option>
                            </template>
                        </select>
                    </div>
                </template>
                <p class="text-secondary" x-show="currentConcern() && currentConcern().parts.length === 0">No parts on this job yet.</p>
                @if ($canSeeFinancials)
                    <div class="row g-2 mb-2" x-show="currentConcern() && currentConcern().parts.length === 0">
                        <div class="col-4">
                            <div class="small text-secondary">Line cost</div>
                            <div class="fw-semibold">Unknown</div>
                        </div>
                        <div class="col-4">
                            <div class="small text-secondary">Gross profit</div>
                            <div class="fw-semibold">Unknown</div>
                        </div>
                        <div class="col-4">
                            <div class="small text-secondary">Line total</div>
                            <div class="fw-semibold">Not recorded</div>
                        </div>
                    </div>
                @endif
                <template x-if="currentPart()">
                    <form method="post" x-bind:action="'{{ route('operations.repair-orders.lines.store', $repairOrder) }}/' + currentPart().id" data-ro-builder-part-update>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <input type="hidden" name="repair_order_concern_id" x-bind:value="concernId">
                        <input type="hidden" name="type" value="part">
                        <input type="hidden" name="unit_price_override" value="1">
                        <input type="hidden" name="pricing_mode" value="manual">
                        <input type="hidden" name="return_to" value="builder">
                        <label class="form-label">Description</label>
                        <input name="description" class="form-control mb-2" x-bind:value="currentPart().description" required>
                        <label class="form-label">Part number</label>
                        <input name="part_number" class="form-control mb-2" x-bind:value="currentPart().part_number">
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="form-label">Quantity</label>
                                <input name="quantity" class="form-control" x-bind:value="currentPart().quantity" required>
                            </div>
                            @if ($canSeeFinancials)
                                <div class="col-4">
                                    <label class="form-label">Unit cost</label>
                                    <input name="part_cost" class="form-control" x-bind:value="currentPart().cost">
                                </div>
                            @endif
                            <div class="col-4">
                                <label class="form-label">Unit price</label>
                                <input name="unit_price" class="form-control" x-bind:value="currentPart().sell">
                            </div>
                        </div>
                        @if ($canSeeFinancials)
                            <div class="row g-2 mb-2">
                                <div class="col-4">
                                    <div class="small text-secondary">Line cost</div>
                                    <div class="fw-semibold" x-text="currentPart().unknown_cost ? 'Unknown' : currentPart().cost"></div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-secondary">Gross profit</div>
                                    <div class="fw-semibold" x-text="currentPart().margin === null ? 'Unknown' : currentPart().margin + '%'"></div>
                                </div>
                                <div class="col-4">
                                    <div class="small text-secondary">Line total</div>
                                    <div class="fw-semibold" x-text="currentPart().total"></div>
                                </div>
                            </div>
                        @endif
                        <p class="small text-secondary">Updating this line will not place an order.</p>
                        <div class="ark-ro-builder-drawer__footer">
                            <button type="button" class="btn" x-on:click="close()">Cancel</button>
                            <button type="submit" class="btn btn-primary">Update part</button>
                        </div>
                    </form>
                </template>
                <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" class="mt-3" data-ro-builder-part-add>
                    @csrf
                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                    <input type="hidden" name="repair_order_concern_id" x-bind:value="concernId">
                    <input type="hidden" name="type" value="part">
                    <input type="hidden" name="unit_price_override" value="1">
                    <input type="hidden" name="pricing_mode" value="manual">
                    <input type="hidden" name="return_to" value="builder">
                    <div class="fw-semibold mb-2">Add part</div>
                    <label class="form-label" for="ro-builder-part-add-description">Description</label>
                    <input id="ro-builder-part-add-description" name="description" class="form-control mb-2" placeholder="Part description" required>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label" for="ro-builder-part-add-quantity">Quantity</label>
                            <input id="ro-builder-part-add-quantity" name="quantity" class="form-control" value="1" required>
                        </div>
                        @if ($canSeeFinancials)
                            <div class="col-4">
                                <label class="form-label" for="ro-builder-part-add-cost">Unit cost</label>
                                <input id="ro-builder-part-add-cost" name="part_cost" class="form-control" placeholder="Cost">
                            </div>
                        @endif
                        <div class="col-4">
                            <label class="form-label" for="ro-builder-part-add-price">Unit price</label>
                            <input id="ro-builder-part-add-price" name="unit_price" class="form-control" placeholder="Sell">
                        </div>
                    </div>
                    <p class="small text-secondary">Updating this line will not place an order.</p>
                    <div class="ark-ro-builder-drawer__footer">
                        <button type="button" class="btn" x-on:click="close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add part</button>
                    </div>
                </form>
            </div>
        </aside>
    </div>

    <div class="ark-ro-builder-drawer ark-ro-builder-drawer--roomy" data-ro-builder-labor-drawer x-show="panel === 'labor'" x-cloak>
        <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
        <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-labor-title" x-data="{ adding: false }" x-effect="if (panel !== 'labor') adding = false">
            <div class="ark-ro-builder-drawer__header">
                <div>
                    <div class="ark-ro-builder-drawer__context">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-labor-title"><span x-text="adding || ! currentLabor() ? 'Add labor' : 'Edit labor'">Edit labor</span><span x-show="currentConcern()"> · </span><span x-text="currentConcern()?.summary ?? ''"></span></h2>
                    <div class="ark-ro-builder-drawer__subject">{{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-icon" x-on:click="close()" aria-label="Close edit labor" title="Close"><x-tabler.icon name="x" /></button>
            </div>
            <div class="ark-ro-builder-drawer__tabs ark-filters" data-ro-builder-labor-tabs>
                <button type="button" class="btn" x-show="currentLabor()" :class="! adding ? 'btn-primary' : ''" :aria-pressed="(! adding).toString()" x-on:click="adding = false"><x-tabler.icon name="pencil" />Labor details</button>
                <button type="button" class="btn" data-ro-builder-labor-add-tab :class="adding || ! currentLabor() ? 'btn-primary' : ''" :aria-pressed="(adding || ! currentLabor()).toString()" x-on:click="adding = true"><x-tabler.icon name="plus" />Add labor</button>
            </div>
            <div class="ark-form">
            <div class="ark-form__grid" style="--ark-form-min: 14rem">
                <div>
                    <label class="form-label" for="ro-builder-labor-job">Job</label>
                    <select id="ro-builder-labor-job" class="form-select" x-model.number="concernId" x-on:change="laborId = currentConcern()?.labor?.[0]?.id ?? null">
                        @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                            <option value="{{ $concern->id }}">{{ $concern->summary }}</option>
                        @endforeach
                    </select>
                </div>
                <template x-if="currentConcern() && currentConcern().labor.length && ! adding">
                    <div>
                        <label class="form-label" for="ro-builder-labor-line">Labor line</label>
                        <select id="ro-builder-labor-line" class="form-select" x-model.number="laborId">
                            <template x-for="line in currentConcern().labor" :key="line.id">
                                <option x-bind:value="line.id" x-bind:selected="line.id == laborId" x-text="line.description"></option>
                            </template>
                        </select>
                    </div>
                </template>
            </div>
            <template x-if="currentLabor() && ! adding">
                <div class="ark-form">
                <form method="post" id="ro-builder-labor-update" class="ark-form" x-bind:action="'{{ route('operations.repair-orders.lines.store', $repairOrder) }}/' + currentLabor().id" data-ro-builder-labor-update>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                    <input type="hidden" name="repair_order_concern_id" x-bind:value="concernId">
                    <input type="hidden" name="type" value="labor">
                    <input type="hidden" name="unit_price_override" value="1">
                    <input type="hidden" name="return_to" value="builder">
                    <input type="hidden" name="labor_hours_overridden" value="1">
                    <div>
                        <label class="form-label" for="ro-builder-labor-description">Job description</label>
                        <input id="ro-builder-labor-description" name="description" class="form-control" x-bind:value="currentLabor().description" required>
                    </div>
                    <div class="ark-form__grid" style="--ark-form-min: 9rem">
                        <div>
                            <label class="form-label" for="ro-builder-labor-hours">Billed hours</label>
                            <input id="ro-builder-labor-hours" name="quantity" class="form-control" inputmode="decimal" x-bind:value="currentLabor().quantity" required>
                        </div>
                        <div>
                            <label class="form-label" for="ro-builder-labor-rate">Labor rate</label>
                            <input id="ro-builder-labor-rate" name="unit_price" class="form-control" inputmode="decimal" x-bind:value="currentLabor().rate">
                        </div>
                        <div>
                            <label class="form-label" for="ro-builder-labor-entered">Entered hours</label>
                            <input id="ro-builder-labor-entered" form="ro-builder-labor-update" name="labor_entered_hours" class="form-control" inputmode="decimal" x-bind:value="currentLabor().entered">
                        </div>
                    </div>
                    <p class="ark-form__hint ark-form__hint--attached">
                        <span data-ro-builder-labor-guide><span x-show="currentLabor().guide_hours">Guide time <span x-text="currentLabor().guide_hours"></span> h</span><span x-show="!currentLabor().guide_hours">Guide time not recorded</span>.</span>
                        Guide time, billed hours, and entered hours stay separate. Apply a guide value only from the existing labor guide.
                    </p>
                </form>
                    <div class="ark-form__grid" style="--ark-form-min: 14rem">
                        <div>
                            <label class="form-label" for="ro-builder-labor-category">Labor category</label>
                            <select id="ro-builder-labor-category" form="ro-builder-labor-update" name="labor_category_key" class="form-select" x-bind:value="currentLabor().category || ''">
                                <option value="">Not recorded</option>
                                @foreach ($laborCategories as $category)
                                    <option value="{{ $category['key'] }}">{{ $category['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="ro-builder-labor-reason">Hours override reason</label>
                            <input id="ro-builder-labor-reason" form="ro-builder-labor-update" name="labor_override_reason" class="form-control" x-bind:value="currentLabor().override_reason">
                        </div>
                    </div>
                    @if ($canEdit && ($technicians ?? collect())->isNotEmpty() && ! $repairOrder->isTerminal())
                        <form method="post" action="{{ route('operations.repair-orders.technician-assignment.update', $repairOrder) }}" data-ro-builder-labor-technician-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <label class="form-label" for="ro-builder-labor-technician">Assigned technician</label>
                            <div class="d-flex gap-2">
                                <select id="ro-builder-labor-technician" name="assigned_technician_id" class="form-select" data-ro-builder-labor-technician>
                                    @if ($repairOrder->allowsTechnicianClear())
                                        <option value="" @selected($repairOrder->assigned_technician_id === null)>Unassigned</option>
                                    @endif
                                    @foreach ($technicians as $technician)
                                        <option value="{{ $technician->id }}" @selected((int) $repairOrder->assigned_technician_id === (int) $technician->id)>{{ $technician->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn text-nowrap">Save technician</button>
                            </div>
                            <p class="ark-form__hint">Split labor is not recorded.</p>
                        </form>
                    @else
                        <div>
                            <div class="form-label">Assigned technician</div>
                            <p class="ark-form__readout" data-ro-builder-labor-technician>{{ $repairOrder->assignedTechnician?->name ?? 'Unassigned' }}</p>
                        </div>
                    @endif
                    <div class="ark-form__grid" style="--ark-form-min: 14rem">
                        <div>
                            <div class="form-label">Customer-facing description</div>
                            <p class="ark-form__readout" data-ro-builder-labor-customer-description>
                                <span x-show="currentLabor().customer_description" x-text="currentLabor().customer_description"></span>
                                <span x-show="!currentLabor().customer_description">Customer-facing description not recorded</span>
                            </p>
                        </div>
                        <div>
                            <div class="form-label">Internal notes</div>
                            <p class="ark-form__readout" data-ro-builder-labor-internal-notes>Internal notes not recorded</p>
                        </div>
                    </div>
                    <div class="ark-ro-builder-drawer__footer">
                        <div class="ark-panel__total ark-panel__total--box ark-ro-builder-drawer__footer-total">
                            <span>Labor total <span x-text="currentLabor().labor_amount"></span></span>
                            <span class="ark-panel__total-note"><span x-text="currentLabor().quantity"></span> h × $<span x-text="currentLabor().rate"></span></span>
                        </div>
                        <button type="button" class="btn" x-on:click="close()">Cancel</button>
                        <button form="ro-builder-labor-update" type="submit" class="btn btn-primary">Save labor</button>
                    </div>
                </div>
            </template>
            <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" class="ark-form" data-ro-builder-labor-add x-show="adding || ! currentLabor()">
                @csrf
                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                <input type="hidden" name="repair_order_concern_id" x-bind:value="concernId">
                <input type="hidden" name="type" value="labor">
                <input type="hidden" name="unit_price_override" value="1">
                <input type="hidden" name="return_to" value="builder">
                <input type="hidden" name="labor_hours_overridden" value="1">
                <div>
                    <label class="form-label" for="ro-builder-labor-add-description">Job description</label>
                    <input id="ro-builder-labor-add-description" name="description" class="form-control" required>
                </div>
                <div class="ark-form__grid" style="--ark-form-min: 9rem">
                    <div>
                        <label class="form-label" for="ro-builder-labor-add-hours">Billed hours</label>
                        <input id="ro-builder-labor-add-hours" name="quantity" class="form-control" inputmode="decimal" value="1.00" required>
                    </div>
                    <div>
                        <label class="form-label" for="ro-builder-labor-add-entered">Entered hours</label>
                        <input id="ro-builder-labor-add-entered" name="labor_entered_hours" class="form-control" inputmode="decimal" value="1.00">
                    </div>
                    <div>
                        <label class="form-label" for="ro-builder-labor-add-rate">Labor rate</label>
                        <input id="ro-builder-labor-add-rate" name="unit_price" class="form-control" inputmode="decimal">
                    </div>
                </div>
                <div class="ark-ro-builder-drawer__footer">
                    <button type="button" class="btn" x-on:click="currentLabor() ? adding = false : close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add labor</button>
                </div>
            </form>
            </div>
        </aside>
    </div>

    <div class="ark-ro-builder-drawer" data-ro-builder-pricing-drawer x-show="panel === 'pricing'" x-cloak>
        <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
        <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-pricing-title">
            <div class="ark-ro-builder-drawer__header">
                <div>
                    <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-pricing-title">Pricing and discounts</h2>
                    <div class="text-secondary">{{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close pricing and discounts">Close</button>
            </div>
            <p class="text-secondary">Overrides stay on this repair order and do not change the shop price matrix. Current estimate total {{ $totals->format($totals->totalCents()) }}.</p>
            <div class="small text-secondary mb-1">Scope</div>
            <div class="d-flex gap-2 mb-3">
                <span class="badge bg-secondary-lt">Estimate</span>
                <span class="badge bg-secondary-lt">Job</span>
                <span class="badge bg-azure-lt">Line item</span>
            </div>
            <label class="form-label" for="ro-builder-pricing-job">Job</label>
            <select id="ro-builder-pricing-job" class="form-select mb-3" x-model.number="concernId" x-on:change="pricingLineId = pricingLines()[0]?.id ?? null">
                @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                    <option value="{{ $concern->id }}">{{ $concern->summary }}</option>
                @endforeach
            </select>
            <label class="form-label" for="ro-builder-pricing-line">Line item</label>
            <select id="ro-builder-pricing-line" class="form-select mb-3" x-model.number="pricingLineId">
                <template x-for="line in pricingLines()" :key="line.id">
                    <option x-bind:value="line.id" x-text="line.description + ' · Qty ' + line.quantity"></option>
                </template>
            </select>
            <p class="small text-secondary" x-show="pricingLines().length === 0">No line items on this job yet.</p>
            <div class="row g-2 mb-3" x-show="currentPricingLine()">
                <div class="col-4">
                    <div class="small text-secondary">Unit cost</div>
                    <div class="fw-semibold" x-text="currentPricingLine()?.cost ? ('$' + currentPricingLine().cost) : 'Not recorded'"></div>
                </div>
                <div class="col-4">
                    <div class="small text-secondary">Matrix price</div>
                    <div class="fw-semibold" data-ro-builder-pricing-matrix x-text="currentPricingLine()?.matrix_price ? ('$' + currentPricingLine().matrix_price) : 'Not recorded'"></div>
                </div>
                <div class="col-4">
                    <div class="small text-secondary">Current margin</div>
                    <div class="fw-semibold" x-text="currentPricingLine()?.margin != null ? (currentPricingLine().margin + '%') : 'Not recorded'"></div>
                </div>
            </div>
            <div class="d-flex gap-2 mb-2" data-ro-builder-pricing-mode>
                <span class="badge" x-bind:class="currentPricingLine()?.pricing_mode === 'matrix' ? 'bg-azure-lt' : 'bg-secondary-lt'">Matrix</span>
                <span class="badge" x-bind:class="currentPricingLine()?.pricing_mode === 'manual' ? 'bg-azure-lt' : 'bg-secondary-lt'">Manual price</span>
            </div>
            <p class="small text-secondary mb-2" x-show="!currentPricingLine()?.pricing_mode">Pricing mode not recorded</p>
            <p class="small mb-2">Unit price $<span x-text="currentPricingLine()?.sell || currentPricingLine()?.rate || ''"></span></p>
            <p class="small text-secondary mb-2" data-ro-builder-pricing-reason>
                <span x-show="currentPricingLine()?.rate_reason" x-text="currentPricingLine()?.rate_reason"></span>
                <span x-show="!currentPricingLine()?.rate_reason">Override reason not recorded</span>
            </p>
            <div class="table-responsive mb-3">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-end">Current</th>
                            <th class="text-end">Proposed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Line total</td>
                            <td class="text-end" x-text="currentPricingLine()?.labor_amount ?? currentPricingLine()?.total ?? '—'"></td>
                            <td class="text-end">Proposed not recorded</td>
                        </tr>
                        <tr>
                            <td>Estimate subtotal</td>
                            <td class="text-end">{{ $totals->format($totals->subtotalBeforeTaxCents()) }}</td>
                            <td class="text-end">Proposed not recorded</td>
                        </tr>
                        <tr>
                            <td>Tax</td>
                            <td class="text-end">{{ $totals->format($totals->taxCents()) }}</td>
                            <td class="text-end">Proposed not recorded</td>
                        </tr>
                        <tr>
                            <td>Estimate total</td>
                            <td class="text-end fw-semibold">{{ $totals->format($totals->totalCents()) }}</td>
                            <td class="text-end">Proposed not recorded</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="small text-secondary mb-2">Apply override is unused. No proposed price is recorded.</p>
            @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                @php $financialOptions = $financialPresenter->forLine($repairOrder, $concern, null, $settings, $mayCustomize); @endphp
                <div x-show="concernId === {{ $concern->id }}">
                    <p class="mb-2">Billing class {{ $concern->billingClassLabel() }}. Standing discount {{ $totals->format($totals->standingDiscountCents()) }}.</p>
                    <form method="post" action="{{ route('operations.repair-orders.concerns.billing-posture', [$repairOrder, $concern]) }}" class="mb-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <input type="hidden" name="return_to" value="builder">
                        <label class="form-label" for="builder-billing-{{ $concern->id }}">Billing class</label>
                        <select id="builder-billing-{{ $concern->id }}" name="billing_posture" class="form-select mb-2">
                            <option value="inherit" @selected($concern->inheritsCustomerBilling())>Use customer default</option>
                            @foreach ($billingOptions as $option)
                                <option value="{{ $option['labor_column_key'] }}" @selected(! $concern->inheritsCustomerBilling() && $concern->effectiveBillingClassKey() === $option['labor_column_key'])>{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-sm">Save billing class</button>
                    </form>
                    <form method="post" action="{{ route('operations.repair-orders.concerns.financial-treatment', [$repairOrder, $concern]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <input type="hidden" name="return_to" value="builder">
                        <label class="form-label" for="builder-tax-{{ $concern->id }}">Tax</label>
                        <select id="builder-tax-{{ $concern->id }}" name="financial_tax_selection" class="form-select mb-2">
                            @foreach (($financialOptions['tax_options'] ?? []) as $taxOption)
                                <option value="{{ $taxOption['value'] }}" @selected(($financialOptions['selected_tax_value'] ?? 'inherit') === $taxOption['value'])>{{ $taxOption['label'] }}</option>
                            @endforeach
                        </select>
                        <label class="form-label" for="builder-fee-{{ $concern->id }}">Shop fee</label>
                        <select id="builder-fee-{{ $concern->id }}" name="financial_shop_fee_mode" class="form-select mb-2">
                            @foreach (($financialOptions['fee_options'] ?? []) as $feeOption)
                                <option value="{{ $feeOption['value'] }}" @selected(($financialOptions['selected_fee_value'] ?? 'inherit') === $feeOption['value'])>{{ $feeOption['label'] }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-sm">Save tax and shop fee</button>
                    </form>
                </div>
            @endforeach
            <div class="ark-ro-builder-drawer__footer">
                <button type="button" class="btn" x-on:click="close()">Cancel</button>
            </div>
        </aside>
    </div>

    <div class="ark-ro-builder-drawer" data-ro-builder-payers-drawer x-show="panel === 'payers'" x-cloak>
        <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
        <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-payers-title">
            <div class="ark-ro-builder-drawer__header">
                <div>
                    <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-payers-title">Manage payers</h2>
                    <div class="text-secondary">{{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close manage payers">Close</button>
            </div>
            <div class="ark-ro-builder-drawer__body">
            <div class="d-flex gap-2 mb-3">
                <span class="badge bg-azure-lt">Customer only</span>
                <span class="badge bg-secondary-lt">Split payment not recorded</span>
            </div>
            <div class="card mb-3">
                <div class="card-body d-flex justify-content-between gap-3">
                    <div>
                        <div class="fw-semibold">{{ $customerName }}</div>
                        <div class="small text-secondary">{{ $repairOrder->customer?->customer_type ?: 'Retail' }}</div>
                    </div>
                    <div class="fw-semibold">100%</div>
                </div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <div class="small text-secondary">Payer type</div>
                    <div class="fw-semibold">{{ $repairOrder->warrantyOrganization?->name ? 'Warranty' : 'Customer' }}</div>
                </div>
                <div class="col-6">
                    <div class="small text-secondary">Company</div>
                    <div class="fw-semibold">{{ $repairOrder->warrantyOrganization?->name ?: 'Not recorded' }}</div>
                </div>
                <div class="col-6">
                    <div class="small text-secondary">Claim #</div>
                    <div class="fw-semibold">{{ filled($repairOrder->warranty_claim_reference) ? $repairOrder->warranty_claim_reference : 'Not recorded' }}</div>
                </div>
                <div class="col-6">
                    <div class="small text-secondary">Status</div>
                    <div class="fw-semibold">{{ $repairOrder->warrantyOrganization ? 'Recorded on this repair order' : 'Customer pays' }}</div>
                </div>
            </div>
            <p class="text-secondary">Coverage, responsibility, and payments stay distinct. Saving a claim does not approve work or post a payment.</p>
            <div class="fw-semibold mb-2">Coverage</div>
            <div class="table-responsive mb-3">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Job</th>
                            <th class="text-end">Estimate</th>
                            <th class="text-end">Eligible</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                            <tr>
                                <td>{{ $concern->summary }}</td>
                                <td class="text-end">{{ $totals->format($totals->concernSubtotalCents($concern->id)) }}</td>
                                <td class="text-end">Not recorded</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mb-3">
                <div class="small text-secondary">Deductible</div>
                <div class="fw-semibold">Deductible not recorded</div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <div class="fw-semibold mb-2">Breakdown</div>
                    <div class="d-flex justify-content-between gap-2 small">
                        <span class="text-secondary">Eligible amount</span>
                        <span>Not recorded</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 small">
                        <span class="text-secondary">Less deductible</span>
                        <span>Not recorded</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 small fw-semibold">
                        <span>Projected warranty payment</span>
                        <span>Not recorded</span>
                    </div>
                </div>
                <div class="col-6">
                    <div class="fw-semibold mb-2">Customer share</div>
                    <div class="d-flex justify-content-between gap-2 small">
                        <span class="text-secondary">Uncovered work</span>
                        <span>Not recorded</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 small">
                        <span class="text-secondary">Deductible</span>
                        <span>Not recorded</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 small">
                        <span class="text-secondary">Tax</span>
                        <span>{{ $totals->format($totals->taxCents()) }}</span>
                    </div>
                    <div class="d-flex justify-content-between gap-2 small fw-semibold">
                        <span>Customer share</span>
                        <span>{{ $totals->format($totals->totalCents()) }}</span>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-between gap-3 mb-2">
                <div class="small text-secondary">Total</div>
                <div class="fw-semibold">{{ $totals->format($totals->totalCents()) }}</div>
            </div>
            <p class="small text-secondary">No payment recorded.</p>
            @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                <div class="border rounded p-3 mb-2">
                    <div class="fw-semibold">{{ $concern->summary }}</div>
                    <div class="small text-secondary">{{ $concern->inheritsClassWarranty() ? 'Class warranty' : 'Warranty override' }}</div>
                    <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn btn-sm mt-2">Open warranty on job</a>
                </div>
            @endforeach
            </div>
            <div class="ark-ro-builder-drawer__footer">
                <button type="button" class="btn" x-on:click="close()">Cancel</button>
            </div>
        </aside>
    </div>

    @if ($canSeeProfit)
        <div class="ark-ro-builder-drawer" data-ro-builder-profit-drawer x-show="panel === 'profit'" x-cloak>
            <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
            <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-profit-title">
                <div class="ark-ro-builder-drawer__header">
                    <div>
                        <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                        <h2 class="h2 mb-0" id="ro-builder-profit-title">Order profitability</h2>
                        <div class="text-secondary">{{ $repairOrder->concerns->count() }} {{ \Illuminate\Support\Str::plural('job', $repairOrder->concerns->count()) }} · Projected</div>
                        <div class="text-secondary">{{ $vehicleTitle }}</div>
                    </div>
                    <div class="d-flex align-items-start gap-2">
                        <span class="badge bg-secondary-lt">Internal only</span>
                        <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close order profitability">Close</button>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <div class="small text-secondary">Sales</div>
                        <div class="fw-semibold">{{ $totals->format($salesExTax) }}</div>
                    </div>
                    <div class="col-4">
                        <div class="small text-secondary">Gross profit</div>
                        <div class="fw-semibold">Unknown</div>
                    </div>
                    <div class="col-4">
                        <div class="small text-secondary">Gross margin</div>
                        <div class="fw-semibold">Unknown</div>
                    </div>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th class="text-end">Sales</th>
                                <th class="text-end">Direct cost</th>
                                <th class="text-end">Gross profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Labor</td>
                                <td class="text-end">{{ $totals->format($totals->laborCents()) }}</td>
                                <td class="text-end">Unknown</td>
                                <td class="text-end">Unknown</td>
                            </tr>
                            <tr>
                                <td>Parts</td>
                                <td class="text-end">{{ $totals->format($totals->partsCents()) }}</td>
                                <td class="text-end">{{ $orderPartsCost === null ? 'Unknown' : $totals->format($orderPartsCost) }}</td>
                                <td class="text-end">{{ $partsGrossProfit === null ? 'Unknown' : $totals->format($partsGrossProfit) }}</td>
                            </tr>
                            <tr>
                                <td>Total</td>
                                <td class="text-end">{{ $totals->format($salesExTax) }}</td>
                                <td class="text-end">Unknown</td>
                                <td class="text-end">Unknown</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between gap-3 mb-2">
                    <div>
                        <div class="small text-secondary">Labor margin</div>
                        <div class="fw-semibold">Unknown</div>
                    </div>
                    <div class="text-end">
                        <div class="small text-secondary">Parts margin</div>
                        <div class="fw-semibold">{{ $partsMargin }}</div>
                    </div>
                </div>
                <div class="d-flex justify-content-between gap-3 mb-3">
                    <div>
                        <div class="small text-secondary">Billed hours</div>
                        <div class="fw-semibold">{{ rtrim(rtrim(number_format($billedHours, 2, '.', ''), '0'), '.') }} h</div>
                    </div>
                    <div class="text-end">
                        <div class="small text-secondary">Effective labor rate</div>
                        <div class="fw-semibold">{{ $effectiveLaborRate }}</div>
                    </div>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Job</th>
                                <th class="text-end">Revenue</th>
                                <th class="text-end">Gross profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($concernPayload as $concernRow)
                                <tr>
                                    <td>{{ $concernRow['summary'] }}</td>
                                    <td class="text-end">{{ $concernRow['subtotal'] }}</td>
                                    <td class="text-end">Unknown</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($canSeeFinancials)
                    <div class="small text-secondary mb-2">Parts cost {{ $orderPartsCost === null ? 'Unknown' : $totals->format($orderPartsCost) }} · Parts gross profit {{ $partsGrossProfit === null ? 'Unknown' : $totals->format($partsGrossProfit) }}</div>
                @endif
                <p class="small text-secondary">Sales exclude tax. Missing costs stay unknown. These figures use the existing estimate totals.</p>
                <div class="ark-ro-builder-drawer__footer">
                    <button type="button" class="btn btn-primary" x-on:click="close()">Done</button>
                </div>
            </aside>
        </div>
    @endif
</div>
@endunless
