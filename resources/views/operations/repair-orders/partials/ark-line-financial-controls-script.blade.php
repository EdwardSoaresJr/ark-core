{{-- Shared Alpine factory for compact line/concern financial controls. --}}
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
    taxFilter: '',
    taxOpen: false,
    taxHighlight: 0,
    breakdownOpen: false,
    previewPending: false,
    previewReady: config.previewTaxCents != null,
    previewError: '',
    previewTimer: null,
    previewSequence: 0,
    boundForm: null,
    onQtyInput: null,
    onQtyChange: null,

    init() {
        // Closed state uses placeholder + wrapping hint for the full selected label.
        this.taxFilter = '';
        this.$watch('taxValue', () => this.schedulePreview());
        this.$watch('feeValue', () => this.schedulePreview());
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

        this.$el.addEventListener('alpine:destroy', () => this.teardown());
    },

    teardown() {
        clearTimeout(this.previewTimer);
        if (this.boundForm && this.onQtyInput) {
            this.boundForm.querySelectorAll('[name="quantity"], [name="unit_price"], [name="unit_price_override"]').forEach((el) => {
                el.removeEventListener('input', this.onQtyInput);
                el.removeEventListener('change', this.onQtyChange);
            });
        }
    },

    selectedTaxLabel() {
        const selected = this.taxOptions.find((o) => o.value === this.taxValue);
        return selected ? selected.label : 'Search tax treatments…';
    },

    filteredTaxOptions() {
        const q = this.taxFilter.trim().toLowerCase();
        if (! q) return this.taxOptions;
        const selectedLabel = (this.taxOptions.find((o) => o.value === this.taxValue)?.label || '').toLowerCase();
        if (q === selectedLabel) return this.taxOptions;
        return this.taxOptions.filter((o) => String(o.label || '').toLowerCase().includes(q));
    },

    onTaxFocus() {
        this.taxOpen = true;
        if (! this.taxFilter.trim()) {
            this.taxFilter = this.selectedTaxLabel();
        }
    },

    onTaxBlur() {
        // Keep the closed field readable: empty value shows the full selected label
        // via placeholder + wrapping hint instead of a clipped single-line value.
        window.setTimeout(() => {
            if (! this.taxOpen) {
                this.taxFilter = '';
            }
        }, 120);
    },

    selectTax(value) {
        this.taxValue = value;
        const selected = this.taxOptions.find((o) => o.value === value);
        this.taxFilter = '';
        this.taxOpen = false;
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

    moveTaxHighlight(delta) {
        const opts = this.filteredTaxOptions();
        if (! opts.length) return;
        this.taxHighlight = (this.taxHighlight + delta + opts.length) % opts.length;
    },

    selectHighlightedTax() {
        const opts = this.filteredTaxOptions();
        if (! opts.length) return;
        this.selectTax(opts[this.taxHighlight]?.value || opts[0].value);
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
