<x-operations.app title="Repair Order - RO #{{ $repairOrder->repair_order_id }}" :printing="true" ui="tabler">
    @php
        $isTerminal = $repairOrder->isTerminal();
        $statusCatalog = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class);
        $lifecycleOptions = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class)
            ->allowedTargetSlugs($repairOrder->status->value, auth()->user());
        $closeVariantOptions = $statusCatalog->allowedCloseVariants($repairOrder->status, auth()->user());
    @endphp
    <script>
        (() => {
            const lineScrollKey = 'ark:repair-order:{{ $repairOrder->repair_order_id }}:line-scroll';
            const concernScrollKey = 'ark:repair-order:{{ $repairOrder->repair_order_id }}:concern-scroll';
            const pendingLineScroll = sessionStorage.getItem(lineScrollKey);
            const pendingConcernScroll = sessionStorage.getItem(concernScrollKey);

            window.preserveRepairOrderLineScroll = (lineId) => {
                const line = document.getElementById(`line-${lineId}`);

                if (! line) {
                    return;
                }

                sessionStorage.setItem(lineScrollKey, JSON.stringify({
                    lineId,
                    top: line.getBoundingClientRect().top,
                }));
            };

            window.preserveRepairOrderConcernScroll = (concernId) => {
                const concern = document.getElementById(`concern-${concernId}`);

                if (! concern) {
                    return;
                }

                sessionStorage.setItem(concernScrollKey, JSON.stringify({
                    concernId,
                    top: concern.getBoundingClientRect().top,
                }));
            };

            const restoreScroll = (pendingScroll, storageKey, idPrefix, idKey) => {
                if (! pendingScroll) {
                    return;
                }

                sessionStorage.removeItem(storageKey);

                requestAnimationFrame(() => {
                    const saved = JSON.parse(pendingScroll);
                    const target = document.getElementById(`${idPrefix}-${saved[idKey]}`);

                    if (! target) {
                        return;
                    }

                    window.scrollBy({
                        top: target.getBoundingClientRect().top - saved.top,
                        left: 0,
                        behavior: 'instant',
                    });
                });
            };

            restoreScroll(pendingLineScroll, lineScrollKey, 'line', 'lineId');
            restoreScroll(pendingConcernScroll, concernScrollKey, 'concern', 'concernId');
        })();

        window.arkPartPricing = (config, matrices, defaultMatrixKey, previewUrl) => ({
            type: config.type || '',
            concernSummary: config.concernSummary || '',
            pricingMode: config.pricingMode || config.defaultPricingMode || 'matrix',
            defaultPricingMode: config.defaultPricingMode || 'matrix',
            defaultPartSell: config.defaultPartSell ?? '',
            matrixKey: config.matrixKey || defaultMatrixKey || (matrices.find((matrix) => matrix.is_default)?.key ?? matrices[0]?.key ?? ''),
            previewPricingMethod: '',
            defaultMatrixKey: defaultMatrixKey || (matrices.find((matrix) => matrix.is_default)?.key ?? matrices[0]?.key ?? ''),
            defaultLaborRate: config.defaultLaborRate || '',
            laborCategories: config.laborCategories || [],
            defaultLaborCategoryKey: config.defaultLaborCategoryKey || '',
            laborCategoryKey: config.laborCategoryKey || config.defaultLaborCategoryKey || '',
            laborEnteredHours: config.laborEnteredHours || '1.00',
            laborAdjustment: config.laborAdjustment || 'normal',
            laborCustomFactor: config.laborCustomFactor || '1.25',
            laborReason: config.laborReason || '',
            laborReasonCustom: config.laborReasonCustom || '',
            laborHoursOverridden: Boolean(config.laborHoursOverridden),
            laborFinalHours: config.laborFinalHours || config.laborEnteredHours || '1.00',
            laborOverrideReason: config.laborOverrideReason || '',
            laborRateOverrideReason: config.laborRateOverrideReason || '',
            laborRatePinned: Boolean(config.laborRatePinned),
            laborSavedRate: config.sell || '',
            repriceLabor: false,
            laborAdjustExpanded: Boolean(config.laborAdjustExpanded),
            laborDescriptionExpanded: Boolean(config.laborDescriptionExpanded),
            explicitMatrix: Boolean(config.explicitMatrix),
            cost: config.cost || '',
            sell: config.sell || '',
            markup: config.markup || '',
            sellEdited: Boolean(config.sellEdited),
            {{-- Edit forms: keep server sell until cost/matrix change. Init preview must not dirty Cancel. --}}
            preservePersistedSell: Boolean(config.preservePersistedSell),
            laborCharge: config.laborCharge || '',
            laborChargeEdited: Boolean(config.laborChargeEdited),
            useCalculatedLaborChargeFlag: false,
            guidance: '',
            marginPercentage: null,
            matrixMarginPercentage: null,
            markupPercentage: null,
            previewTimer: null,
            lineEntryScrollTimer: null,
            previewSequence: 0,
            previewing: false,
            pricingSelection: '',
            releasePersistedSell() {
                this.preservePersistedSell = false;
            },
            notifyLineEditorSettled() {
                const root = this.$el;

                if (! root?.dispatchEvent) {
                    return;
                }

                root.dispatchEvent(new CustomEvent('ark-line-editor-settled', {
                    bubbles: true,
                    detail: { type: this.type || null },
                }));
            },
            hasLineType() {
                return this.type !== '';
            },
            formHasLineType(form) {
                if (this.hasLineType()) {
                    return true;
                }

                const typeInput = form?.querySelector('input[name="type"]');

                return Boolean(typeInput?.value?.trim());
            },
            syncFormLineType(form) {
                if (! form || ! this.type) {
                    return;
                }

                const typeInput = form.querySelector('input[name="type"]');

                if (typeInput) {
                    typeInput.value = this.type;
                }

                // Alpine x-model / x-if can lag one frame behind; force priced fields into FormData.
                const sellInput = form.querySelector('input[name="unit_price"]');

                if (sellInput && this.sell != null && String(this.sell).trim() !== '') {
                    sellInput.value = String(this.sell);
                }

                const laborChargeInput = form.querySelector('input[name="labor_charge"]');

                if (laborChargeInput && this.laborCharge != null && String(this.laborCharge).trim() !== '') {
                    laborChargeInput.value = String(this.laborCharge);
                }

                const costInput = form.querySelector('input[name="part_cost"]');

                if (costInput && this.cost != null) {
                    costInput.value = String(this.cost);
                }
            },
            init() {
                this.$watch('type', (value) => {
                    if (value !== '') {
                        this.scrollLineEntryIntoView();
                    }
                });

                if (! this.hasLineType()) {
                    return;
                }

                if (this.type === 'part' && ! this.explicitMatrix) {
                    this.pricingMode = this.defaultPricingMode;
                    this.matrixKey = this.defaultMatrixKey;
                    if (this.pricingMode === 'manual') {
                        this.pricingSelection = 'manual';
                        if (! this.sell) {
                            this.sell = this.defaultPartSell;
                        }
                    }
                } else if (this.type === 'labor') {
                    this.initializeLaborAuthority();
                    this.onLaborAuthorityInput();
                } else if (this.type === 'sublet') {
                    this.syncSubletMarkupFromCostAndSell();
                    this.queuePreview(0);
                }

                this.pricingSelection = this.pricingMode === 'manual' ? 'manual' : this.matrixKey;
                this.queuePreview(0);
                this.scrollLineEntryIntoView();
                this.$nextTick(() => {
                    this.applyPartPullFlagCoupling();

                    // Matrix edit lines skip sell mutation; settle immediately so modal baseline is honest.
                    if (this.preservePersistedSell || (this.type !== 'part' && this.type !== 'sublet')) {
                        this.notifyLineEditorSettled();
                    }
                });
            },
            applyPartPullFlagCoupling() {
                const coreCheckbox = this.$el.querySelector('input[name="has_core"][type="checkbox"]');
                const saveCheckbox = this.$el.querySelector('input[name="save_old_part"][type="checkbox"]');

                if (! coreCheckbox || ! saveCheckbox) {
                    return;
                }

                if (coreCheckbox.checked) {
                    saveCheckbox.checked = true;
                }
            },
            onCoreChargeToggle() {
                this.applyPartPullFlagCoupling();
            },
            onSaveOldPartToggle(event) {
                const coreCheckbox = this.$el.querySelector('input[name="has_core"][type="checkbox"]');

                if (coreCheckbox?.checked && ! event.target.checked) {
                    event.target.checked = true;
                }
            },
            selectLineType(selectedType) {
                this.onTypeChange(selectedType);
            },
            onTypeChange(selectedType = null) {
                if (selectedType !== null) {
                    this.type = selectedType;
                }

                if (this.type !== 'part') {
                    this.pricingMode = 'manual';
                    this.cost = '';
                    this.guidance = '';
                    this.marginPercentage = null;
                    this.matrixMarginPercentage = null;
                    this.markupPercentage = null;
                    this.sellEdited = false;
                    this.markup = '';
                    if (this.type === 'labor') {
                        this.initializeLaborAuthority();
                    } else if (this.type === 'sublet') {
                        this.sell = '';
                    } else if (this.type === 'note') {
                        this.sell = '0';
                    }
                } else if (! this.explicitMatrix) {
                    this.pricingMode = this.defaultPricingMode;
                    this.matrixKey = this.defaultMatrixKey;
                    this.pricingSelection = this.pricingMode === 'manual' ? 'manual' : this.matrixKey;
                    this.explicitMatrix = true;
                    this.sell = this.pricingMode === 'manual' ? this.defaultPartSell : '';
                    this.sellEdited = this.pricingMode === 'manual' && this.defaultPartSell !== '';
                    this.queuePreview(0);
                } else if (! this.pricingMode) {
                    this.pricingMode = this.defaultPricingMode;
                    this.pricingSelection = this.pricingMode === 'manual' ? 'manual' : this.matrixKey;
                }
            },
            scrollLineEntryIntoView() {
                if (! this.hasLineType()) {
                    return;
                }

                // Workspace modal hosts line editors in a fixed dialog. Window scrolling
                // fights body overflow locking and visually oscillates the dialog size.
                if (this.$el?.closest?.('#workspace-modal-host, [data-workspace-modal-open="1"]')) {
                    return;
                }

                window.clearTimeout(this.lineEntryScrollTimer);

                this.lineEntryScrollTimer = window.setTimeout(() => {
                    this.$nextTick(() => {
                        requestAnimationFrame(() => {
                            requestAnimationFrame(() => {
                                const form = this.$el;
                                const picker = form.querySelector('.ops-line-type-picker');

                                if (! picker) {
                                    return;
                                }

                                const panel = form.querySelector(
                                    this.type === 'part'
                                        ? '[data-line-entry-panel="part"]'
                                        : '[data-line-entry-panel="simple"]',
                                );
                                const padding = 16;
                                const pickerRect = picker.getBoundingClientRect();
                                const panelRect = panel?.getBoundingClientRect();
                                const blockTop = panelRect && panelRect.height > 0
                                    ? panelRect.top
                                    : pickerRect.top;
                                const blockBottom = pickerRect.bottom;
                                const viewportTop = padding;
                                const viewportBottom = window.innerHeight - padding;
                                const blockHeight = blockBottom - blockTop;
                                const maxVisible = window.innerHeight - (padding * 2);
                                let delta = 0;

                                if (blockBottom > viewportBottom) {
                                    delta = blockBottom - viewportBottom;
                                }

                                const topAfter = blockTop - delta;

                                if (topAfter < viewportTop) {
                                    if (blockHeight <= maxVisible) {
                                        delta += topAfter - viewportTop;
                                    } else {
                                        const uplift = viewportTop - topAfter;
                                        const pickerSlack = viewportBottom - (blockBottom - delta);

                                        if (pickerSlack > 0) {
                                            delta -= Math.min(uplift, pickerSlack);
                                        } else if (blockBottom <= viewportBottom) {
                                            delta = blockTop - viewportTop;
                                        }
                                    }
                                }

                                if (Math.abs(delta) > 2) {
                                    window.scrollBy({ top: delta, behavior: 'smooth' });
                                }
                            });
                        });
                    });
                }, 50);
            },
            onCostInput() {
                this.releasePersistedSell();
                this.queuePreview(120);
            },
            onSubletCostInput() {
                this.releasePersistedSell();

                if (String(this.markup).trim() !== '' && ! this.sellEdited) {
                    this.applySubletMarkupToSell();
                }

                this.queuePreview(120);
            },
            onSubletMarkupInput() {
                this.releasePersistedSell();
                this.applySubletMarkupToSell();
                this.queuePreview(120);
            },
            applySubletMarkupToSell() {
                const cost = Number.parseFloat(this.cost);
                const markup = Number.parseFloat(this.markup);

                if (! Number.isFinite(cost) || cost <= 0 || ! Number.isFinite(markup) || markup < 0) {
                    return;
                }

                this.sell = (cost * (1 + markup / 100)).toFixed(2);
                this.sellEdited = false;
            },
            syncSubletMarkupFromCostAndSell() {
                const cost = Number.parseFloat(this.cost);
                const sell = Number.parseFloat(this.sell);

                if (! Number.isFinite(cost) || cost <= 0 || ! Number.isFinite(sell) || sell <= 0) {
                    this.markup = '';

                    return;
                }

                this.markup = (((sell - cost) / cost) * 100).toFixed(2).replace(/\.?0+$/, '');
            },
            subletPricingGuidance() {
                if (this.guidance) {
                    return this.guidance;
                }

                return 'Enter vendor cost, apply markup, or set sell price directly.';
            },
            onCostBlur() {
                this.releasePersistedSell();
                this.queuePreview(0);
            },
            onPricingSelectionChange(event) {
                const selection = event?.target?.value ?? this.pricingSelection;
                this.pricingSelection = selection;
                this.pricingMode = selection === 'manual' ? 'manual' : 'matrix';
                this.previewPricingMethod = '';
                this.releasePersistedSell();

                if (this.pricingMode === 'matrix') {
                    this.matrixKey = selection;
                    this.explicitMatrix = true;
                    this.sellEdited = false;

                    if (String(this.cost).trim() !== '') {
                        this.sell = '';
                    }
                } else {
                    this.explicitMatrix = true;
                }

                clearTimeout(this.previewTimer);

                if (this.type !== 'part') {
                    return;
                }

                this.$nextTick(() => this.refreshPreview());
            },
            onSellInput() {
                if (this.type === 'labor' && ! this.laborCategoryAllowsModifiers()) {
                    this.sellEdited = false;
                    this.laborRateOverrideReason = '';
                    this.sell = this.laborRatePinned ? this.laborSavedRate : this.laborPolicyRate();
                    this.syncLaborChargeFromRate();

                    return;
                }

                this.releasePersistedSell();
                this.sellEdited = true;

                if (this.type === 'labor') {
                    this.laborChargeEdited = false;
                    this.useCalculatedLaborChargeFlag = false;
                    this.syncLaborChargeFromRate();
                }

                if (this.type === 'sublet') {
                    this.syncSubletMarkupFromCostAndSell();
                }

                this.queuePreview();
            },
            calculatedLaborCharge() {
                const hours = Number.parseFloat(this.laborFinalHours) || 0;
                const rate = Number.parseFloat(this.sell) || 0;

                return (hours * rate).toFixed(2);
            },
            syncLaborChargeFromRate() {
                if (this.type !== 'labor' || this.laborChargeEdited) {
                    return;
                }

                this.laborCharge = this.calculatedLaborCharge();
            },
            onLaborChargeInput() {
                if (this.type !== 'labor' || ! this.laborCategoryAllowsModifiers()) {
                    this.laborChargeEdited = false;
                    this.syncLaborChargeFromRate();

                    return;
                }

                this.laborChargeEdited = true;
                this.useCalculatedLaborChargeFlag = false;
                this.sellEdited = false;
                this.laborRateOverrideReason = '';
            },
            useCalculatedLaborCharge() {
                if (this.type !== 'labor') {
                    return;
                }

                this.laborChargeEdited = false;
                this.useCalculatedLaborChargeFlag = true;
                this.laborCharge = this.calculatedLaborCharge();
            },
            usePolicyLaborRate() {
                if (this.type !== 'labor') {
                    return;
                }

                this.laborRatePinned = false;
                this.repriceLabor = true;
                this.sellEdited = false;
                this.laborRateOverrideReason = '';
                this.laborChargeEdited = false;
                this.useCalculatedLaborChargeFlag = true;
                this.onLaborCategoryChange(false);
            },
            laborPolicyRate() {
                const category = this.selectedLaborCategory();

                return category ? (category.rate_cents / 100).toFixed(2) : '';
            },
            laborRateDiffersFromPolicy() {
                const policyRate = this.laborPolicyRate();

                return this.type === 'labor'
                    && ! this.laborChargeEdited
                    && policyRate !== ''
                    && (Number.parseFloat(this.sell) || 0).toFixed(2) !== policyRate;
            },
            suggestionText() {
                return this.guidance;
            },
            scopeHint() {
                if (! this.concernSummary) {
                    return '';
                }

                const summary = String(this.concernSummary);
                const trimmed = summary.length > 42 ? `${summary.slice(0, 39)}…` : summary;

                return ` · ${trimmed}`;
            },
            descriptionPlaceholder() {
                const examples = {
                    labor: 'e.g. Diagnose check engine light',
                    part: 'e.g. Oil filter - OEM',
                    note: 'e.g. Customer will decide at next visit',
                    fee: 'e.g. Shop Supplies / Hazmat',
                    sublet: 'e.g. Alignment at tire shop',
                };
                const labels = {
                    labor: 'Labor Description',
                    part: 'Part Description',
                    note: 'Note for This Scope',
                    fee: 'Fee Description',
                    sublet: 'Sublet Description',
                };

                return `${labels[this.type] || 'Line Description'}${this.scopeHint()} - ${examples[this.type] || 'required'}`;
            },
            descriptionFieldLabel() {
                const labels = {
                    labor: 'Labor Description',
                    note: 'Note for This Scope',
                    fee: 'Fee Description',
                    sublet: 'Sublet Description',
                };

                return labels[this.type] || 'Description';
            },
            pricingHeading() {
                const headings = {
                    labor: 'Labor Rate',
                    fee: 'Fee Amount',
                    sublet: 'Sublet Pricing',
                };

                return headings[this.type] || 'Pricing';
            },
            sellFieldLabel() {
                if (this.type === 'labor') {
                    return 'Labor Rate';
                }

                if (this.type === 'sublet') {
                    return 'Sublet Rate';
                }

                return 'Amount';
            },
            quantityFieldLabel() {
                if (this.type === 'labor') {
                    return 'Hours';
                }

                return 'Quantity';
            },
            addLineButtonLabel() {
                const labels = {
                    labor: 'Add Labor',
                    note: 'Add Note',
                    fee: 'Add Fee',
                    sublet: 'Add Sublet',
                };

                return labels[this.type] || 'Add';
            },
            selectedLaborCategory() {
                return this.laborCategories.find((category) => category.key === this.laborCategoryKey)
                    || this.laborCategories[0]
                    || null;
            },
            laborCategoryAllowsModifiers() {
                const category = this.selectedLaborCategory();

                return category ? category.allows_modifiers !== false : true;
            },
            clearLaborModifiersIfLocked() {
                if (this.laborCategoryAllowsModifiers()) {
                    return;
                }

                this.laborAdjustment = 'normal';
                this.laborReason = '';
                this.laborReasonCustom = '';
                this.laborHoursOverridden = false;
                this.laborOverrideReason = '';
                this.laborRateOverrideReason = '';
                this.laborAdjustExpanded = false;
                this.sellEdited = false;
                this.laborChargeEdited = false;
                this.useCalculatedLaborChargeFlag = false;
                this.sell = this.laborRatePinned ? this.laborSavedRate : this.laborPolicyRate();

                this.onLaborAuthorityInput();
            },
            laborAdjustmentFactor() {
                const factors = {
                    normal: 1,
                    difficult: 1.25,
                    severe: 1.5,
                };

                if (this.laborAdjustment === 'custom') {
                    const custom = Number.parseFloat(this.laborCustomFactor);

                    return Number.isFinite(custom) && custom >= 1 ? custom : 1;
                }

                return factors[this.laborAdjustment] ?? 1;
            },
            laborRoundingIncrement(rule) {
                const increments = {
                    exact: null,
                    tenth: 0.1,
                    quarter: 0.25,
                    half: 0.5,
                };

                return increments[rule] ?? 0.25;
            },
            laborRoundingLabel(rule) {
                const labels = {
                    exact: 'exact hours',
                    tenth: '0.1 hr',
                    quarter: '0.25 hr',
                    half: '0.5 hr',
                };

                return labels[rule] ?? '0.25 hr';
            },
            roundLaborHours(hours, rule) {
                if (rule === 'exact') {
                    return Math.round(hours * 100) / 100;
                }

                const increment = this.laborRoundingIncrement(rule);

                return Math.ceil((hours / increment) - 1e-9) * increment;
            },
            laborCalculatedHours() {
                const category = this.selectedLaborCategory();

                if (! category) {
                    return Number.parseFloat(this.laborEnteredHours) || 0;
                }

                const entered = Number.parseFloat(this.laborEnteredHours) || 0;
                const adjusted = entered * this.laborAdjustmentFactor();
                const minimum = Number.parseFloat(category.minimum_hours) || 0;
                const afterMinimum = Math.max(adjusted, minimum);

                return this.roundLaborHours(afterMinimum, category.rounding_rule);
            },
            laborNeedsAdvancedPanel() {
                if (! this.laborCategoryAllowsModifiers()) {
                    return false;
                }

                return this.laborAdjustment !== 'normal'
                    || this.laborHoursOverridden
                    || Boolean(this.laborOverrideReason);
            },
            toggleLaborAdjustExpanded() {
                if (! this.laborCategoryAllowsModifiers()) {
                    return;
                }

                if (this.laborAdjustExpanded) {
                    this.laborAdjustment = 'normal';
                    this.laborReason = '';
                    this.laborReasonCustom = '';
                    this.onLaborAuthorityInput();
                }

                this.laborAdjustExpanded = ! this.laborAdjustExpanded;
            },
            laborCanBillEnteredHours() {
                if (! this.laborCategoryAllowsModifiers()) {
                    return false;
                }

                const entered = Number.parseFloat(this.laborEnteredHours) || 0;
                const final = Number.parseFloat(this.laborFinalHours) || 0;

                return Math.abs(entered - final) >= 0.005;
            },
            billEnteredHours() {
                this.laborFinalHours = (Number.parseFloat(this.laborEnteredHours) || 0).toFixed(2);
                this.onLaborFinalHoursInput();
            },
            useCalculatedLaborHours() {
                this.laborHoursOverridden = false;
                this.laborOverrideReason = '';
                this.onLaborAuthorityInput();
            },
            laborMinimumApplied() {
                const category = this.selectedLaborCategory();

                if (! category) {
                    return false;
                }

                const entered = Number.parseFloat(this.laborEnteredHours) || 0;
                const adjusted = entered * this.laborAdjustmentFactor();
                const minimum = Number.parseFloat(category.minimum_hours) || 0;

                return adjusted < minimum && minimum > 0;
            },
            laborMinimumMessage() {
                if (this.type !== 'labor' || ! this.laborMinimumApplied()) {
                    return '';
                }

                const category = this.selectedLaborCategory();
                const entered = Number.parseFloat(this.laborEnteredHours) || 0;
                const calculated = this.laborCalculatedHours();

                return `${category.name} minimum applied: ${entered.toFixed(2)} hr → ${calculated.toFixed(2)} hr`;
            },
            laborRoundingMessage() {
                if (this.type !== 'labor' || this.laborHoursOverridden || this.laborMinimumApplied()) {
                    return '';
                }

                const category = this.selectedLaborCategory();

                if (! category || category.rounding_rule === 'exact') {
                    return '';
                }

                const entered = Number.parseFloat(this.laborEnteredHours) || 0;
                const adjusted = entered * this.laborAdjustmentFactor();
                const minimum = Number.parseFloat(category.minimum_hours) || 0;
                const afterMinimum = Math.max(adjusted, minimum);
                const calculated = this.laborCalculatedHours();

                if (Math.abs(afterMinimum - calculated) < 0.005) {
                    return '';
                }

                return `Rounded up to ${this.laborRoundingLabel(category.rounding_rule)}: ${afterMinimum.toFixed(2)} hr → ${calculated.toFixed(2)} hr`;
            },
            initializeLaborAuthority() {
                if (! this.laborCategoryKey && this.defaultLaborCategoryKey) {
                    this.laborCategoryKey = this.defaultLaborCategoryKey;
                }

                if (! this.laborEnteredHours) {
                    this.laborEnteredHours = '1.00';
                }

                if (! this.laborAdjustExpanded && this.laborNeedsAdvancedPanel()) {
                    this.laborAdjustExpanded = true;
                }

                this.clearLaborModifiersIfLocked();

                if (this.sellEdited || this.laborRatePinned) {
                    this.onLaborAuthorityInput();
                } else {
                    this.onLaborCategoryChange(false);
                }
            },
            onLaborCategoryChange(recalculate = true) {
                if (recalculate && this.laborRatePinned) {
                    this.laborRatePinned = false;
                    this.repriceLabor = true;
                }

                if (this.laborPolicyRate() !== '') {
                    this.sell = this.laborPolicyRate();
                    this.sellEdited = false;
                    this.laborRateOverrideReason = '';
                }

                if (recalculate) {
                    this.laborChargeEdited = false;
                    this.useCalculatedLaborChargeFlag = true;
                }

                this.clearLaborModifiersIfLocked();

                if (recalculate) {
                    this.onLaborAuthorityInput();
                } else {
                    this.syncLaborChargeFromRate();
                }
            },
            onLaborAuthorityInput() {
                if (! this.laborHoursOverridden) {
                    this.laborFinalHours = this.laborCalculatedHours().toFixed(2);
                }

                this.syncLaborChargeFromRate();
            },
            onLaborFinalHoursInput() {
                const calculated = this.laborCalculatedHours().toFixed(2);

                this.laborHoursOverridden = this.laborFinalHours !== calculated;
            },
            laborAdjustmentRequiresReason() {
                return this.laborAdjustment !== 'normal';
            },
            laborAuthorityPreview() {
                const category = this.selectedLaborCategory();

                if (! category || this.type !== 'labor') {
                    return '';
                }

                const calculated = this.laborCalculatedHours().toFixed(2);
                const adjustmentLabel = {
                    normal: 'Normal',
                    difficult: 'Difficult (+25%)',
                    severe: 'Severe (+50%)',
                    custom: `Custom (×${this.laborAdjustmentFactor().toFixed(2)})`,
                }[this.laborAdjustment] || 'Normal';

                let preview = `Book ${this.laborEnteredHours} hr · ${category.name} · ${adjustmentLabel} · Calculated ${calculated} hr`;

                if (this.laborHoursOverridden) {
                    preview += ` · Advisor override ${this.laborFinalHours} hr`;
                }

                if (this.laborChargeEdited) {
                    preview += ` · Manual charge $${this.laborCharge}`;
                } else if (this.sellEdited) {
                    preview += ` · Custom rate $${this.sell}/hr · Charge $${this.laborCharge || this.calculatedLaborCharge()}`;
                } else if (this.laborRatePinned && this.laborRateDiffersFromPolicy()) {
                    preview += ` · Saved rate $${this.sell}/hr (policy now $${this.laborPolicyRate()}/hr) · Charge $${this.laborCharge || this.calculatedLaborCharge()}`;
                } else {
                    preview += ` · Charge $${this.laborCharge || this.calculatedLaborCharge()}`;
                }

                return preview;
            },
            simpleLineGuidance() {
                const guidance = {
                    labor: 'Book hours are what you quote. Billable hours apply category minimums and rounding - edit billable hours directly or use Bill book hours.',
                    fee: 'Flat fee or per-quantity shop charge on the estimate.',
                    sublet: 'Vendor work billed through this scope - enter cost, markup, or sell price. Rolls into labor totals.',
                };

                return guidance[this.type] || '';
            },
            quantityPlaceholder() {
                if (this.type === 'labor') {
                    return 'Hours';
                }

                return 'Qty';
            },
            sellFieldLabel() {
                if (this.pricingMode !== 'matrix' || this.sellEdited) {
                    return 'Sell Price';
                }

                const matrix = (matrices || []).find((candidate) => candidate.key === this.matrixKey);
                const method = this.previewPricingMethod || (matrix && matrix.pricing_method) || 'matrix';

                if (method === 'progressive') {
                    return 'Sell (Progressive)';
                }

                if (method === 'target_gross_margin') {
                    return 'Sell (Target Margin)';
                }

                return 'Sell (From Matrix)';
            },
            sellPlaceholder() {
                if (this.type === 'part' && this.pricingMode === 'matrix') {
                    return 'Suggested Sell $';
                }

                if (this.type === 'labor') {
                    return 'Labor Rate $';
                }

                if (this.type === 'sublet') {
                    return 'Sell Price $';
                }

                if (this.type === 'fee') {
                    return 'Fee Amount $';
                }

                if (this.type === 'note') {
                    return 'No Charge';
                }

                return 'Sell $';
            },
            costPlaceholder() {
                return 'Your Cost $';
            },
            vendorPlaceholder() {
                return 'Vendor - e.g. Worldpac, NAPA';
            },
            partNumberPlaceholder() {
                return 'Manufacturer Part #';
            },
            sourcingPlaceholder() {
                return 'Source, ETA, or order note';
            },
            queuePreview(delay = 200) {
                clearTimeout(this.previewTimer);

                if (this.type !== 'part' && this.type !== 'sublet') {
                    return;
                }

                this.previewTimer = setTimeout(() => this.refreshPreview(), delay);
            },
            applyMatrixSellFromServer(payload) {
                if (this.pricingMode !== 'matrix' || this.sellEdited || this.preservePersistedSell) {
                    return;
                }

                if (payload.sell_from_matrix != null && payload.sell_from_matrix !== '') {
                    this.sell = payload.sell_from_matrix;

                    return;
                }

                if (payload.suggested_sell) {
                    this.sell = payload.suggested_sell.replace('$', '').replace(/,/g, '');

                    return;
                }

                if (! String(this.cost).trim()) {
                    this.sell = '';
                }
            },
            worksheetFormFrom(eventOrForm) {
                if (eventOrForm instanceof HTMLFormElement) {
                    return eventOrForm;
                }

                return eventOrForm?.target?.closest?.('form') ?? eventOrForm?.currentTarget ?? null;
            },
            async invokeWorksheetSubmit(form) {
                const worksheet = this.$el.closest('[data-worksheet-root]')?._x_dataStack?.[0];

                if (typeof worksheet?.submitWorksheetForm === 'function') {
                    await worksheet.submitWorksheetForm(form);

                    return;
                }

                if (typeof this.$parent?.submitWorksheetForm === 'function') {
                    await this.$parent.submitWorksheetForm(form);

                    return;
                }

                form?.submit();
            },
            async submitLine(event) {
                const worksheet = this.$el.closest('[data-worksheet-root]')?._x_dataStack?.[0];

                if (worksheet?.worksheetBusyPending || worksheet?.worksheetSaving) {
                    worksheet?.surfaceWorksheetMessage?.(
                        'Still saving the last change. Wait a moment, then try again.',
                    );

                    return;
                }

                const form = this.worksheetFormFrom(event);

                if (! form || ! this.formHasLineType(form)) {
                    worksheet?.surfaceWorksheetMessage?.(
                        'Choose a line type (labor, part, fee, sublet, or note) before adding.',
                    );

                    return;
                }

                this.syncFormLineType(form);

                if (this.type === 'labor' && this.laborCategoryAllowsModifiers() && this.sellEdited && ! this.laborChargeEdited) {
                    const reason = String(this.laborRateOverrideReason ?? '').trim();

                    if (reason === '') {
                        const modal = document.querySelector('#workspace-modal-host')?._x_dataStack?.[0];

                        if (modal) {
                            modal.validationMessage = 'Custom labor rate needs a reason - choose Menu / package price for a flat PPI, or another reason.';
                            modal.saving = false;
                        }

                        worksheet?.surfaceWorksheetMessage?.(
                            'Choose a rate override reason before saving custom labor.',
                            { tone: 'warn' },
                        );
                        this.$nextTick(() => form.querySelector('[name="labor_rate_override_reason"]')?.focus());

                        return;
                    }
                }

                if (this.type === 'part') {
                    this.explicitMatrix = true;
                }

                if (this.type === 'part' && this.pricingMode === 'matrix' && String(this.cost).trim() !== '' && ! this.sellEdited) {
                    try {
                        await Promise.race([
                            this.refreshPreview(),
                            new Promise((resolve) => setTimeout(resolve, 4000)),
                        ]);
                    } catch {
                        // Server prices the line authoritatively on save.
                    }
                }

                await this.invokeWorksheetSubmit(form);
            },
            async refreshPreview() {
                const requestId = ++this.previewSequence;
                this.previewing = true;
                const controller = new AbortController();
                const timeoutId = setTimeout(() => controller.abort(), 8000);

                try {
                    const description = this.$el?.querySelector?.('[name="description"]')?.value
                        || this.$el?.closest?.('form')?.querySelector?.('[name="description"]')?.value
                        || '';
                    const params = {
                        type: this.type,
                        part_cost: this.cost,
                        pricing_mode: this.pricingMode,
                        pricing_matrix_key: this.matrixKey,
                        pricing_matrix_explicit: this.explicitMatrix ? '1' : '0',
                        unit_price_override: this.sellEdited ? '1' : '0',
                        description,
                    };
                    const partSource = this.$el?.querySelector?.('[name="part_source"]')?.value
                        || this.$el?.closest?.('form')?.querySelector?.('[name="part_source"]')?.value
                        || '';

                    if (partSource) {
                        params.part_source = partSource;
                    }

                    if (this.sellEdited || this.pricingMode === 'manual') {
                        params.unit_price = this.sell;
                    }

                    const response = await fetch(previewUrl, {
                        method: 'POST',
                        body: new URLSearchParams(params),
                        signal: controller.signal,
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        },
                    });

                    if (! response.ok) {
                        this.guidance = 'Server pricing guidance is unavailable.';

                        return;
                    }

                    const payload = await response.json();

                    if (requestId !== this.previewSequence) {
                        return;
                    }

                    this.guidance = payload.guidance || '';
                    this.marginPercentage = payload.margin_percentage;
                    this.matrixMarginPercentage = payload.matrix_margin_percentage;
                    this.markupPercentage = payload.markup_percentage;
                    this.previewPricingMethod = payload.pricing_method || payload.parts_pricing_provenance?.pricing_method || '';
                    this.applyMatrixSellFromServer(payload);

                    if (this.type === 'sublet' && ! this.sellEdited && ! this.preservePersistedSell && payload.markup_percentage) {
                        this.markup = payload.markup_percentage;
                    }
                } catch {
                    this.guidance = 'Server pricing guidance is unavailable.';
                } finally {
                    clearTimeout(timeoutId);

                    if (requestId === this.previewSequence) {
                        this.previewing = false;
                        this.notifyLineEditorSettled();
                    }
                }
            },
        });

        @include('operations.repair-orders.partials.ark-line-financial-controls-script')


    </script>

    @php
        $partsTechLauncher = app(App\Ark\Operations\Parts\PartsTechCatalogLauncher::class);
        $partstechPoNumber = $partsTechLauncher->poNumber($repairOrder);
        $partstechPrepareUrl = $partsTechLauncher->usesRemoteCartPreparation(auth()->user())
            ? route('operations.repair-orders.partstech.prepare', $repairOrder)
            : '';
        $canImportPartstechQuote = $partsTechLauncher->usesRemoteCartPreparation(auth()->user());
        $repairOrder->loadMissing('customer');
        $partstechShopSettings = App\Ark\Operations\Settings\ShopSettings::current();
        $defaultPartsMatrixKey = $partstechShopSettings->defaultPartsMatrix()['key'];
        $partstechCatalogUrl = $partsTechLauncher->launchUrl($repairOrder);
        $partstechBlockedReason = $partsTechLauncher->blockedReason($repairOrder);
        $partstechCatalogWarning = $partsTechLauncher->catalogWarning($repairOrder);
        $partsCatalogs = app(App\Ark\Operations\Parts\PartsCatalogConnections::class)
            ->forRepairOrder($repairOrder, auth()->user());
        $laborGuideConcernId = $repairOrder->concerns->count() === 1
            ? $repairOrder->concerns->first()->id
            : null;
        $rteLaborGuide = app(App\Ark\Operations\LaborGuides\Rte\RteLaborGuideContext::class)
            ->forRepairOrder($repairOrder, $laborGuideConcernId);
        $rteLaborConcerns = $repairOrder->concerns
            ->map(fn ($concern): array => [
                'id' => $concern->id,
                'summary' => $concern->summary,
            ])
            ->values()
            ->all();
        $laborGuides = app(App\Ark\Operations\LaborGuides\LaborGuideConnections::class)
            ->forRepairOrder($repairOrder, $laborGuideConcernId, $rteLaborGuide);
        $estimateToolbarPersistUrl = route('operations.estimate-toolbar.default');
        $partsCatalogDefault = App\Ark\Runtime\Preferences\EstimateToolbarPreference::resolve(
            auth()->user(),
            App\Ark\Runtime\Preferences\EstimateToolbarPreference::KIND_PARTS,
            collect($partsCatalogs)
                ->filter(fn (array $catalog): bool => ($catalog['mode'] ?? 'catalog') === 'catalog' && $catalog['can_open'])
                ->pluck('key')
                ->all()
                ?: collect($partsCatalogs)->filter(fn (array $catalog): bool => $catalog['can_open'])->pluck('key')->all()
                ?: array_column($partsCatalogs, 'key'),
        );
        $laborGuideDefault = App\Ark\Runtime\Preferences\EstimateToolbarPreference::resolve(
            auth()->user(),
            App\Ark\Runtime\Preferences\EstimateToolbarPreference::KIND_LABOR,
            array_column($laborGuides, 'key'),
        );
        $estimatingTools = $isTerminal ? null : [
            'parts_catalogs' => $partsCatalogs,
            'parts_catalog_default' => $partsCatalogDefault,
            'labor_guides' => $laborGuides,
            'labor_guide_default' => $laborGuideDefault,
            'cart' => $canImportPartstechQuote
                && (auth()->user()?->can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) ?? false),
        ];
    @endphp
    <section
        data-worksheet-root
        @if (session('ark_line_id')) data-ark-line-id="{{ session('ark_line_id') }}" @endif
        @if (session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_SCOPE)) data-continuity-scope="{{ session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_SCOPE) }}" @endif
        @if (session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_CONCERN)) data-continuity-concern-id="{{ session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_CONCERN) }}" @endif
        x-data="Object.assign(arkWorksheetCollaboration({
            repairOrderId: @js($repairOrder->repair_order_id),
            estimateVersion: @js($estimateVersion),
            currentUserId: @js(auth()->id()),
            estimateVersionField: @js(App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD),
            surface: @js($worksheetSurface),
            conflictFragment: 'estimate-lines',
            heartbeatUrl: @js(route('operations.repair-orders.worksheet-sessions.heartbeat', $repairOrder)),
            releaseUrl: @js(route('operations.repair-orders.worksheet-sessions.release', $repairOrder)),
            broadcastEnabled: @js(App\Ark\Operations\RepairOrders\RepairOrderEstimateBroadcast::enabled()),
            broadcastChannel: @js(App\Ark\Operations\RepairOrders\RepairOrderEstimateBroadcast::channelName($repairOrder->repair_order_id)),
        }), arkWorksheetContinuity({
            worksheetScopeId: 'estimate-lines',
            continuityPanelIds: ['worksheet-status-flash', 'ro-identity-band', 'ro-inspection-tab-signal', 'visit-reason', 'estimate-builder-rail', 'estimate-total-panel', 'review-toolbar', 'workspace-modal-host', 'ro-workspace-overlays', 'ro-orientation-header', 'ark-page-context'],
            conflictFragment: 'estimate-lines',
            refreshScopeMap: {
                worksheet: 'estimate-lines',
                rail: 'estimate-builder-rail',
                toolbar: 'review-toolbar',
                financial: 'estimate-builder-rail',
            },
        }), {
            partsMatrices: @js($partsMatrices),
            defaultPartsMatrixKey: @js($defaultPartsMatrixKey),
            partstechCatalogUrl: @js($partstechCatalogUrl),
            partstechPrepareUrl: @js($partstechPrepareUrl),
            partstechPoNumber: @js($partstechPoNumber),
            partstechCatalogWarning: @js($partstechCatalogWarning),
            partstechNotice: '',
            partstechCartLocked: false,
            partstechBlockingReference: '',
            partstechCatalogOpening: false,
            partstechPullLoading: false,
            partstechPullStatus: '',
            partstechPreferredConcernId: '',
            partstechCatalogWindow: null,
            partstechPoWatchTimer: null,
            partstechLastStampedOrders: 0,
            partstechPoWatchUntil: 0,
            partstechOpenedCatalogUrl: '',
            partstechPoCopied: false,
            laborGuideNotice: '',
            partsCatalogMenu: false,
            partsCatalogDefaultKey: @js($partsCatalogDefault),
            partsCatalogSelectedKey: @js($partsCatalogDefault),
            partsCatalogItems: @js($partsCatalogs),
            partsCatalogActionLabel: '',
            laborGuideMenu: false,
            laborGuideDefaultKey: @js($laborGuideDefault),
            laborGuideItems: @js($laborGuides),
            estimateToolbarPersistUrl: @js($estimateToolbarPersistUrl),
            estimateContext: null,
            clearLaborGuideNotice() {
                this.laborGuideNotice = '';
            },
            partsCatalogSelected() {
                const catalogs = this.partsCatalogItems.filter((item) => item.mode === 'catalog');

                if (catalogs.length) {
                    return catalogs.find((item) => item.key === this.partsCatalogSelectedKey) || catalogs[0] || null;
                }

                return this.partsCatalogItems.find((item) => item.key === this.partsCatalogSelectedKey) || this.partsCatalogItems[0] || null;
            },
            partsCatalogByKey(key) {
                return this.partsCatalogItems.find((item) => item.key === key) || null;
            },
            activatePartsCatalogItem(item) {
                if (! item) {
                    return;
                }

                if (item.mode === 'link') {
                    this.openPartsCatalog(item.key);
                    this.partsCatalogMenu = false;

                    return;
                }

                this.selectPartsCatalog(item.key);
            },
            selectPartsCatalog(key) {
                if (! this.partsCatalogByKey(key)) {
                    return;
                }

                this.partsCatalogSelectedKey = key;
                this.partsCatalogMenu = false;
            },
            laborGuidePrimary() {
                return this.laborGuideItems.find((item) => item.key === this.laborGuideDefaultKey) || this.laborGuideItems[0] || null;
            },
            laborGuideSecondary() {
                const key = this.laborGuidePrimary()?.key;

                return this.laborGuideItems.filter((item) => item.key !== key);
            },
            focusLaborGuideConcern() {
                const sections = [...document.querySelectorAll('section[id^=concern-]')]
                    .filter((el) => /^concern-\d+$/.test(el.id));

                if (sections.length === 0 || ! this.rteLabor) {
                    return;
                }

                const nearest = sections
                    .map((el) => ({ el, top: el.getBoundingClientRect().top }))
                    .sort((a, b) => Math.abs(a.top - 140) - Math.abs(b.top - 140))[0];
                const id = Number(nearest.el.id.replace('concern-', ''));

                if (Number.isFinite(id)) {
                    this.rteLabor.concernId = id;
                }
            },
            runLaborGuideItem(item) {
                if (! item) {
                    return;
                }

                this.focusLaborGuideConcern();
                this.laborGuideMenu = false;

                if (item.kind === 'rte') {
                    this.openRteLaborGuide();

                    return;
                }

                if (item.labor_guide) {
                    this.openLaborGuide(
                        item.labor_guide.url,
                        item.labor_guide.vin,
                        item.labor_guide.notice,
                        item.labor_guide.windowName,
                    );
                }
            },
            setEstimateToolbarDefault(kind, key) {
                if (kind === 'parts_catalog') {
                    this.partsCatalogDefaultKey = key;
                    this.partsCatalogSelectedKey = key;
                    this.partsCatalogMenu = false;
                } else {
                    this.laborGuideDefaultKey = key;
                    this.laborGuideMenu = false;
                }

                const token = document.querySelector('meta[name=csrf-token]')?.content || '';

                fetch(this.estimateToolbarPersistUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ kind, key }),
                }).catch(() => {});
            },
            initEstimateContextFromHash() {
                const hash = (window.location.hash || '').replace(/^#/, '');

                if (hash === 'auth' || hash === 'authorization-rail') {
                    this.estimateContext = 'auth';
                } else if (hash === 'portal' || hash === 'portal-rail' || hash === 'customer-view') {
                    this.estimateContext = 'portal';
                } else if (hash === 'parts' || hash === 'parts-rail') {
                    this.estimateContext = 'parts';
                }
            },
            toggleEstimateContext(name) {
                this.estimateContext = this.estimateContext === name ? null : name;
            },
            openPartsCatalog(key, forceCartSwitch = false, concernId = null) {
                const catalog = this.partsCatalogByKey(key);
                this.partsCatalogActionLabel = catalog?.label || '';

                if (key === 'partstech') {
                    return this.openPartsTechCatalog(forceCartSwitch, concernId);
                }

                if (catalog?.launch) {
                    this.openLaborGuide(
                        catalog.launch.url,
                        catalog.launch.vin,
                        catalog.launch.notice,
                        catalog.launch.windowName || (catalog.mode === 'link' ? '_blank' : null),
                    );
                }
            },
            pullPartsCatalogQuote(key) {
                if (key !== 'partstech' || this.partsCatalogSelectedKey !== 'partstech') {
                    return;
                }

                const catalog = this.partsCatalogByKey(key);
                this.partsCatalogActionLabel = catalog?.cart_label || catalog?.label || '';

                this.$dispatch(
                    'ark:partstech-pull-quote',
                    this.partstechPreferredConcernId ? { concernId: this.partstechPreferredConcernId } : {},
                );
            },
            partsTechCatalogUrlWithConcern(catalogUrl, concernId) {
                if (! catalogUrl || ! concernId) {
                    return catalogUrl;
                }

                try {
                    const url = new URL(catalogUrl);

                    url.searchParams.set('concern_id', String(concernId));

                    return url.toString();
                } catch {
                    return catalogUrl;
                }
            },
            async openPartsTechCatalog(forceCartSwitch = false, concernId = null) {
                if (! this.partstechCatalogUrl || this.partstechCatalogOpening || this.partstechPullLoading) {
                    return;
                }

                this.partstechPreferredConcernId = concernId != null && concernId !== ''
                    ? String(concernId)
                    : '';

                this.partstechPoCopied = false;

                if (this.partstechPoNumber) {
                    try {
                        await navigator.clipboard.writeText(this.partstechPoNumber);
                        this.partstechPoCopied = true;
                    } catch {
                        this.partstechPoCopied = false;
                    }
                }

                let catalogUrl = this.partstechCatalogUrl;
                const preferredConcernId = this.partstechPreferredConcernId || null;

                let stampedOrderCount = 0;

                if (this.partstechPrepareUrl) {
                    this.partstechCatalogOpening = true;

                    try {
                        const response = await fetch(this.partstechPrepareUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                            },
                            body: JSON.stringify({
                                force_cart_switch: forceCartSwitch,
                                concern_id: preferredConcernId,
                            }),
                        });

                        const payload = await response.json().catch(() => ({}));

                        if (payload?.cart_locked) {
                            this.partstechCartLocked = true;
                            this.partstechBlockingReference = payload?.blocking_cart_reference || '';
                            this.partstechNotice = payload?.message || 'PartsTech is busy on another repair order.';

                            return;
                        }

                        if (! response.ok && ! payload?.catalog_url) {
                            this.partstechNotice = payload?.message || 'PartsTech Catalog is unavailable.';

                            return;
                        }

                        this.partstechCartLocked = false;
                        this.partstechBlockingReference = '';

                        if (payload?.catalog_url) {
                            catalogUrl = payload.catalog_url;
                        }

                        stampedOrderCount = Number(payload?.stamped_order_count || 0);

                        if (! response.ok || payload?.prepared === false) {
                            const loginHint = payload?.partstech_login
                                ? 'Sign into PartsTech in your browser as ' + payload.partstech_login + '. '
                                : 'Sign into PartsTech using the same login ARK uses for your profile (or shop default). ';

                            this.partstechNotice = payload?.message || (loginHint + 'Confirm PO shows ' + (this.partstechPoNumber || 'R{RO}') + ' after ARK prepares the cart.');
                        } else {
                            const notices = [];

                            if (payload?.partstech_login) {
                                const seat = payload?.partstech_login_source === 'user'
                                    ? 'Using your PartsTech account (' + payload.partstech_login + ')'
                                    : 'Using the shop PartsTech account (' + payload.partstech_login + ')';
                                notices.push(seat + ' · PO ' + (payload.cart_reference || this.partstechPoNumber || 'R{RO}'));
                            }

                            if (Array.isArray(payload?.warnings)) {
                                payload.warnings.forEach((warning) => {
                                    if (warning) {
                                        notices.push(warning);
                                    }
                                });
                            }

                            this.partstechNotice = notices.join(' ');
                        }
                    } catch {
                        this.partstechNotice = 'Could not reach ARK to prepare the PartsTech cart. Opening catalog anyway.';
                    } finally {
                        this.partstechCatalogOpening = false;
                    }
                }

                catalogUrl = this.partsTechCatalogUrlWithConcern(catalogUrl, preferredConcernId);

                if (this.partstechCatalogWarning && ! this.partstechCartLocked && ! this.partstechNotice) {
                    this.partstechNotice = this.partstechCatalogWarning;
                }

                if (! this.partstechCartLocked) {
                    this.partstechNotice = this.partsTechPastePoNotice(this.partstechNotice);
                }

                this.partstechOpenedCatalogUrl = catalogUrl;
                this.partstechLastStampedOrders = stampedOrderCount;
                this.partstechCatalogWindow = window.open(catalogUrl, 'ark-partstech-catalog');
                window.dispatchEvent(new CustomEvent('ark:partstech-launched', {
                    detail: { repairOrderId: @js($repairOrder->id), concernId: preferredConcernId, catalogWindow: this.partstechCatalogWindow },
                }));
                this.startPartsTechPoWatch();
            },
            partsTechPastePoNotice(existing) {
                const po = this.partstechPoNumber || 'R{RO}';
                const paste = this.partstechPoCopied
                    ? po + ' is copied. Paste it into PartsTech PO Number if the box is empty. After the first part, refresh PartsTech once if it still is.'
                    : 'Copy ' + po + ' and paste it into PartsTech PO Number. After the first part, refresh PartsTech once if the box is still empty.';

                return existing ? (existing + ' ' + paste) : paste;
            },
            startPartsTechPoWatch() {
                this.stopPartsTechPoWatch();

                if (! this.partstechPrepareUrl) {
                    return;
                }

                this.partstechPoWatchUntil = Date.now() + (4 * 60 * 1000);
                this.partstechPoWatchTimer = window.setInterval(() => {
                    this.syncPartsTechCheckoutPo();
                }, 1500);
            },
            stopPartsTechPoWatch() {
                if (this.partstechPoWatchTimer) {
                    window.clearInterval(this.partstechPoWatchTimer);
                    this.partstechPoWatchTimer = null;
                }
            },
            async syncPartsTechCheckoutPo() {
                if (Date.now() > this.partstechPoWatchUntil) {
                    this.stopPartsTechPoWatch();
                    return;
                }

                if (this.partstechCatalogWindow && this.partstechCatalogWindow.closed) {
                    this.stopPartsTechPoWatch();
                    return;
                }

                if (! this.partstechPrepareUrl || this.partstechCatalogOpening) {
                    return;
                }

                try {
                    const response = await fetch(this.partstechPrepareUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                        },
                        body: JSON.stringify({
                            stamp_only: true,
                            concern_id: this.partstechPreferredConcernId || null,
                        }),
                    });

                    const payload = await response.json().catch(() => ({}));

                    if (payload?.cart_locked) {
                        this.stopPartsTechPoWatch();
                        return;
                    }

                    const stamped = Number(payload?.stamped_order_count || 0);

                    if (stamped > this.partstechLastStampedOrders) {
                        this.partstechLastStampedOrders = stamped;
                        const po = this.partstechPoNumber || 'R{RO}';
                        this.partstechNotice = po + ' is on the PartsTech order. Refresh the PartsTech tab if PO Number is still empty.';
                    }
                } catch {
                    // Keep watching while the catalog tab is open.
                }
            },
            async switchPartsTechToThisRo() {
                await this.openPartsTechCatalog(true, this.partstechPreferredConcernId || null);
            },
            clearPartstechNotice() {
                this.partstechNotice = '';
                this.partstechCartLocked = false;
                this.partstechBlockingReference = '';
            },
            openLaborGuideFromTrigger(trigger) {
                if (! trigger?.dataset?.laborGuide) {
                    return;
                }

                let payload = {};

                try {
                    payload = JSON.parse(trigger.dataset.laborGuide);
                } catch {
                    return;
                }

                this.openLaborGuide(
                    payload.url || null,
                    payload.vin || null,
                    payload.notice || null,
                    payload.windowName || null,
                );
            },
            openLaborGuide(url, vin, notice, windowName) {
                if (! url) {
                    return;
                }

                const clipboardVin = typeof vin === 'string' ? vin.trim() : '';

                if (clipboardVin !== '') {
                    try {
                        navigator.clipboard.writeText(clipboardVin);
                    } catch {
                        // Clipboard is optional; launch still proceeds.
                    }
                }

                if (notice) {
                    window.dispatchEvent(new CustomEvent('ark:labor-guide-notice', {
                        detail: { message: notice },
                    }));
                }

                if (windowName === '_blank') {
                    const opened = window.open(url, '_blank');

                    if (opened) {
                        opened.opener = null;
                    }

                    return;
                }

                window.open(url, windowName || 'ark-labor-guide', 'noopener,noreferrer');
            },
            rteLabor: window.arkRteLaborGuide(@js([
                'available' => $rteLaborGuide['available'],
                'blockedReason' => $rteLaborGuide['blocked_reason'],
                'vehicleLabel' => $rteLaborGuide['vehicle_label'],
                'vehicleEngineLabel' => $rteLaborGuide['vehicle_engine_label'] ?? null,
                'modelYear' => $rteLaborGuide['model_year'],
                'defaultCarIdCode' => $rteLaborGuide['default_car_id_code'],
                'carCandidates' => $rteLaborGuide['car_candidates'],
                'defaultConcernId' => $laborGuideConcernId ?? ($rteLaborConcerns[0]['id'] ?? null),
                'concerns' => $rteLaborConcerns,
                'searchUrl' => route('operations.repair-orders.rte-labor.search', $repairOrder),
                'applyUrl' => route('operations.repair-orders.rte-labor.apply', $repairOrder),
                'estimateVersionField' => App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD,
                'estimateVersion' => $estimateVersion,
                'defaultHoursBasis' => App\Ark\Operations\LaborGuides\Rte\RteLaborHoursBasis::default()->value,
            ])),
            openRteLaborGuide() {
                this.rteLabor.openPanel();
            },
        })"
        x-init="initWorksheetCollaboration(); initEstimateContextFromHash()"
        @ark:partstech-warning.window="partstechNotice = $event.detail.message || ''; partstechCartLocked = Boolean($event.detail.cartLocked)"
        @ark:partstech-pull-quote-state.window="partstechPullLoading = Boolean($event.detail?.loading); partstechPullStatus = $event.detail?.status || ''"
        @ark:labor-guide-notice.window="laborGuideNotice = $event.detail.message || ''"
        @ark:partstech-open.window="openPartsCatalog('partstech', false, $event.detail?.concernId ?? null)"
        @keydown.escape.window="partsCatalogMenu = false; laborGuideMenu = false"
    >
        @php
            $visitCommands = [
                'repairOrder' => $repairOrder,
                'isTerminal' => $isTerminal,
                'lifecycleOptions' => $lifecycleOptions,
                'closeVariantOptions' => $closeVariantOptions,
                'technicians' => $technicians,
                'soloOwnerShop' => $soloOwnerShop,
                'estimateVersion' => $estimateVersion,
                'financial' => $financial,
                'balanceProjection' => $balanceProjection ?? null,
                'canAuthorRepairOrder' => $canAuthorRepairOrder ?? false,
            ];
            $statusSelectShown = ! $isTerminal
                && (bool) auth()->user()?->canAny([\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value, \App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersLifecycle->value]);
        @endphp
        {{-- The top bar carries the RO number and the Visit actions; the Customer, Vehicle and Visit panel begins the page. --}}
        <x-tabler.page
            layout="fluid"
            :title="'RO #'.$repairOrder->repair_order_id"
            :breadcrumbs="[['label' => 'Repair Orders', 'url' => auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersView->value) ? route('operations.repair-orders.index') : null]]"
            actions-label="Repair Order Commands"
        >
            @unless ($statusSelectShown)
                <x-slot:meta>
                    <span class="badge bg-secondary-lt" data-ro-status>{{ $repairOrder->statusDisplayLabel() }}</span>
                </x-slot:meta>
            @endunless
            <x-slot:actions>
                @if ($repairOrder->status->isIntake())
                    <x-tabler.page-action :href="route('operations.index')" icon="arrow-left" label="Shop Board" />
                @endif
                @include('operations.repair-orders.partials.repair-order-visit-actions', $visitCommands)
            </x-slot:actions>
            <div x-show="partstechCatalogOpening || partstechPullLoading" x-cloak role="status" aria-live="polite">
                <div class="alert alert-info d-flex align-items-center gap-2">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span x-text="partstechCatalogOpening
                        ? ('Preparing ' + (partsCatalogActionLabel || 'PartsTech') + ' cart…')
                        : (partstechPullStatus || ('Pulling ' + (partsCatalogActionLabel || 'PT Cart') + '…'))"></span>
                </div>
            </div>

        @include('operations.repair-orders.partials.worksheet-busy-overlay')

        {{-- ark-worksheet-continuity.js prepends its client notices here as Tabler alerts. --}}
        <div id="worksheet-status-flash">
            @if (session('error'))
                <div class="alert alert-danger" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('status'))
                @php
                    $worksheetStatus = (string) session('status');
                    $worksheetStatusSuccess = strcasecmp($worksheetStatus, 'Saved') === 0
                        || str_contains(strtolower($worksheetStatus), 'sent')
                        || str_contains(strtolower($worksheetStatus), 'emailed');
                @endphp
                <div
                    data-worksheet-server-status
                    role="status"
                    class="alert {{ $worksheetStatusSuccess ? 'alert-success' : 'alert-warning' }}"
                >
                    {{ $worksheetStatus }}
                </div>
            @endif

            @if (session(\App\Ark\Operations\EstimatePricing\SynchronizeRepairOrderBillingMinimums::SESSION_NOTICES))
                @foreach ((array) session(\App\Ark\Operations\EstimatePricing\SynchronizeRepairOrderBillingMinimums::SESSION_NOTICES) as $notice)
                    <div class="alert alert-info" role="status" data-billing-minimum-notice>
                        {{ $notice['label'] ?? 'Billing' }} minimum recalculated:
                        +{{ $notice['from_hours'] ?? '0.00' }} hr → +{{ $notice['to_hours'] ?? '0.00' }} hr
                    </div>
                @endforeach
            @endif

            @if (session('worksheet_focus_concern_id'))
                <span data-worksheet-focus-concern="{{ session('worksheet_focus_concern_id') }}" hidden></span>
            @endif

            @if ($errors->has('lifecycle'))
                <div class="alert alert-danger" role="alert">
                    {{ $errors->first('lifecycle') }}
                </div>
            @endif
        </div>

        <div x-show="partstechNotice" x-cloak role="status">
            <div class="alert alert-warning d-flex align-items-start gap-3">
                <div class="flex-fill min-w-0">
                    <p class="mb-0" x-text="partstechNotice"></p>
                    <p x-show="partstechCartLocked" x-cloak class="small mt-1 mb-0">
                        PartsTech is currently working with <span x-text="partstechBlockingReference || 'another RO'"></span>. Switch to this RO if you are done with that cart, or pull that quote first.
                    </p>
                    <button
                        x-show="partstechCartLocked"
                        x-cloak
                        type="button"
                        class="btn btn-warning btn-sm mt-2"
                        @click="switchPartsTechToThisRo()"
                    >Switch PartsTech to This RO</button>
                </div>
                <button type="button" class="btn btn-ghost-warning btn-sm" @click="clearPartstechNotice()">Dismiss</button>
            </div>
        </div>

        <div x-show="laborGuideNotice" x-cloak role="status">
            <div class="alert alert-info d-flex align-items-start gap-3">
                <p class="flex-fill mb-0" x-text="laborGuideNotice"></p>
                <button type="button" class="btn btn-ghost-info btn-sm" @click="clearLaborGuideNotice()">Dismiss</button>
            </div>
        </div>

        @include('operations.repair-orders.partials.repair-order-worksheet-collaboration-banners')


        @include('operations.repair-orders.partials.operational-identity-band', [
            'repairOrder' => $repairOrder,
            'identityVariant' => 'staff',
            'estimateVersion' => $estimateVersion,
            'totals' => $totals,
            'visitCommands' => $visitCommands,
        ])

        <div class="ops-estimate-layout gap-2 mt-2">
            <div class="ops-estimate-main min-w-0">
                <x-operations.repair-order-workspace-tabs
                    workspaceMode="review"
                    :repairOrder="$repairOrder"
                    :totals="$totals"
                    :estimateVersion="$estimateVersion"
                    :isTerminal="$isTerminal"
                    :partsBlockingCount="$partsBlockingCount"
                    :partsReadinessCounts="$partsReadinessCounts"
                    :approvedConcerns="$approvedConcerns"
                    :priorVehicleFutureWorkCount="$priorVehicleFutureWorkCount"
                    :recordedFindingCount="$recordedFindingCount ?? 0"
                    :recommendationOpenCount="$recommendationAwareness['open_count'] ?? 0"
                    :recommendationSafetyCount="$recommendationAwareness['safety_count'] ?? 0"
                >
                {{-- Import / Preview / Customer View relocated: Tools, portal panel, context strip. --}}
                @include('operations.repair-orders.partials.repair-order-estimate-toolbar-actions', [
                    'repairOrder' => $repairOrder,
                    'mode' => 'edit',
                    'isTerminal' => $isTerminal,
                ])

                @include('operations.repair-orders.partials.repair-order-visit-reason', [
                    'repairOrder' => $repairOrder,
                    'isTerminal' => $isTerminal,
                    'estimateVersion' => $estimateVersion,
                ])

                <div id="estimate-lines" class="scroll-mt-6" :class="worksheetBusyPending ? 'opacity-75 pe-none' : ''">
                    @include('operations.repair-orders.partials.repair-order-estimate-workspace-header', [
                        'repairOrder' => $repairOrder,
                        'totals' => $totals,
                        'partsBlockingCount' => $partsBlockingCount ?? 0,
                    ])

                    @include('operations.repair-orders.partials.repair-order-estimate-context-strip', [
                        'repairOrder' => $repairOrder,
                        'totals' => $totals,
                        'isTerminal' => $isTerminal,
                        'estimateVersion' => $estimateVersion,
                        'recommendationAwareness' => $recommendationAwareness ?? null,
                        'partsBlockingCount' => $partsBlockingCount ?? 0,
                        'partsReadinessCounts' => $partsReadinessCounts ?? [],
                    ])

                    @if (($engineOilServices ?? collect())->isNotEmpty())
                        @include('operations.repair-orders.partials.repair-order-engine-oil-panel', [
                            'repairOrder' => $repairOrder,
                            'engineOilServices' => $engineOilServices ?? collect(),
                            'estimateVersion' => $estimateVersion,
                            'presentationOnly' => true,
                        ])
                    @endif

                    @if (($testingAuthorizations ?? collect())->isNotEmpty())
                        @include('operations.repair-orders.partials.repair-order-testing-package-panel', [
                            'repairOrder' => $repairOrder,
                            'testingAuthorizations' => $testingAuthorizations ?? collect(),
                            'estimateVersion' => $estimateVersion,
                            'isTerminal' => $isTerminal,
                            'presentationOnly' => true,
                        ])
                    @endif

                    @php
                        $evidenceItemsCount = ($evidenceGallery['items'] ?? collect())->count();
                    @endphp
                    @if ($evidenceItemsCount > 0)
                        <div class="mb-3">
                            <button
                                type="button"
                                class="btn btn-sm"
                                data-workspace-modal-trigger="evidence"
                                @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'evidence', invokeEl: $event.currentTarget } }))"
                            >
                                Photos ({{ $evidenceItemsCount }})
                            </button>
                        </div>
                    @endif

                    @unless ($isTerminal)
                        {{-- Add Work lives on the contextual footer - one primary CTA per viewport. --}}
                    @endunless

                    @include('operations.repair-orders.partials.workspace-modal.host', [
                        'repairOrder' => $repairOrder,
                        'isTerminal' => $isTerminal,
                        'estimateVersion' => $estimateVersion,
                        'editingLineId' => $editingLineId,
                        'engineOilServices' => $engineOilServices ?? collect(),
                        'testingAuthorizations' => $testingAuthorizations ?? collect(),
                        'evidenceGallery' => $evidenceGallery ?? ['items' => collect(), 'concerns' => collect()],
                        'customerDocuments' => $customerDocuments ?? collect(),
                        'attachableDocuments' => $attachableDocuments ?? collect(),
                        'totals' => $totals,
                        'partsMatrices' => $partsMatrices,
                        'laborCategories' => $laborCategories,
                        'defaultLaborRate' => $defaultLaborRate,
                        'defaultNotesPrivate' => $defaultNotesPrivate,
                        'partstechShopSettings' => $partstechShopSettings,
                        'technicians' => $technicians ?? collect(),
                    ])

                    @include('operations.repair-orders.partials.repair-order-workspace-overlays', ['repairOrder' => $repairOrder])

                    <div data-worksheet-procurement>
                        @if (app(\App\Ark\Operations\Parts\LinkedPartsQuotes::class)->available())
                            @include('operations.repair-orders.partials.repair-order-linked-quote', [
                                'repairOrder' => $repairOrder,
                            ])
                        @endif
                        @unless ($canImportPartstechQuote || $isTerminal)
                            @if ($partsTechLauncher->usesPlatform())
                                <p class="small text-secondary mb-2" data-worksheet-procurement-hint>
                                    {{ $partsTechLauncher->blockedReason($repairOrder) }}
                                </p>
                            @elseif ($partsTechLauncher->configured())
                                <p class="small text-secondary mb-2" data-worksheet-procurement-hint>
                                    PartsTech pull quote requires a shop username and password in <a href="{{ route('operations.settings.shop.edit', ['section' => 'partstech']) }}">Settings → PartsTech</a>.
                                </p>
                            @endif
                        @endunless

                        @if (! $isTerminal)
                            @include('operations.repair-orders.partials.repair-order-dealer-quote-capture', [
                                'repairOrder' => $repairOrder,
                                'estimateVersion' => $estimateVersion,
                            ])
                        @endif
                    </div>

                        @php
                            // Priority order (Must Do → Should Do → Could Do → Information Only), then advisor position.
                            $worksheetConcerns = App\Ark\Operations\RepairOrders\RecommendationPresentation::sortedModels($repairOrder->concerns);
                        @endphp
                        {{-- Worksheet continuity places new concern sections by this parent's id, so they stay its direct children. --}}
                        <div id="worksheet-concerns" class="d-flex flex-column gap-3">
                        @forelse ($worksheetConcerns as $concern)
                            @php
                                $concernPartsMatrixKey = $concern->defaultPartsMatrix($partstechShopSettings, $repairOrder->customer)['key'];
                                $concernLaborDefaults = $partstechShopSettings->laborDefaultsForConcern(
                                    $concern->billing_posture,
                                    $repairOrder->customer,
                                );
                                $concernDefaultLaborRate = $concernLaborDefaults['rate'];
                                $concernDefaultLaborCategoryKey = $concernLaborDefaults['category_key'];
                            @endphp
                            <section
                                id="concern-{{ $concern->id }}"
                                class="card scroll-mt-24"
                                data-concern-priority="{{ $concern->presentation()->key() }}"
                                data-concern-disposition="{{ $concern->disposition->value }}"
                                data-concern-ordinal="{{ $loop->iteration }}"
                            >
                                <x-operations.scope-header
                                    ui="tabler"
                                    class="ops-concern-header-accent"
                                    :continuity-region="'concern-money-'.$concern->id"
                                    :title="$concern->summary"
                                    :total="$totals->format($totals->concernSubtotalCents($concern->id))"
                                    :eyebrow="'Concern '.$loop->iteration.(($isTerminal || ! $concern->shouldSurfaceRecommendationStatus()) ? ' · '.$concern->presentation()->staffLabel() : '')"
                                    eyebrow-class="text-secondary"
                                >
                                    <x-slot:subline>
                                        @include('operations.repair-orders.partials.repair-order-concern-meaning-subline', [
                                            'concern' => $concern,
                                        ])
                                    </x-slot:subline>
                                    <x-slot:status>
                                        @include('operations.repair-orders.partials.repair-order-concern-disposition-decision', [
                                            'concern' => $concern,
                                            'ui' => 'tabler',
                                            'showDecision' => $isTerminal,
                                        ])
                                    </x-slot:status>
                                    @unless ($isTerminal)
                                        <x-slot:toolbar>
                                            @include('operations.repair-orders.partials.repair-order-concern-scope-settings', [
                                                'repairOrder' => $repairOrder,
                                                'concern' => $concern,
                                                'isTerminal' => $isTerminal,
                                                'estimateVersion' => $estimateVersion,
                                                'concernDefaultLaborRate' => $concernDefaultLaborRate,
                                                'canMoveScopeToNewRo' => ! ($financial['hasIssuedInvoice'] ?? false),
                                                'partsCatalogs' => $partsCatalogs,
                                                'partsCatalogDefault' => $partsCatalogDefault,
                                            ])
                                        </x-slot:toolbar>
                                    @endunless
                                </x-operations.scope-header>

                                @include('operations.repair-orders.partials.repair-order-concern-narrative-card', [
                                    'repairOrder' => $repairOrder,
                                    'concern' => $concern,
                                    'isTerminal' => $isTerminal,
                                    'estimateVersion' => $estimateVersion,
                                ])

                                @include('operations.repair-orders.partials.repair-order-concern-work-section', [
                                    'repairOrder' => $repairOrder,
                                    'concern' => $concern,
                                    'isTerminal' => $isTerminal,
                                    'editingLineId' => $editingLineId,
                                    'totals' => $totals,
                                    'taxLabel' => $taxLabel,
                                    'estimateVersion' => $estimateVersion,
                                    'concernDefaultLaborRate' => $concernDefaultLaborRate,
                                    'concernDefaultLaborCategoryKey' => $concernDefaultLaborCategoryKey,
                                    'concernPartsMatrixKey' => $concernPartsMatrixKey,
                                    'partsMatrices' => $partsMatrices,
                                    'laborCategories' => $laborCategories,
                                    'defaultLaborRate' => $defaultLaborRate,
                                    'defaultNotesPrivate' => $defaultNotesPrivate,
                                    'technicians' => $technicians ?? collect(),
                                ])

                                @include('operations.repair-orders.partials.repair-order-concern-authorization-exception', [
                                    'repairOrder' => $repairOrder,
                                    'concern' => $concern,
                                    'isTerminal' => $isTerminal,
                                    'estimateVersion' => $estimateVersion,
                                    'totals' => $totals,
                                ])
                            </section>
                        @empty
                            @if ($isTerminal)
                                <div class="card card-body text-secondary">No scopes on this estimate.</div>
                            @endif
                        @endforelse
                        </div>
                </div>
                </x-operations.repair-order-workspace-tabs>
            </div>

            <aside id="estimate-builder-rail" class="ops-review-rail ops-review-rail--pinned gap-3">
                @php
                    $taxJurisdictionInteractive = App\Ark\Operations\Settings\ShopSettings::current()->tax_enabled
                        && collect(App\Ark\Operations\EstimatePricing\ShopTaxCatalog::profilesFromShopSettings(App\Ark\Operations\Settings\ShopSettings::current()))
                            ->contains(fn (array $profile): bool => (bool) ($profile['is_active'] ?? true))
                        && ! $isTerminal
                        && blank($repairOrder->closed_at)
                        && ($canAuthorRepairOrder ?? false);
                @endphp
                <x-operations.estimate-totals-panel
                    id="estimate-total-panel"
                    :totals="$totals"
                    :tax-label="$taxLabel"
                    :financial="$financial['showFinancialRail'] ? $financial : null"
                    :repair-order="$repairOrder"
                    :approval-forecast="$approvalForecast ?? null"
                    :lines-needing-authorization="$linesNeedingAuthorization ?? collect()"
                    :tax-jurisdiction-interactive="$taxJurisdictionInteractive"
                >
                    @if ($financial['showFinancialRail'])
                        @include('operations.repair-orders.partials.financial-payment-strip', [
                            'repairOrder' => $repairOrder,
                            'financial' => $financial,
                            'estimateVersion' => $estimateVersion,
                        ])
                    @else
                        <p class="small text-secondary mb-0">
                            {{ session('status') ? session('status').' Totals refreshed.' : ($repairOrder->lines->isNotEmpty() ? 'Review concerns and line totals before approval.' : 'Add at least one estimate line before approval review.') }}
                        </p>
                    @endif

                    @if ($financial['showFinancialRail'])
                        <x-slot:closeout>
                            @include('operations.repair-orders.partials.financial-rail')
                        </x-slot:closeout>
                    @endif
                </x-operations.estimate-totals-panel>

                @include('operations.repair-orders.partials.tax-jurisdiction-modal', [
                    'repairOrder' => $repairOrder,
                    'estimateVersion' => $estimateVersion,
                ])

                @if (($operationalJourney ?? null) !== null)
                    <div class="card mb-3">
                        <div class="card-body">
                            @include('operations.repair-orders.partials.operational-journey-card', [
                                'operationalJourney' => $operationalJourney,
                                'journeyComparison' => $journeyComparison ?? null,
                            ])
                        </div>
                    </div>
                @endif

                @if (($openFollowUps ?? []) !== [] || ($openTasks ?? []) !== [])
                    <div class="card">
                        @include('operations.work.partials.advisor-work-context-panel', [
                            'followUps' => $openFollowUps ?? [],
                            'tasks' => $openTasks ?? [],
                        ])
                    </div>
                @endif
            </aside>
        </div>

        @include('operations.repair-orders.partials.repair-order-partstech-cart-manager', [
            'repairOrder' => $repairOrder,
            'estimateVersion' => $estimateVersion,
            'canImportQuote' => (bool) ($estimatingTools['cart'] ?? false),
        ])

        @include('operations.repair-orders.partials.repair-order-rte-labor-panel', [
            'rteLaborGuide' => $rteLaborGuide,
            'rteLaborConcerns' => $rteLaborConcerns,
        ])

        @include('operations.documents.partials.inline-pdf-viewer')

        @include('operations.repair-orders.partials.repair-order-orientation-header', [
            'repairOrder' => $repairOrder,
            'currentSituation' => $currentSituation ?? null,
            'workspaceStrip' => $workspaceStrip,
            'repairOrderFooter' => $repairOrderFooter ?? null,
            'nextAction' => $nextAction ?? null,
            'approvalPosture' => $approvalPosture ?? null,
            'approvedConcerns' => $approvedConcerns ?? null,
            'deferredConcerns' => $deferredConcerns ?? null,
            'recommendedConcerns' => $recommendedConcerns ?? null,
            'lastApprovalEvent' => $lastApprovalEvent ?? null,
        ])

        <script>
            (() => {
                const rail = document.getElementById('estimate-builder-rail');
                if (!rail) {
                    return;
                }

                const gap = 16;
                let lastHeight = 0;
                let queued = false;

                // From lg the rail is sticky below the top bar and workspace strip. One taller than the space above the
                // action dock scrolls on its own (ops-review-rail--scrolls, tabler.css) with its tabs and summary pinned.
                const fit = () => {
                    queued = false;

                    if (window.innerWidth < 1024) {
                        rail.classList.remove('ops-review-rail--scrolls');
                        lastHeight = rail.scrollHeight;
                        return;
                    }

                    // Continuity can replace the dock and the totals card, so look them up on every fit.
                    const footer = document.querySelector('[data-ro-orientation-header]');
                    const header = rail.querySelector('#estimate-total-panel > .card-header');
                    const summary = rail.querySelector('[data-rail-summary]');
                    const top = parseFloat(getComputedStyle(rail).top) || 0;
                    if (footer) {
                        const dockReserve = Math.ceil(footer.offsetHeight) + 'px';
                        document.documentElement.style.setProperty('--ops-ro-dock-reserve', dockReserve);
                        document.body.style.setProperty('--ops-ro-dock-reserve', dockReserve);
                    }
                    // A sticky rail cannot outrun its column, so on a short page also leave the room the page has below it.
                    const container = rail.parentElement.getBoundingClientRect().bottom + window.scrollY;
                    const below = document.documentElement.scrollHeight - container;
                    const reserved = Math.max((footer ? footer.offsetHeight : 0) + gap, below);
                    const available = Math.floor(window.innerHeight - top - reserved);
                    const height = rail.scrollHeight;
                    const grew = lastHeight > 0 && height > lastHeight + 1;
                    const scrolls = height > available + 1;
                    const headerHeight = header ? header.offsetHeight : 0;

                    rail.style.setProperty('--ops-rail-max-height', available + 'px');
                    rail.style.setProperty('--ops-rail-header-height', headerHeight + 'px');
                    rail.style.setProperty('--ops-rail-pinned-height', (headerHeight + (summary ? summary.offsetHeight : 0)) + 'px');
                    rail.classList.toggle('ops-review-rail--scrolls', scrolls);
                    lastHeight = height;

                    if (scrolls || !grew || !footer) {
                        return;
                    }

                    // A rail that still fits but grew under the dock is brought into view, as before.
                    const hidden = rail.getBoundingClientRect().bottom - (footer.getBoundingClientRect().top - gap);
                    if (hidden > 1) {
                        document.scrollingElement.scrollTop += hidden;
                    }
                };

                const schedule = () => {
                    if (!queued) {
                        queued = true;
                        requestAnimationFrame(fit);
                    }
                };

                fit();
                // The sticky offset includes the workspace strip, whose height is set once the deferred scripts ran.
                document.addEventListener('DOMContentLoaded', schedule, { once: true });
                window.addEventListener('resize', schedule);
                // A tab opens at its own start.
                rail.addEventListener('click', (event) => {
                    if (event.target.closest('[data-totals-tab]')) {
                        rail.scrollTop = 0;
                    }
                });
                if (typeof ResizeObserver !== 'undefined') {
                    // While the rail scrolls its own box keeps one height, so watch its content too, and the workspace strip
                    // and action dock that bound the space it has (the strip's height lands after the deferred scripts run).
                    const sizes = new ResizeObserver(schedule);
                    const watch = () => {
                        sizes.disconnect();
                        sizes.observe(rail);
                        [...rail.children].forEach((child) => sizes.observe(child));
                        document.querySelectorAll('#ops-workspace-tabs, [data-ro-orientation-header]').forEach((bound) => sizes.observe(bound));
                    };
                    watch();
                    new MutationObserver(() => {
                        watch();
                        schedule();
                    }).observe(rail, { childList: true });
                }
            })();
        </script>
        </x-tabler.page>
    </section>
</x-operations.app>
