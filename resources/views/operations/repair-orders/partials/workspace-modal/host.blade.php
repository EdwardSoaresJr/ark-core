@php
    use App\Ark\Operations\RepairOrders\ScopeEntryKind;
    use App\Ark\ShopMemory\ShopMemoryFeatures;
    use App\Ark\ShopMemory\ShopMemoryProviderCatalog;

    $isTerminal = $isTerminal ?? false;
    $editingLineId = $editingLineId ?? null;
    $engineOilServices = $engineOilServices ?? collect();
    $testingAuthorizations = $testingAuthorizations ?? collect();
    $evidenceGallery = $evidenceGallery ?? ['items' => collect(), 'concerns' => collect()];
    $evidenceItems = $evidenceGallery['items'] ?? collect();
    $customerDocuments = $customerDocuments ?? collect();
    $attachableDocuments = $attachableDocuments ?? collect();
    $evidenceConcerns = $evidenceGallery['concerns'] ?? collect();

    $defaultEntryKind = ScopeEntryKind::CustomerRequested;
    $problemLanguageEnabled = ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::HISTORICAL_CONCERN)
        || ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::TECHNICIAN_OBSERVATION)
        || ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::INSPECTION_FINDING)
        || ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::CUSTOMER_INTAKE);
    $aiRewriteEnabled = ShopMemoryFeatures::aiRewriteEnabled();
    $vocabularyUrl = route('operations.repair-orders.concerns.vocabulary-suggest', $repairOrder);
    $concernMemoryUrl = route('operations.repair-orders.concern-memory-suggest', $repairOrder);
    $intakeConfig = [
        'suggestUrl' => $problemLanguageEnabled ? $concernMemoryUrl : $vocabularyUrl,
        'suggestMode' => $problemLanguageEnabled ? 'shop_memory' : 'vocabulary',
        'defaultEntryKind' => $defaultEntryKind->value,
        'eventUrl' => route('operations.shop-memory.suggestion-events.store'),
        'rewriteUrl' => route('operations.repair-orders.ai-rewrite', $repairOrder),
        'aiRewriteEnabled' => $aiRewriteEnabled,
        'repairOrderId' => $repairOrder->id,
        'surface' => 'add_concern',
        'priorVisits' => $priorVisitMentions['suggestions'] ?? [],
    ];

    $initialTask = null;
    $initialContext = [];

    if ($editingLineId) {
        $editingLine = $repairOrder->lines->firstWhere('id', $editingLineId);
        $initialTask = 'edit-line';
        $initialContext = [
            'lineId' => $editingLineId,
            'lineLabel' => $editingLine?->type?->staffLabel() ?? 'Line',
            'lineType' => $editingLine?->type?->value,
        ];
    } elseif ($errors->has('summary') || $errors->has('observed_summary') || $errors->has('scope_entry_kind')) {
        $initialTask = 'concern';
    } elseif (old('type') && filled(old('repair_order_concern_id'))) {
        $type = (string) old('type');
        if (in_array($type, ['labor', 'part', 'sublet', 'note'], true)) {
            $initialTask = $type;
            $initialContext = [
                'lineType' => $type,
                'concernId' => (int) old('repair_order_concern_id'),
            ];
            if (filled(old('repair_order_work_group_id'))) {
                $initialContext['workGroupId'] = (int) old('repair_order_work_group_id');
            }
        }
    } elseif (old('title') && $errors->any()) {
        $initialTask = 'repair-action';
        $initialContext = [
            'concernId' => (int) old('repair_order_concern_id', 0),
        ];
    } elseif ($errors->has('visit_reason')) {
        $initialTask = 'visit-reason';
    } elseif ($errors->has('review_request')) {
        $initialTask = 'review-request';
        $initialContext = [
            'closePaid' => (string) old('close_paid', '') === '1',
        ];
    } elseif ($errors->hasAny(['customer_states', 'verified_findings', 'dtcs_summary', 'recommendation', 'summary'])
        && filled(old('summary'))) {
        $initialTask = 'concern-narrative';
    }

    $workspaceModalFragment = (bool) ($workspaceModalFragment ?? false);
    $deferWorkspaceModalPanels = ! $workspaceModalFragment
        && $initialTask === null
        && ! $errors->any();
    $workspaceModalSrc = $deferWorkspaceModalPanels
        ? route('operations.repair-orders.workspace-modal', $repairOrder)
        : null;
@endphp

{{-- Always host the Workspace Modal on RO show: identity/mileage authoring remains available after close. --}}
@unless ($workspaceModalFragment)
    <x-tabler.workspace-modal
        :initial-task="$isTerminal ? null : $initialTask"
        :initial-context="$isTerminal ? [] : $initialContext"
        :data-workspace-modal-src="$workspaceModalSrc"
    >
@endunless
        @unless ($deferWorkspaceModalPanels)
        @unless ($isTerminal)
        {{-- Add Work chooser - radio list, not a menu of buttons --}}
        <div data-workspace-modal-panel x-show="task === 'add-work'" x-cloak>
            <fieldset class="form-selectgroup form-selectgroup-boxes d-flex flex-column" data-workspace-add-work-chooser>
                <legend class="visually-hidden">What Would You Like to Add?</legend>
                @foreach ([
                    'concern' => ['Customer Concern', 'The problem or request the customer brought in.'],
                    'oil' => ['Engine Oil Service', 'Authorize a maintenance oil package for this vehicle.'],
                    'testing' => ['Testing Package', 'Authorize diagnostic or inspection testing.'],
                    'saved-work' => ['Canned Job', 'Add a canned job with its labor, parts, and fees.'],
                ] as $choiceValue => [$choiceTitle, $choiceHint])
                    <label class="form-selectgroup-item flex-fill">
                        <input
                            type="radio"
                            class="form-selectgroup-input"
                            name="add_work_choice"
                            value="{{ $choiceValue }}"
                            x-model="addWorkChoice"
                        >
                        <span class="form-selectgroup-label d-flex align-items-center p-3 text-start">
                            <span class="me-3">
                                <span class="form-selectgroup-check"></span>
                            </span>
                            <span>
                                <span class="d-block fw-bold text-body">{{ $choiceTitle }}</span>
                                <span class="d-block small text-secondary">{{ $choiceHint }}</span>
                            </span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
        </div>
        @endunless

        @unless ($isTerminal)
        {{-- Concern --}}
        <div data-workspace-modal-panel x-show="task === 'concern'" x-cloak>
            <div id="concern-store">
                @include('operations.repair-orders.partials.repair-order-estimate-new-scope-form', [
                    'repairOrder' => $repairOrder,
                    'estimateVersion' => $estimateVersion,
                    'intakeConfig' => $intakeConfig,
                    'popupMode' => true,
                    'hideSubmitActions' => true,
                    'workspaceModalForm' => 'concern',
                ])
            </div>
        </div>

        {{-- Line create (one form per repair action for correct pricing defaults) --}}
        @foreach ($repairOrder->concerns as $concern)
            @php
                $concernPartsMatrixKey = $concern->defaultPartsMatrix($partstechShopSettings ?? \App\Ark\Operations\Settings\ShopSettings::current(), $repairOrder->customer)['key'];
                $concernLaborDefaults = ($partstechShopSettings ?? \App\Ark\Operations\Settings\ShopSettings::current())
                    ->laborDefaultsForConcern($concern->billing_posture, $repairOrder->customer);
                $concernDefaultLaborRate = $concernLaborDefaults['rate'];
                $concernDefaultLaborCategoryKey = $concernLaborDefaults['category_key'];
                $concernLaborCategories = ($partstechShopSettings ?? \App\Ark\Operations\Settings\ShopSettings::current())
                    ->laborCategoriesForBillingPosture($concern->billing_posture);
                $concernDefaultPartPricingMode = $concern->billing_posture->prefersManualPartPricing() ? 'manual' : 'matrix';
                $concernDefaultPartSell = $concernDefaultPartPricingMode === 'manual' ? '0' : '';
                $lineCreateFinancialOptions = app(\App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter::class)
                    ->forLine(
                        $repairOrder,
                        $concern,
                        null,
                        mayCustomize: \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user())
                            || auth()->user()?->can('settings.manage'),
                    );
            @endphp
            @foreach ($concern->workGroups as $workGroup)
                @php
                    $allowedComposerTypes = $workGroup->allowedComposerLineTypes();
                    $suppressComposeLaborDescription = ! $workGroup->hasLaborAnchor();
                    $oldBelongs = (string) old('repair_order_work_group_id') === (string) $workGroup->id;
                    $defaultLineType = $oldBelongs ? old('type', '') : '';
                    $defaultLineDescription = $oldBelongs
                        ? old('description', '')
                        : '';
                    $defaultLineSell = $oldBelongs
                        ? old('unit_price', in_array(old('type'), ['part'], true) ? $concernDefaultPartSell : (in_array(old('type'), ['note'], true) ? '0' : $concernDefaultLaborRate))
                        : '';
                    $laborStoreNeedsAdvanced = $oldBelongs && (
                        old('labor_adjustment', 'normal') !== 'normal'
                        || old('labor_category_key', $concernDefaultLaborCategoryKey) !== $concernDefaultLaborCategoryKey
                        || old('labor_hours_overridden')
                        || filled(old('labor_override_reason'))
                    );
                @endphp
                <div
                    id="concern-authoring-line-{{ $workGroup->id }}"
                    data-concern-authoring="{{ $concern->id }}"
                    data-workspace-modal-panel
                    x-show="['labor','part','sublet','note'].includes(task) && String(context.workGroupId) === '{{ $workGroup->id }}'"
                    x-cloak
                >
                    <form
                        id="workspace-line-create-{{ $workGroup->id }}"
                        method="POST"
                        action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}"
                        data-workspace-modal-form="line-create"
                        data-worksheet-continuity
                        data-continuity-region="composer"
                        data-refresh-scope="worksheet"
                        data-saving-label="Saving…"
                        @submit.prevent="submitLine($event)"
                        x-data="arkPartPricing({ type: '{{ $defaultLineType }}', concernSummary: @js($concern->summary), pricingMode: '{{ $oldBelongs ? old('pricing_mode', $concernDefaultPartPricingMode) : $concernDefaultPartPricingMode }}', defaultPricingMode: '{{ $concernDefaultPartPricingMode }}', defaultPartSell: '{{ $concernDefaultPartSell }}', matrixKey: '{{ $oldBelongs ? old('pricing_matrix_key') : '' }}', explicitMatrix: {{ $oldBelongs && old('pricing_matrix_explicit') ? 'true' : 'false' }}, cost: '{{ $oldBelongs ? old('part_cost') : '' }}', sell: '{{ $defaultLineSell }}', sellEdited: {{ $oldBelongs && (old('unit_price_override') || old('labor_rate_overridden')) ? 'true' : 'false' }}, defaultLaborRate: '{{ $concernDefaultLaborRate }}', laborCategories: @js($concernLaborCategories), defaultLaborCategoryKey: @js($concernDefaultLaborCategoryKey), laborCategoryKey: @js($oldBelongs ? old('labor_category_key', $concernDefaultLaborCategoryKey) : $concernDefaultLaborCategoryKey), laborEnteredHours: @js($oldBelongs ? old('labor_entered_hours', '1.00') : '1.00'), laborAdjustment: @js($oldBelongs ? old('labor_adjustment', 'normal') : 'normal'), laborCustomFactor: @js($oldBelongs ? old('labor_adjustment_factor', '1.25') : '1.25'), laborReason: @js($oldBelongs ? old('labor_adjustment_reason', '') : ''), laborReasonCustom: @js($oldBelongs ? old('labor_adjustment_reason_custom', '') : ''), laborHoursOverridden: {{ $oldBelongs && old('labor_hours_overridden') ? 'true' : 'false' }}, laborFinalHours: @js($oldBelongs ? old('quantity', '1.00') : '1.00'), laborOverrideReason: @js($oldBelongs ? old('labor_override_reason', '') : ''), laborRateOverrideReason: @js($oldBelongs ? old('labor_rate_override_reason', '') : ''), laborAdjustExpanded: @js($laborStoreNeedsAdvanced) }, @js($partsMatrices), @js($concernPartsMatrixKey), '{{ route('operations.repair-orders.lines.pricing-preview', $repairOrder) }}')"
                    >
                        @csrf
                        <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                        <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                        <input type="hidden" name="repair_order_work_group_id" value="{{ $workGroup->id }}">
                        <input type="hidden" name="type" x-model="type">
                        @if ($oldBelongs && $errors->any())
                            <div class="alert alert-danger mb-2" data-workspace-modal-validation role="alert">
                                {{ $errors->first() ?: 'Could not save this line. Check the fields and try again.' }}
                            </div>
                        @endif

                                                <template x-if="hasLineType() && type !== 'part'">
                            <div class="mb-2" data-line-entry-panel="simple">
                                @include('operations.repair-orders.partials.repair-order-simple-line-entry', [
                                    'description' => $defaultLineDescription,
                                    'quantity' => $oldBelongs ? old('quantity', '1.00') : '1.00',
                                    'defaultNotesPrivate' => $defaultNotesPrivate,
                                    'laborCategories' => $concernLaborCategories,
                                    'suppressLaborDescription' => $suppressComposeLaborDescription,
                                    'repairTitle' => $workGroup->title,
                                    'laborMemoryUrl' => route('operations.repair-orders.labor-memory-suggest', $repairOrder),
                                    'repairOrder' => $repairOrder,
                                    'showSubmit' => false,
                                ])
                            </div>
                        </template>
                        <template x-if="hasLineType() && type === 'part'">
                            <div class="mb-2" data-line-entry-panel="part">
                                @include('operations.repair-orders.partials.repair-order-part-line-entry', [
                                    'partsMatrices' => $partsMatrices,
                                    'description' => $defaultLineDescription,
                                    'quantity' => $oldBelongs ? old('quantity', '1.00') : '1.00',
                                    'vendorId' => $oldBelongs ? old('vendor_id') : null,
                                    'vendorName' => $oldBelongs ? old('vendor_name') : '',
                                    'vendorControlId' => 'part-vendor-create',
                                    'partNumber' => $oldBelongs ? old('part_number') : '',
                                    'sourcingNotes' => $oldBelongs ? old('sourcing_notes') : '',
                                    'partSource' => $oldBelongs ? old('part_source') : null,
                                    'partClassification' => $oldBelongs ? old('part_classification') : null,
                                    'partWarrantyImpact' => $oldBelongs ? old('part_warranty_impact') : null,
                                    'hasCore' => $oldBelongs && old('has_core'),
                                    'saveOldPart' => $oldBelongs && old('save_old_part'),
                                    'showSubmit' => false,
                                ])
                            </div>
                        </template>
                        <template x-if="['labor','part','sublet','fee','package'].includes(type)">
                            <div class="mt-3" data-line-entry-panel="financial">
                                @include('operations.repair-orders.partials.repair-order-line-financial-controls', [
                                    'financialOptions' => $lineCreateFinancialOptions,
                                    'totals' => $totals ?? null,
                                    'repairOrder' => $repairOrder,
                                    'concern' => $concern,
                                    'line' => null,
                                    'lineType' => 'part',
                                    'controlId' => 'line-create-fin-'.$workGroup->id,
                                ])
                            </div>
                        </template>
                    </form>
                </div>
            @endforeach

            {{-- Scope-level line create (no Repair Action) - diagnostic concerns, standalone notes --}}
            @php
                $scopeOldBelongs = filled(old('repair_order_concern_id'))
                    && (string) old('repair_order_concern_id') === (string) $concern->id
                    && blank(old('repair_order_work_group_id'));
                $scopeDefaultLineType = $scopeOldBelongs ? old('type', '') : '';
                $scopeDefaultLineDescription = $scopeOldBelongs ? old('description', '') : '';
                $scopeDefaultLineSell = $scopeOldBelongs
                    ? old('unit_price', in_array(old('type'), ['part'], true) ? $concernDefaultPartSell : (in_array(old('type'), ['note'], true) ? '0' : $concernDefaultLaborRate))
                    : '';
                $scopeLaborStoreNeedsAdvanced = $scopeOldBelongs && (
                    old('labor_adjustment', 'normal') !== 'normal'
                    || old('labor_category_key', $concernDefaultLaborCategoryKey) !== $concernDefaultLaborCategoryKey
                    || old('labor_hours_overridden')
                    || filled(old('labor_override_reason'))
                );
            @endphp
            <div
                id="concern-authoring-line-concern-{{ $concern->id }}"
                data-concern-authoring="{{ $concern->id }}"
                data-workspace-modal-panel
                x-show="['labor','part','sublet','note'].includes(task) && String(context.concernId) === '{{ $concern->id }}' && (context.workGroupId == null || context.workGroupId === '')"
                x-cloak
            >
                <form
                    id="workspace-line-create-concern-{{ $concern->id }}"
                    method="POST"
                    action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}"
                    data-workspace-modal-form="line-create"
                    data-worksheet-continuity
                    data-continuity-region="composer"
                    data-refresh-scope="worksheet"
                    data-saving-label="Saving…"
                    @submit.prevent="submitLine($event)"
                    x-data="arkPartPricing({ type: '{{ $scopeDefaultLineType }}', concernSummary: @js($concern->summary), pricingMode: '{{ $scopeOldBelongs ? old('pricing_mode', $concernDefaultPartPricingMode) : $concernDefaultPartPricingMode }}', defaultPricingMode: '{{ $concernDefaultPartPricingMode }}', defaultPartSell: '{{ $concernDefaultPartSell }}', matrixKey: '{{ $scopeOldBelongs ? old('pricing_matrix_key') : '' }}', explicitMatrix: {{ $scopeOldBelongs && old('pricing_matrix_explicit') ? 'true' : 'false' }}, cost: '{{ $scopeOldBelongs ? old('part_cost') : '' }}', sell: '{{ $scopeDefaultLineSell }}', sellEdited: {{ $scopeOldBelongs && (old('unit_price_override') || old('labor_rate_overridden')) ? 'true' : 'false' }}, defaultLaborRate: '{{ $concernDefaultLaborRate }}', laborCategories: @js($concernLaborCategories), defaultLaborCategoryKey: @js($concernDefaultLaborCategoryKey), laborCategoryKey: @js($scopeOldBelongs ? old('labor_category_key', $concernDefaultLaborCategoryKey) : $concernDefaultLaborCategoryKey), laborEnteredHours: @js($scopeOldBelongs ? old('labor_entered_hours', '1.00') : '1.00'), laborAdjustment: @js($scopeOldBelongs ? old('labor_adjustment', 'normal') : 'normal'), laborCustomFactor: @js($scopeOldBelongs ? old('labor_adjustment_factor', '1.25') : '1.25'), laborReason: @js($scopeOldBelongs ? old('labor_adjustment_reason', '') : ''), laborReasonCustom: @js($scopeOldBelongs ? old('labor_adjustment_reason_custom', '') : ''), laborHoursOverridden: {{ $scopeOldBelongs && old('labor_hours_overridden') ? 'true' : 'false' }}, laborFinalHours: @js($scopeOldBelongs ? old('quantity', '1.00') : '1.00'), laborOverrideReason: @js($scopeOldBelongs ? old('labor_override_reason', '') : ''), laborRateOverrideReason: @js($scopeOldBelongs ? old('labor_rate_override_reason', '') : ''), laborAdjustExpanded: @js($scopeLaborStoreNeedsAdvanced) }, @js($partsMatrices), @js($concernPartsMatrixKey), '{{ route('operations.repair-orders.lines.pricing-preview', $repairOrder) }}')"
                >
                    @csrf
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                    <input type="hidden" name="type" x-model="type">
                    @if ($scopeOldBelongs && $errors->any())
                        <div class="alert alert-danger mb-2" data-workspace-modal-validation role="alert">
                            {{ $errors->first() ?: 'Could not save this line. Check the fields and try again.' }}
                        </div>
                    @endif

                                        <template x-if="hasLineType() && type !== 'part'">
                        <div class="mb-2" data-line-entry-panel="simple">
                            @include('operations.repair-orders.partials.repair-order-simple-line-entry', [
                                'description' => $scopeDefaultLineDescription,
                                'quantity' => $scopeOldBelongs ? old('quantity', '1.00') : '1.00',
                                'defaultNotesPrivate' => $defaultNotesPrivate,
                                'laborCategories' => $concernLaborCategories,
                                'suppressLaborDescription' => false,
                                'repairTitle' => $concern->summary,
                                'laborMemoryUrl' => route('operations.repair-orders.labor-memory-suggest', $repairOrder),
                                'repairOrder' => $repairOrder,
                                'showSubmit' => false,
                            ])
                        </div>
                    </template>
                    <template x-if="hasLineType() && type === 'part'">
                        <div class="mb-2" data-line-entry-panel="part">
                            @include('operations.repair-orders.partials.repair-order-part-line-entry', [
                                'partsMatrices' => $partsMatrices,
                                'description' => $scopeDefaultLineDescription,
                                'quantity' => $scopeOldBelongs ? old('quantity', '1.00') : '1.00',
                                'vendorId' => $scopeOldBelongs ? old('vendor_id') : null,
                                'vendorName' => $scopeOldBelongs ? old('vendor_name') : '',
                                'vendorControlId' => 'part-vendor-scope-create',
                                'partNumber' => $scopeOldBelongs ? old('part_number') : '',
                                'sourcingNotes' => $scopeOldBelongs ? old('sourcing_notes') : '',
                                'partSource' => $scopeOldBelongs ? old('part_source') : null,
                                'partClassification' => $scopeOldBelongs ? old('part_classification') : null,
                                'partWarrantyImpact' => $scopeOldBelongs ? old('part_warranty_impact') : null,
                                'hasCore' => $scopeOldBelongs && old('has_core'),
                                'saveOldPart' => $scopeOldBelongs && old('save_old_part'),
                                'showSubmit' => false,
                            ])
                        </div>
                    </template>
                    <template x-if="['labor','part','sublet','fee','package'].includes(type)">
                        <div class="mt-3" data-line-entry-panel="financial">
                            @include('operations.repair-orders.partials.repair-order-line-financial-controls', [
                                'financialOptions' => $lineCreateFinancialOptions,
                                'totals' => $totals ?? null,
                                'repairOrder' => $repairOrder,
                                'concern' => $concern,
                                'line' => null,
                                'lineType' => 'part',
                                'controlId' => 'line-create-fin-concern-'.$concern->id,
                            ])
                        </div>
                    </template>
                </form>
            </div>

            {{-- Add Repair Action for this concern --}}
            <div
                data-workspace-modal-panel
                x-show="task === 'repair-action' && String(context.concernId) === '{{ $concern->id }}'"
                x-cloak
            >
                <form
                    method="POST"
                    action="{{ route('operations.repair-orders.concerns.work-groups.store', [$repairOrder, $concern]) }}"
                    data-workspace-modal-form="repair-action"
                    data-refresh-scope="worksheet"
                    data-saving-label="Saving…"
                    @submit.prevent="submitWorksheetForm($event)"
                >
                    @csrf
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                    <label class="form-label" for="workspace-repair-action-title-{{ $concern->id }}">What Are We Doing?</label>
                    <input
                        id="workspace-repair-action-title-{{ $concern->id }}"
                        name="title"
                        required
                        value="{{ (string) old('repair_order_concern_id') === (string) $concern->id ? old('title') : '' }}"
                        placeholder="e.g. Replace water pump"
                        class="form-control"
                    >
                    <div class="form-hint">Name the repair - labor hours hang under it.</div>
                </form>
            </div>
        @endforeach

        {{-- Engine Oil --}}
        <div data-workspace-modal-panel x-show="task === 'oil'" x-cloak>
            <form
                method="POST"
                action="{{ route('operations.repair-orders.maintenance.engine-oil.store', $repairOrder) }}"
                data-workspace-modal-form="oil"
                data-refresh-scope="worksheet"
                data-saving-label="Saving…"
                @submit.prevent="submitWorksheetForm($event)"
            >
                @csrf
                <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                <p class="mb-0">
                    Authorize Engine Oil Service on this repair order. ARK creates the concern, repair action, and package line through Maintenance Service authority.
                </p>
                @if ($engineOilServices->isNotEmpty())
                    <div class="alert alert-warning mt-3 mb-0">
                        An Engine Oil Service already exists on this repair order. Submitting again is idempotent.
                    </div>
                @endif
            </form>
        </div>

        {{-- Testing Package --}}
        <div data-workspace-modal-panel x-show="task === 'testing'" x-cloak>
            <form
                method="POST"
                action="{{ route('operations.repair-orders.work-authorization.testing.store', $repairOrder) }}"
                data-workspace-modal-form="testing"
                data-refresh-scope="worksheet"
                data-saving-label="Saving…"
                @submit.prevent="submitWorksheetForm($event)"
            >
                @csrf
                <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                <p class="mb-0">
                    Authorize a Testing Package. ARK creates the concern, repair action, and package line through Work Authorization.
                </p>
            </form>
        </div>

        {{-- Canned Job picker. Selection previews. Apply is a separate action. --}}
        <div
            data-workspace-modal-panel
            x-show="task === 'saved-work'"
            x-cloak
            x-data="arkSavedWorkPicker({
                searchUrl: @js(route('operations.work-templates.search')),
                previewUrlTemplate: @js('/app/repair-orders/'.$repairOrder->id.'/work-templates/__TEMPLATE__/preview'),
                recallUrlTemplate: @js('/app/repair-orders/'.$repairOrder->id.'/work-templates/__TEMPLATE__/historical-recall'),
                concernId: context.concernId || null,
                priorities: @js(collect(\App\Ark\Operations\RepairOrders\RecommendationPriority::cases())->map(fn ($priority) => ['value' => $priority->value, 'label' => $priority->staffLabel()])->push(['value' => 'information_only', 'label' => 'Information Only'])->values()->all()),
                defaultPosture: @js(''),
            })"
            x-init="boot()"
        >
            <form
                method="POST"
                action="{{ route('operations.repair-orders.work-templates.apply', $repairOrder) }}"
                data-workspace-modal-form="saved-work"
                data-refresh-scope="worksheet"
                data-saving-label="Adding…"
                @submit.prevent="if (! canSubmit()) { return; }; $root.submitWorksheetForm($event)"
            >
                @csrf
                <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                <input type="hidden" name="work_template_id" :value="selectedId || ''">
                <input type="hidden" name="lock_version" :value="lockVersion || ''">
                <input type="hidden" name="preview_fingerprint" :value="previewFingerprint || ''">
                <input type="hidden" name="confirm_duplicate" :value="duplicateConfirmed ? '1' : '0'">
                <input type="hidden" name="repair_order_concern_id" :value="concernId || ''">
                <input type="hidden" name="recommendation_posture" :value="concernId ? '' : recommendationPosture">
                <input type="hidden" name="historical_labor_hours" :value="applyHoursValue()">
                <input type="hidden" name="historical_match_tier" :value="recall?.tier || ''">
                <input type="hidden" name="historical_labor_confirmed" :value="laborConfirmed ? '1' : '0'">

                <label class="form-label" for="workspace-saved-work-search">Search Canned Jobs</label>
                <input
                    id="workspace-saved-work-search"
                    type="search"
                    x-model="query"
                    @input.debounce.200ms="search()"
                    @keydown="onSearchKey($event)"
                    class="form-control"
                    placeholder="Job title, part, or note"
                    autocomplete="off"
                >

                <label class="form-label mt-3" for="workspace-saved-work-category">Category</label>
                <select
                    id="workspace-saved-work-category"
                    class="form-select"
                    x-model="category"
                    @change="changeCategory()"
                >
                    <option value="all">All</option>
                    <option value="uncategorized">Uncategorized</option>
                    <option
                        x-show="filterState !== 'ok' && category !== 'all' && category !== 'uncategorized'"
                        :value="filterState !== 'ok' ? category : ''"
                        :hidden="filterState === 'ok' || category === 'all' || category === 'uncategorized'"
                        :disabled="filterState === 'ok'"
                        x-text="filterState !== 'ok' ? category : ''"
                    ></option>
                    <template x-for="option in categories" :key="option.key">
                        <option :value="option.key" x-text="option.label"></option>
                    </template>
                </select>

                <div x-show="loading" class="small text-secondary mt-2">Loading canned jobs…</div>
                <div x-show="errorMessage" class="small mt-2 text-danger" x-text="errorMessage" role="alert"></div>
                <div x-show="filterState !== 'ok'" class="small mt-2 text-danger" x-text="filterMessage" role="alert"></div>

                <div
                    class="list-group mt-3 overflow-auto"
                    style="max-height: 18rem"
                    role="listbox"
                    aria-label="Canned Jobs"
                    @keydown="onSearchKey($event)"
                >
                    <template x-for="(item, index) in results" :key="item.id">
                        <button
                            type="button"
                            class="list-group-item list-group-item-action"
                            role="option"
                            :data-canned-job-index="index"
                            :class="selectedId === item.id ? 'active' : ''"
                            :aria-selected="selectedId === item.id"
                            @click="select(item, index)"
                        >
                            <span class="fw-bold d-block" x-text="item.title"></span>
                            <span class="small text-secondary" x-text="item.category_label"></span>
                        </button>
                    </template>
                    <div x-show="! loading && ! errorMessage && filterState === 'ok' && results.length === 0" class="list-group-item small text-secondary">No matching canned jobs.</div>
                </div>

                <button
                    type="button"
                    class="btn btn-sm mt-2"
                    x-show="hasMore && ! loading"
                    x-cloak
                    @click="loadMore()"
                >More Canned Jobs</button>

                <div x-show="previewLoading" class="small text-secondary mt-3">Loading preview…</div>

                <div x-show="preview" x-cloak class="card card-sm mt-3" data-saved-work-selected>
                    <div class="card-body small">
                        <div class="fw-bold mb-1" x-text="preview?.title"></div>
                        <div class="text-secondary mb-2" x-text="preview?.category_label"></div>
                        <p class="mb-2" x-show="preview?.description" x-text="preview?.description"></p>
                        <p class="text-secondary mb-3">
                            Adds a Repair Action.
                            <span x-text="preview?.destination?.kind === 'existing_concern' ? ('Concern: ' + preview.destination.label) : 'New concern.'"></span>
                        </p>

                        <div x-show="! concernId" x-cloak class="mb-3">
                            <label class="form-label" for="workspace-saved-work-priority">Priority</label>
                            <select id="workspace-saved-work-priority" x-model="recommendationPosture" class="form-select">
                                <option value="">Use Canned Job Priority</option>
                                <template x-for="opt in priorities" :key="opt.value">
                                    <option :value="opt.value" x-text="opt.label"></option>
                                </template>
                            </select>
                        </div>

                        <div x-show="recallLoading" class="text-secondary mb-3">Checking shop history…</div>

                        <div x-show="! recallLoading && recall && recall.tier !== 'none'" class="border rounded p-2 mb-3">
                            <div class="subheader mb-1">
                                Historical Recall
                                <span class="badge bg-secondary-lt ms-1" x-text="recall?.tier_label"></span>
                            </div>
                            <div class="fw-medium" x-text="recall?.comparable_vehicle_summary"></div>
                            <div class="text-secondary" x-text="recall?.sample_label"></div>
                            <template x-for="reason in (recall?.reasons || [])" :key="reason">
                                <div class="text-secondary" x-text="reason"></div>
                            </template>
                        </div>

                        <div x-show="! recallLoading && recall && recall.tier === 'none'" class="text-secondary mb-3">
                            No comparable shop history found.
                        </div>

                        <div class="mb-3">
                            <div class="subheader mb-1">Labor</div>
                            <div x-show="recall?.prepares_labor">
                                <label class="visually-hidden" for="workspace-saved-work-hours">Labor Hours</label>
                                <input
                                    id="workspace-saved-work-hours"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    x-model="laborHours"
                                    class="form-control form-control-sm d-inline-block"
                                    style="width: 5rem"
                                >
                                <span>hr</span>
                            </div>
                            <template x-if="! recall?.prepares_labor">
                                <div>
                                    <template x-for="line in linesOf('labor')" :key="'labor-'+line.id">
                                        <div>
                                            <span x-text="line.description"></span>
                                            <span x-show="line.hours" x-text="' · ' + line.hours + ' hr'"></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <div class="text-secondary mt-1" x-text="recall?.source_label"></div>
                            <div
                                x-show="recall?.prepares_labor && recall?.min_hours != null"
                                class="text-secondary"
                                x-text="recall ? ('Range ' + recall.min_hours + '–' + recall.max_hours + ' hr') : ''"
                            ></div>
                            <div
                                x-show="recall?.tier === 'possible' && recall?.median_hours != null"
                                class="text-secondary mt-1"
                                x-text="recall ? ('Historical reference: ' + recall.median_hours + ' hr') : ''"
                            ></div>
                            <label x-show="recall?.requires_review" class="form-check mt-2 mb-0">
                                <input type="checkbox" class="form-check-input" x-model="laborConfirmed">
                                <span class="form-check-label">Use Suggested Hours from Shop History</span>
                            </label>
                        </div>

                        <div class="mb-3">
                            <div class="subheader mb-1">Parts</div>
                            <template x-for="line in linesOf('part')" :key="'part-'+line.id">
                                <div>
                                    <span x-text="line.description"></span>
                                    <span x-text="' × ' + line.quantity"></span>
                                    <span class="text-secondary" x-show="line.unknown_cost"> · Cost Unknown</span>
                                    <span class="text-secondary" x-show="line.unresolved_sell"> · Sell Price Unresolved</span>
                                </div>
                            </template>
                        </div>

                        <div class="mb-3">
                            <div class="subheader mb-1">Fees</div>
                            <template x-for="line in linesOf('fee')" :key="'fee-'+line.id">
                                <div>
                                    <span x-text="line.description"></span>
                                    <span x-text="' × ' + line.quantity"></span>
                                </div>
                            </template>
                        </div>

                        <div class="mb-3">
                            <div class="subheader mb-1">Notes</div>
                            <template x-for="line in linesOf('note')" :key="'note-'+line.id">
                                <div x-text="line.description"></div>
                            </template>
                            <div x-show="preview?.internal_note" class="text-secondary" x-text="preview?.internal_note"></div>
                        </div>

                        <div x-show="incompletePricing().length > 0" class="mb-3" role="status">
                            <div class="subheader mb-1">Incomplete Pricing</div>
                            <template x-for="line in incompletePricing()" :key="'incomplete-'+line.id">
                                <div x-text="line.description"></div>
                            </template>
                        </div>

                        <div x-show="duplicates.length > 0" class="border rounded p-2" role="status">
                            <div class="fw-medium mb-1">This canned job is already on this repair order.</div>
                            <template x-for="duplicate in duplicates" :key="duplicate.work_group_id">
                                <div class="text-secondary" x-text="duplicate.concern + ' · ' + duplicate.repair_action"></div>
                            </template>
                            <label class="form-check mt-2 mb-0">
                                <input type="checkbox" class="form-check-input" x-model="duplicateConfirmed">
                                <span class="form-check-label">Apply It Again</span>
                            </label>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        @include('operations.repair-orders.partials.workspace-modal.present-panels', [
            'repairOrder' => $repairOrder,
            'estimateVersion' => $estimateVersion,
            'technicians' => $technicians ?? collect(),
        ])

        @unless ($isTerminal)
            @include('operations.repair-orders.partials.repair-order-deferred-add-forms')
        @endunless

        {{-- Edit existing line. Opening this mount does not refresh the worksheet. --}}
        @php
            $editingLine = $editingLineId ? $repairOrder->lines->firstWhere('id', $editingLineId) : null;
        @endphp
        <div
            id="worksheet-line-editor"
            @if ($editingLine)
                data-editor-line-id="{{ $editingLine->id }}"
                data-editor-line-label="{{ $editingLine->type?->staffLabel() ?? 'Line' }}"
                data-editor-line-type="{{ $editingLine->type?->value }}"
            @endif
        >
            @if ($editingLine)
                <div data-workspace-modal-panel x-show="task === 'edit-line'" x-cloak data-workspace-modal-form="edit-line-wrap">
                    @php
                        $editConcern = $repairOrder->concerns->firstWhere('id', $editingLine->repair_order_concern_id);
                        $editWorkGroup = $editConcern?->workGroups->firstWhere('id', $editingLine->repair_order_work_group_id);
                    @endphp
                    @if ($editConcern)
                        @include('operations.repair-orders.partials.workspace-modal.edit-line', [
                            'line' => $editingLine,
                            'concern' => $editConcern,
                            'workGroup' => $editWorkGroup,
                            'repairOrder' => $repairOrder,
                            'estimateVersion' => $estimateVersion,
                            'totals' => $totals,
                            'partsMatrices' => $partsMatrices,
                            'laborCategories' => $laborCategories,
                            'defaultLaborRate' => $defaultLaborRate,
                            'defaultNotesPrivate' => $defaultNotesPrivate,
                            'partstechShopSettings' => $partstechShopSettings ?? \App\Ark\Operations\Settings\ShopSettings::current(),
                            'isTerminal' => $isTerminal,
                        ])
                    @endif
                </div>
            @endif
        </div>
        @endunless

        {{-- Evidence: list when present; attach only when writable --}}
        <div data-workspace-modal-panel x-show="task === 'evidence'" x-cloak>
            @if ($evidenceItems->isNotEmpty())
                <div class="list-group mb-3" data-workspace-evidence-list>
                    @foreach ($evidenceItems as $item)
                        <div class="list-group-item d-flex align-items-center gap-3">
                            <a
                                href="{{ $item['url'] }}"
                                target="_blank"
                                rel="noopener"
                                class="avatar avatar-lg flex-shrink-0 overflow-hidden"
                                aria-label="Open {{ $item['type_label'] }}"
                            >
                                @if ($item['is_image'])
                                    <img src="{{ $item['url'] }}" alt="" class="w-100 h-100 object-fit-cover">
                                @elseif ($item['is_video'])
                                    <span class="small fw-bold">VIDEO</span>
                                @else
                                    <span class="small fw-bold">PDF</span>
                                @endif
                            </a>
                            <div class="flex-fill" style="min-width: 0">
                                <div class="fw-medium">
                                    {{ $item['type_label'] }}
                                    @if ($item['is_primary'])
                                        <span class="badge bg-yellow-lt ms-1">Primary</span>
                                    @endif
                                </div>
                                @if (filled($item['caption']))
                                    <div class="small text-secondary">{{ $item['caption'] }}</div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @unless ($isTerminal)
                <form
                    method="POST"
                    action="{{ route('operations.repair-orders.evidence.store', $repairOrder) }}"
                    enctype="multipart/form-data"
                    data-workspace-modal-form="evidence"
                    data-refresh-scope="worksheet"
                    data-saving-label="Saving…"
                    @submit.prevent="submitWorksheetForm($event)"
                >
                    @csrf
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="workspace-evidence-file">File</label>
                            <input id="workspace-evidence-file" name="file" type="file" required accept="image/*,video/*,application/pdf" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="workspace-evidence-target">Attach To</label>
                            <select
                                id="workspace-evidence-target"
                                name="attachable_id"
                                required
                                class="form-select"
                                onchange="document.getElementById('workspace-evidence-attachable-kind').value = this.options[this.selectedIndex].dataset.kind"
                            >
                                <option value="{{ $repairOrder->id }}" data-kind="repair_order" selected>General (This RO)</option>
                                @foreach ($evidenceConcerns as $concern)
                                    <option value="{{ $concern['id'] }}" data-kind="concern">{{ \Illuminate\Support\Str::limit($concern['summary'], 40) }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="attachable_kind" id="workspace-evidence-attachable-kind" value="repair_order">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="workspace-evidence-caption">Caption</label>
                            <input id="workspace-evidence-caption" name="caption" type="text" maxlength="500" placeholder="What was seen (not a diagnosis)" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-check mb-0">
                                <input type="checkbox" name="as_primary" value="1" class="form-check-input">
                                <span class="form-check-label">Primary</span>
                            </label>
                        </div>
                        <input type="hidden" name="source" value="upload">
                    </div>
                </form>
            @endunless
        </div>

        {{-- Customer / RO Documents - paperwork, not Evidence --}}
        <div data-workspace-modal-panel x-show="task === 'document'" x-cloak>
            @php
                $roDocuments = $customerDocuments ?? collect();
            @endphp

            @unless ($isTerminal)
                @include('operations.documents.partials.add-document-panel-tabler', [
                    'customer' => $repairOrder->customer,
                    'repairOrder' => $repairOrder,
                    'storeUrl' => route('operations.repair-orders.documents.store', $repairOrder),
                    'scanUrl' => route('operations.repair-orders.documents.scan', $repairOrder),
                    'attachUrl' => route('operations.repair-orders.documents.attach', $repairOrder),
                    'attachableDocuments' => $attachableDocuments ?? collect(),
                ])
            @endunless

            @if ($roDocuments->isNotEmpty())
                <div @class(['list-group', 'mt-3' => ! $isTerminal]) data-workspace-document-list>
                    @foreach ($roDocuments as $doc)
                        <div class="list-group-item" x-data="{ emailOpen: false }">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div style="min-width: 0">
                                    <a
                                        href="{{ $doc['viewer_url'] }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="d-block text-truncate fw-bold"
                                    >{{ $doc['title'] }}</a>
                                    <div class="small text-secondary">
                                        {{ $doc['type_label'] }}
                                        @if (($doc['email_send_count'] ?? 0) > 0)
                                            · Emailed {{ $doc['email_send_count'] }}×
                                        @endif
                                    </div>
                                </div>
                                <div class="btn-list flex-nowrap flex-shrink-0">
                                    <a
                                        href="{{ $doc['viewer_url'] }}"
                                        target="_blank"
                                        rel="noopener"
                                        class="btn btn-sm"
                                    >Open</a>
                                    @canany([
                                        \App\Ark\Runtime\Authorization\ArkCapability::CustomersManage->value,
                                        \App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value,
                                    ])
                                        <button
                                            type="button"
                                            class="btn btn-sm"
                                            :aria-expanded="emailOpen"
                                            @click="emailOpen = ! emailOpen"
                                        >Email</button>
                                    @endcanany
                                </div>
                            </div>
                            <div class="mt-2" x-show="emailOpen" x-cloak>
                                @include('operations.documents.partials.document-email-form', [
                                    'customer' => $repairOrder->customer,
                                    'doc' => $doc,
                                    'compact' => true,
                                    'ui' => 'tabler',
                                ])
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @include('operations.repair-orders.partials.workspace-modal.identity-panels', [
            'repairOrder' => $repairOrder,
            'estimateVersion' => $estimateVersion,
            'isTerminal' => $isTerminal,
        ])

        {{-- Review request: closeout (closePaid) and post-close follow-up --}}
        @php
            $reviewRequestModal = $reviewRequest ?? app(\App\Ark\Operations\Messaging\ReviewRequestProjection::class)->for($repairOrder);
        @endphp
        <div data-workspace-modal-panel x-show="task === 'review-request' && context.closePaid" x-cloak>
            @include('operations.repair-orders.partials.repair-order-review-request-panel', [
                'repairOrder' => $repairOrder,
                'estimateVersion' => $estimateVersion,
                'reviewRequest' => $reviewRequestModal,
                'closePaid' => true,
                'modal' => true,
            ])
        </div>
        <div data-workspace-modal-panel x-show="task === 'review-request' && ! context.closePaid" x-cloak>
            @include('operations.repair-orders.partials.repair-order-review-request-panel', [
                'repairOrder' => $repairOrder,
                'estimateVersion' => $estimateVersion,
                'reviewRequest' => $reviewRequestModal,
                'closePaid' => false,
                'modal' => true,
            ])
        </div>
        @endunless
@unless ($workspaceModalFragment)
    </x-tabler.workspace-modal>
@endunless
