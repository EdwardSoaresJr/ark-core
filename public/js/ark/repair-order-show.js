/* Repair order worksheet behavior. Page data is window.ARK_REPAIR_ORDER_PAGE. */
(() => {
            const pageNode = document.getElementById('ark-repair-order-page');
            const page = pageNode ? JSON.parse(pageNode.textContent) : (window.ARK_REPAIR_ORDER_PAGE || {});
            const lineScrollKey = 'ark:repair-order:' + page.repairOrderId + ':line-scroll';
            const concernScrollKey = 'ark:repair-order:' + page.repairOrderId + ':concern-scroll';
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
            // Edit forms: keep server sell until cost/matrix change. Init preview must not dirty Cancel.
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
                            'X-CSRF-TOKEN': page.csrfToken,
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

window.arkLineFinancialControls = (config) => ({
    taxValue: config.taxValue || 'inherit',
    feeValue: config.feeValue || 'inherit',
    taxOptions: config.taxOptions || [],
    feeOptions: config.feeOptions || [],
    previewTaxCents: config.previewTaxCents ?? null,
    breakdown: config.breakdown || [],
    jurisdictions: config.jurisdictions || [],
    customComponents: config.customComponents || [],
    mayCustomize: !!config.mayCustomize,
    previewUrl: config.previewUrl || null,
    concernId: config.concernId || null,
    lineId: config.lineId || null,
    lineType: config.lineType || 'part',
    fieldPrefix: config.fieldPrefix || 'financial',
    csrf: config.csrf || '',
    /** @type {null | 'tax' | 'fee'} */
    openMenu: null,
    taxFilter: '',
    taxHighlight: 0,
    feeHighlight: 0,
    breakdownOpen: false,
    previewPending: false,
    previewReady: config.previewTaxCents != null,
    previewError: '',
    previewTimer: null,
    previewSequence: 0,
    boundForm: null,
    onQtyInput: null,
    onQtyChange: null,
    onDocPointerDown: null,
    onEscapeCapture: null,

    init() {
        this.taxFilter = '';
        this.syncMenuAttr();
        this.$watch('taxValue', () => this.schedulePreview());
        this.$watch('feeValue', () => this.schedulePreview());
        this.$watch('openMenu', () => this.syncMenuAttr());
        this.$nextTick(() => this.schedulePreview());

        this.boundForm = this.$root?.closest?.('form') || this.$el?.closest?.('form');
        if (this.boundForm && this.lineId) {
            this.onQtyInput = () => this.schedulePreview();
            this.onQtyChange = () => this.schedulePreview();
            this.boundForm.querySelectorAll('[name="quantity"], [name="unit_price"], [name="unit_price_override"]').forEach((el) => {
                el.addEventListener('input', this.onQtyInput);
                el.addEventListener('change', this.onQtyChange);
            });
        }

        // Capture-phase Escape so the innermost financial menu closes before
        // Bootstrap concern popovers or the workspace modal dismiss.
        this.onEscapeCapture = (event) => {
            if (event.key !== 'Escape' || ! this.openMenu) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            this.closeMenus();
        };
        window.addEventListener('keydown', this.onEscapeCapture, true);

        // Outside pointer closes the open menu without changing values.
        // Clicks on the other financial trigger (or elsewhere in the controls
        // outside the open panel) also dismiss without selecting an option.
        this.onDocPointerDown = (event) => {
            if (! this.openMenu) {
                return;
            }
            const root = this.$el;
            if (! (root instanceof HTMLElement)) {
                return;
            }
            const target = event.target;
            const taxTrigger = this.$refs?.taxTrigger;
            const feeTrigger = this.$refs?.feeTrigger;
            if (this.openMenu === 'tax' && feeTrigger?.contains?.(target)) {
                this.closeMenus();
                return;
            }
            if (this.openMenu === 'fee' && taxTrigger?.contains?.(target)) {
                this.closeMenus();
                return;
            }
            const openPanel = this.openMenu === 'tax'
                ? root.querySelector('[id$="-tax-list"]')
                : root.querySelector('[id$="-fee-list"]');
            const openWrap = openPanel?.closest?.('.ark-fin-dropdown');
            if (openWrap instanceof HTMLElement && openWrap.contains(target)) {
                return;
            }
            this.closeMenus();
        };
        document.addEventListener('pointerdown', this.onDocPointerDown, true);

        this.$el.addEventListener('alpine:destroy', () => this.teardown());
    },

    teardown() {
        clearTimeout(this.previewTimer);
        if (this.onEscapeCapture) {
            window.removeEventListener('keydown', this.onEscapeCapture, true);
        }
        if (this.onDocPointerDown) {
            document.removeEventListener('pointerdown', this.onDocPointerDown, true);
        }
        if (this.boundForm && this.onQtyInput) {
            this.boundForm.querySelectorAll('[name="quantity"], [name="unit_price"], [name="unit_price_override"]').forEach((el) => {
                el.removeEventListener('input', this.onQtyInput);
                el.removeEventListener('change', this.onQtyChange);
            });
        }
    },

    syncMenuAttr() {
        if (! (this.$el instanceof HTMLElement)) {
            return;
        }
        if (this.openMenu) {
            this.$el.setAttribute('data-fin-menu-open', this.openMenu);
        } else {
            this.$el.removeAttribute('data-fin-menu-open');
        }
    },

    closeMenus() {
        this.openMenu = null;
        this.taxFilter = '';
        this.taxHighlight = 0;
        this.feeHighlight = 0;
    },

    toggleMenu(which) {
        if (this.openMenu === which) {
            this.closeMenus();
            return;
        }
        this.openMenu = which;
        this.taxFilter = '';
        this.taxHighlight = 0;
        this.feeHighlight = 0;
        if (which === 'tax') {
            this.$nextTick(() => {
                const search = this.$refs?.taxSearch;
                if (search instanceof HTMLElement && this.taxSearchEnabled()) {
                    search.focus();
                } else {
                    this.$refs?.taxTrigger?.focus?.();
                }
            });
        } else {
            this.$nextTick(() => this.$refs?.feeTrigger?.focus?.());
        }
    },

    taxSearchEnabled() {
        return (this.taxOptions || []).length > 8;
    },

    selectedTaxLabel() {
        const selected = this.taxOptions.find((o) => o.value === this.taxValue);
        return selected ? selected.label : 'Select Tax Treatment';
    },

    selectedFeeLabel() {
        const selected = this.feeOptions.find((o) => o.value === this.feeValue);
        return selected ? selected.label : 'Select Shop Fee';
    },

    filteredTaxOptions() {
        if (! this.taxSearchEnabled()) {
            return this.taxOptions;
        }
        const q = this.taxFilter.trim().toLowerCase();
        if (! q) {
            return this.taxOptions;
        }
        return this.taxOptions.filter((o) => String(o.label || '').toLowerCase().includes(q));
    },

    selectTax(value) {
        this.taxValue = value;
        this.taxFilter = '';
        this.closeMenus();
        if (value === 'custom' && this.customComponents.length === 0) {
            this.customComponents = (this.jurisdictions || [])
                .filter((j) => j.is_active !== false)
                .map((j) => ({
                    id: String(j.id || ''),
                    name: String(j.name || ''),
                    rate: String(j.rate || '0'),
                    jurisdiction_type: String(j.jurisdiction_type || 'other'),
                    reporting_code: j.reporting_code || null,
                    included: true,
                }));
        }
        this.schedulePreview();
    },

    selectFee(value) {
        this.feeValue = value;
        this.closeMenus();
        this.schedulePreview();
    },

    moveHighlight(which, delta) {
        const opts = which === 'tax' ? this.filteredTaxOptions() : this.feeOptions;
        if (! opts.length) {
            return;
        }
        if (which === 'tax') {
            this.taxHighlight = (this.taxHighlight + delta + opts.length) % opts.length;
        } else {
            this.feeHighlight = (this.feeHighlight + delta + opts.length) % opts.length;
        }
    },

    selectHighlighted(which) {
        if (which === 'tax') {
            const opts = this.filteredTaxOptions();
            if (! opts.length) {
                return;
            }
            this.selectTax(opts[this.taxHighlight]?.value || opts[0].value);
            return;
        }
        const opts = this.feeOptions;
        if (! opts.length) {
            return;
        }
        this.selectFee(opts[this.feeHighlight]?.value || opts[0].value);
    },

    taxModeValue() {
        if (this.taxValue === 'non_taxable') return 'non_taxable';
        if (this.taxValue === 'custom') return 'custom';
        if (String(this.taxValue).startsWith('group:')) return 'group';
        return 'inherit';
    },

    taxGroupKey() {
        return String(this.taxValue).startsWith('group:') ? String(this.taxValue).slice(6) : '';
    },

    onCustomChange() {
        this.schedulePreview();
    },

    formatMoney(cents) {
        if (cents == null || Number.isNaN(Number(cents))) {
            return '—';
        }
        const n = Number(cents) / 100;
        return '$' + n.toFixed(2);
    },

    previewDisplay() {
        if (! this.previewReady && this.previewPending) {
            return 'Calculating…';
        }
        if (! this.previewReady && this.previewError) {
            return 'Unavailable';
        }
        return this.formatMoney(this.previewTaxCents ?? 0);
    },

    schedulePreview() {
        if (! this.previewUrl || ! this.concernId) return;
        clearTimeout(this.previewTimer);
        this.previewTimer = setTimeout(() => this.fetchPreview(), 220);
    },

    async fetchPreview() {
        const requestId = ++this.previewSequence;
        this.previewPending = true;
        this.previewError = '';
        try {
            const form = this.boundForm || this.$root?.closest?.('form') || this.$el?.closest?.('form');
            const body = new FormData();
            body.append('_token', this.csrf);
            body.append('repair_order_concern_id', String(this.concernId));
            body.append(this.fieldPrefix + '_tax_selection', this.taxValue);
            body.append(this.fieldPrefix + '_tax_mode', this.taxModeValue());
            body.append(this.fieldPrefix + '_tax_group_key', this.taxGroupKey());
            body.append(this.fieldPrefix + '_shop_fee_mode', this.feeValue);
            if (this.taxValue === 'custom') {
                body.append(this.fieldPrefix + '_custom_components', JSON.stringify(this.customComponents));
            }

            if (this.lineId) {
                body.append('preview_scope', 'line');
                body.append('repair_order_line_id', String(this.lineId));
                body.append('type', this.lineType);
                const qty = form?.querySelector('[name="quantity"]')?.value ?? '1';
                const unit = form?.querySelector('[name="unit_price"]')?.value
                    ?? form?.querySelector('[name="unit_price_override"]')?.value
                    ?? '';
                body.append('quantity', qty);
                if (unit !== '') body.append('unit_price', unit);
            } else {
                body.append('preview_scope', 'concern');
            }

            const res = await fetch(this.previewUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (requestId !== this.previewSequence) {
                return;
            }
            if (! res.ok) {
                const first = data?.errors ? Object.values(data.errors).flat()[0] : null;
                this.previewError = first || data?.message || 'Preview unavailable';
                return;
            }
            this.previewTaxCents = data.tax_cents ?? 0;
            this.breakdown = data.breakdown || [];
            this.previewReady = true;
        } catch (e) {
            if (requestId === this.previewSequence) {
                this.previewError = 'Preview unavailable';
            }
        } finally {
            if (requestId === this.previewSequence) {
                this.previewPending = false;
            }
        }
    },
});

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
