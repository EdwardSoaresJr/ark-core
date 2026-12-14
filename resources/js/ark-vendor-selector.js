/**
 * Searchable vendor listbox for part/sublet line editors.
 * Mirrors ops-fin-dropdown dismissal / keyboard behavior without marking dirty until selection changes.
 */
export function arkVendorSelector(config) {
    return {
        open: false,
        query: '',
        vendors: [],
        loading: false,
        activeIndex: -1,
        selectedId: config.selectedId,
        selectedName: config.selectedName || '',
        creating: false,
        createName: '',
        createError: '',
        createBusy: false,
        searchUrl: config.searchUrl,
        createUrl: config.createUrl,
        csrf: config.csrf,
        debounceTimer: null,

        init() {
            this.load('');
        },

        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => this.$refs.search?.focus());
            }
        },

        close() {
            this.open = false;
            this.creating = false;
            this.createError = '';
        },

        onEscape(event) {
            if (!this.open) return;
            event.stopPropagation();
            this.close();
        },

        onQuery() {
            clearTimeout(this.debounceTimer);
            this.debounceTimer = setTimeout(() => this.load(this.query), 150);
        },

        async load(q) {
            this.loading = true;
            try {
                const url = new URL(this.searchUrl, window.location.origin);
                url.searchParams.set('q', q || '');
                if (this.selectedId) url.searchParams.set('include_id', String(this.selectedId));
                const res = await fetch(url.toString(), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.vendors = Array.isArray(data.vendors) ? data.vendors : [];
                this.activeIndex = this.vendors.length ? 0 : -1;
            } catch (e) {
                this.vendors = [];
            } finally {
                this.loading = false;
            }
        },

        move(delta) {
            const max = this.vendors.length - 1;
            let next = this.activeIndex + delta;
            if (next < -1) next = max;
            if (next > max) next = -1;
            this.activeIndex = next;
        },

        chooseActive() {
            if (this.activeIndex === -1) {
                this.clearSelection();
                return;
            }
            const vendor = this.vendors[this.activeIndex];
            if (vendor) this.select(vendor);
        },

        select(vendor) {
            this.selectedId = vendor.id;
            this.selectedName = vendor.name;
            this.close();
            this.$el.dispatchEvent(new Event('input', { bubbles: true }));
            this.$el.dispatchEvent(new Event('change', { bubbles: true }));
        },

        clearSelection() {
            this.selectedId = null;
            this.selectedName = '';
            this.close();
            this.$el.dispatchEvent(new Event('input', { bubbles: true }));
            this.$el.dispatchEvent(new Event('change', { bubbles: true }));
        },

        startInlineCreate() {
            this.creating = true;
            this.createError = '';
            this.createName = this.query.trim();
            this.$nextTick(() => this.$refs.createInput?.focus());
        },

        cancelInlineCreate() {
            this.creating = false;
            this.createError = '';
        },

        async submitInlineCreate() {
            const name = (this.createName || '').trim();
            if (!name) {
                this.createError = 'Vendor name is required.';
                return;
            }
            this.createBusy = true;
            this.createError = '';
            try {
                const res = await fetch(this.createUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ name }),
                });
                const data = await res.json();
                if (!res.ok) {
                    this.createError = data?.errors?.name?.[0] || data?.message || 'Could not create vendor.';
                    if (Array.isArray(data?.matches) && data.matches[0]) {
                        this.select(data.matches[0]);
                        this.createError = '';
                    }
                    return;
                }
                this.vendors = [data, ...this.vendors.filter((v) => v.id !== data.id)];
                this.select(data);
                this.creating = false;
            } catch (e) {
                this.createError = 'Could not create vendor.';
            } finally {
                this.createBusy = false;
            }
        },
    };
}

if (typeof window !== 'undefined') {
    window.arkVendorSelector = arkVendorSelector;
}
