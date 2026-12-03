/**
 * Repair Order workspace: directory picker, contact/participant modals, and the service-history overlay.
 *
 * Nothing here navigates away from the repair order. Modal state lives in an Alpine store so the worksheet
 * continuity refresh (which replaces the identity band and the overlays panel after a save) never closes or
 * loses it. Saves go through the worksheet form submit so the page stays in place and refreshes in place.
 */

import { formSubmitUrl } from './ark-form-submit-url';

function csrfToken(root = document) {
    return root.querySelector('input[name="_token"]')?.value
        ?? document.querySelector('meta[name="csrf-token"]')?.content
        ?? '';
}

export function registerRoOverlayStore(Alpine) {
    Alpine.store('roOverlay', {
        active: null,
        detail: {},

        open(name, detail = {}) {
            this.detail = detail;
            this.active = name;
            document.body.classList.add('modal-open');
        },

        close() {
            this.active = null;
            this.detail = {};
            document.body.classList.remove('modal-open');
        },

        is(name) {
            return this.active === name;
        },
    });

    window.addEventListener('ark-ro-overlay', (event) => {
        const { name, ...detail } = event.detail ?? {};

        if (name) {
            Alpine.store('roOverlay').open(name, detail);
        }
    });
}

/**
 * Warranty modal: one cohesive form for company, claim, and adjuster with dirty close protection.
 */
export function arkRoWarrantyModal(config = {}) {
    return {
        savedOrg: config.savedOrg ?? null,
        savedClaim: config.savedClaim ?? '',
        savedAdjusterId: config.savedAdjusterId ?? null,
        canManage: !! config.canManage,
        org: config.savedOrg ? { ...config.savedOrg } : null,
        claim: config.savedClaim ?? '',
        adjusterId: config.savedAdjusterId ?? null,
        changingCompany: false,

        get submitAction() {
            if (! this.org) {
                return 'assign';
            }

            if (this.savedOrg && Number(this.savedOrg.id) === Number(this.org.id)) {
                return 'update';
            }

            return 'assign';
        },

        get dirty() {
            const orgId = this.org?.id ?? null;
            const savedOrgId = this.savedOrg?.id ?? null;
            const claim = (this.claim ?? '').trim();
            const savedClaim = (this.savedClaim ?? '').trim();
            const adjusterId = this.adjusterId ? Number(this.adjusterId) : null;
            const savedAdjusterId = this.savedAdjusterId ? Number(this.savedAdjusterId) : null;

            return Number(orgId || 0) !== Number(savedOrgId || 0)
                || claim !== savedClaim
                || adjusterId !== savedAdjusterId
                || this.changingCompany;
        },

        get canSave() {
            return this.canManage && !! this.org && ! this.changingCompany;
        },

        onDirectoryPicked(detail = {}) {
            if (detail.field === 'picker_organization_id') {
                if (detail.record) {
                    this.org = {
                        id: detail.record.id,
                        name: detail.record.name,
                        phone: detail.record.phone ?? '',
                        email: detail.record.email ?? '',
                    };
                    this.changingCompany = false;
                    this.adjusterId = null;
                    this.$nextTick(() => this.syncAdjusterPicker({ clear: true }));
                } else {
                    this.org = null;
                    this.adjusterId = null;
                    this.$nextTick(() => this.syncAdjusterPicker({ clear: true }));
                }

                return;
            }

            if (detail.field === 'adjuster_person_id') {
                this.adjusterId = detail.record?.id ?? null;
            }
        },

        syncAdjusterPicker({ clear = false } = {}) {
            const el = this.$el.querySelector('[data-directory-picker="person"]');

            if (! el || ! window.Alpine) {
                return;
            }

            const data = window.Alpine.$data(el);

            if (! data) {
                return;
            }

            data.setOrganizationId(this.org?.id ?? null);

            if (clear && typeof data.clear === 'function') {
                data.clear({ silent: true });
            }
        },

        startChangeCompany() {
            this.changingCompany = true;
            this.$nextTick(() => {
                const el = this.$el.querySelector('[data-directory-picker="organization"]');
                const data = el && window.Alpine ? window.Alpine.$data(el) : null;

                if (data) {
                    data.clear({ silent: true });
                    data.openMenu();
                }
            });
        },

        requestClose() {
            if (this.dirty && ! window.confirm('Discard unsaved warranty changes?')) {
                return;
            }

            window.Alpine?.store('roOverlay')?.close();
        },

        save() {
            if (! this.canSave) {
                return;
            }

            const form = this.$el.querySelector('[data-ro-warranty-form]');

            if (! form) {
                return;
            }

            if (typeof window.arkWorksheetFormSubmit === 'function') {
                window.arkWorksheetFormSubmit(form);
            } else {
                form.requestSubmit();
            }
        },
    };
}

/**
 * Lazy-load the Manage contacts modal body so RO show does not query assignments/overrides until opened.
 * Re-inits Alpine inside the fragment (directory pickers) via Alpine.initTree after insert.
 */
export function arkRoContactsModal(config = {}) {
    return {
        url: config.url ?? '',
        status: 'idle',
        error: '',
        loadedFor: null,

        init() {
            this.$watch('$store.roOverlay.active', (active) => {
                if (active === 'contacts') {
                    this.ensureLoaded();
                }
            });

            if (this.$store.roOverlay.active === 'contacts') {
                this.ensureLoaded();
            }
        },

        async ensureLoaded() {
            const token = `${this.url}|${this.$store.roOverlay.active}`;

            if (this.loadedFor === token && this.status === 'ready') {
                return;
            }

            this.status = 'loading';
            this.error = '';

            try {
                const response = await fetch(this.url, {
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'text/html',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (! response.ok) {
                    throw new Error('Could not load contacts.');
                }

                const html = await response.text();
                const body = this.$refs.contactsBody;

                if (body) {
                    body.innerHTML = html;
                    window.Alpine?.initTree?.(body);
                }

                this.loadedFor = token;
                this.status = 'ready';
            } catch (error) {
                this.status = 'error';
                this.error = error instanceof Error ? error.message : 'Could not load contacts.';
            }
        },
    };
}

/** Submit a modal form through the worksheet (in-place refresh); optionally close the modal when it saved. */
export async function arkRoOverlaySubmit(event, { close = false } = {}) {
    const form = event?.target?.closest?.('form') ?? event?.currentTarget ?? null;

    if (! (form instanceof HTMLFormElement)) {
        return false;
    }

    const saved = await window.arkWorksheetFormSubmit(form);

    if (saved !== false && close) {
        window.Alpine?.store('roOverlay')?.close();
    }

    return saved;
}

/**
 * Browsable searchable directory combobox with inline create.
 * Empty / whitespace search browses the directory. Writes the chosen id into a hidden input named by `field`.
 */
export function arkRoDirectoryPicker(config = {}) {
    const pageSize = Number(config.limit ?? 25);

    return {
        type: config.type ?? 'person',
        kind: config.kind ?? '',
        searchUrl: config.searchUrl,
        createUrl: config.createUrl,
        organizationId: config.organizationId ?? null,
        csrf: config.csrf ?? '',
        field: config.field ?? 'person_id',
        allowCreate: config.allowCreate !== false,
        createLabel: config.createLabel ?? null,
        selected: config.selected ?? null,
        q: '',
        results: [],
        open: false,
        loading: false,
        creating: false,
        saving: false,
        error: '',
        hasMore: false,
        nextOffset: 0,
        highlight: -1,
        matches: [],
        createName: '',
        extra: { phone: '', email: '' },
        timer: null,
        requestId: 0,
        placement: 'below',
        menuStyle: {},
        _menuHome: null,
        _onReposition: null,

        get entityLabel() {
            if (this.createLabel) {
                return this.createLabel;
            }

            if (this.type === 'organization') {
                return this.kind === 'warranty' ? 'company' : 'organization';
            }

            return 'contact';
        },

        get newActionLabel() {
            return this.type === 'organization' ? '+ New company' : '+ New contact';
        },

        init() {
            this._onReposition = () => {
                if (this.open) {
                    this.positionMenu();
                }
            };

            window.addEventListener('resize', this._onReposition);
            document.addEventListener('scroll', this._onReposition, true);

            this.$watch('organizationId', () => {
                this.results = [];
                this.nextOffset = 0;
                this.hasMore = false;

                if (this.open) {
                    this.search({ immediate: true });
                }
            });

            this.$watch('open', (open) => {
                if (open) {
                    this.$nextTick(() => this.positionMenu());
                } else {
                    this.releaseMenu();
                }
            });

            this.$watch('results', () => {
                if (this.open) {
                    this.$nextTick(() => this.positionMenu());
                }
            });
        },

        destroy() {
            window.removeEventListener('resize', this._onReposition);
            document.removeEventListener('scroll', this._onReposition, true);
            this.releaseMenu();
        },

        setOrganizationId(id) {
            const next = id || null;

            if (Number(this.organizationId || 0) === Number(next || 0)) {
                return;
            }

            this.organizationId = next;
        },

        /**
         * Float the menu to document.body with fixed coordinates so modal-body overflow cannot clip it.
         * Flip above the field when there is not enough room below.
         */
        positionMenu() {
            const anchor = this.$refs.anchor;
            const menu = this.$refs.menu;

            if (! anchor || ! menu) {
                return;
            }

            if (menu.parentElement !== document.body) {
                this._menuHome = menu.parentElement;
                document.body.appendChild(menu);
            }

            const rect = anchor.getBoundingClientRect();
            const gap = 4;
            const spaceBelow = window.innerHeight - rect.bottom - gap;
            const spaceAbove = rect.top - gap;
            const ideal = 256;
            const placeAbove = spaceBelow < 160 && spaceAbove > spaceBelow;
            const available = Math.max(placeAbove ? spaceAbove : spaceBelow, 120);
            const maxHeight = Math.min(ideal, available);

            this.placement = placeAbove ? 'above' : 'below';
            this.menuStyle = {
                position: 'fixed',
                left: `${Math.round(rect.left)}px`,
                width: `${Math.round(rect.width)}px`,
                maxHeight: `${Math.round(maxHeight)}px`,
                zIndex: '2000',
                overflowY: 'auto',
                ...(placeAbove
                    ? { top: 'auto', bottom: `${Math.round(window.innerHeight - rect.top + gap)}px` }
                    : { top: `${Math.round(rect.bottom + gap)}px`, bottom: 'auto' }),
            };
        },

        releaseMenu() {
            const menu = this.$refs.menu;

            if (menu && this._menuHome && menu.parentElement === document.body) {
                this._menuHome.appendChild(menu);
            }

            this.menuStyle = {};
        },

        closeMenu() {
            this.open = false;
            this.releaseMenu();
        },

        onOutside(event) {
            const menu = this.$refs.menu;

            if (menu && menu.contains(event.target)) {
                return;
            }

            this.closeMenu();
        },

        openMenu() {
            this.open = true;
            this.error = '';
            this.search({ immediate: true });
            this.$nextTick(() => this.positionMenu());
        },

        onFocus() {
            this.openMenu();
        },

        onInput() {
            this.open = true;
            this.highlight = -1;
            this.search();
            this.$nextTick(() => this.positionMenu());
        },

        search({ immediate = false, append = false } = {}) {
            clearTimeout(this.timer);

            const run = async () => {
                const term = (this.q ?? '').trim();
                const requestId = ++this.requestId;
                const offset = append ? this.nextOffset : 0;

                this.loading = true;
                this.error = '';

                if (! append) {
                    this.hasMore = false;
                    this.nextOffset = 0;
                }

                try {
                    const params = new URLSearchParams({
                        q: term,
                        type: this.type,
                        limit: String(pageSize),
                        offset: String(offset),
                    });

                    if (this.kind) {
                        params.set('kind', this.kind);
                    }

                    if (this.organizationId) {
                        params.set('organization_id', String(this.organizationId));
                    }

                    const response = await fetch(`${this.searchUrl}?${params}`, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });

                    if (! response.ok) {
                        throw new Error('search failed');
                    }

                    const json = await response.json();

                    if (requestId !== this.requestId) {
                        return;
                    }

                    const rows = json.results ?? [];
                    this.results = append ? [...this.results, ...rows] : rows;
                    this.hasMore = !! json.has_more;
                    this.nextOffset = Number(json.next_offset ?? (offset + rows.length));
                    this.highlight = this.results.length > 0 ? 0 : -1;
                } catch (error) {
                    if (requestId !== this.requestId) {
                        return;
                    }

                    this.error = 'Search failed. Try again.';
                    if (! append) {
                        this.results = [];
                    }
                } finally {
                    if (requestId === this.requestId) {
                        this.loading = false;

                        if (this.open) {
                            this.$nextTick(() => this.positionMenu());
                        }
                    }
                }
            };

            if (immediate) {
                run();
            } else {
                this.timer = setTimeout(run, 180);
            }
        },

        loadMore() {
            if (this.loading || ! this.hasMore) {
                return;
            }

            this.search({ immediate: true, append: true });
        },

        onKeydown(event) {
            if (event.key === 'Escape') {
                if (this.creating) {
                    this.cancelCreate();
                    event.preventDefault();

                    return;
                }

                if (this.open) {
                    this.closeMenu();
                    event.preventDefault();
                }

                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.open = true;

                if (this.results.length === 0 && ! this.loading) {
                    this.search({ immediate: true });
                }

                this.highlight = Math.min(this.results.length - 1, this.highlight + 1);
                this.$nextTick(() => this.positionMenu());

                return;
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.highlight = Math.max(0, this.highlight - 1);

                return;
            }

            if (event.key === 'Enter') {
                event.preventDefault();

                if (this.open && this.highlight >= 0 && this.results[this.highlight]) {
                    this.pick(this.results[this.highlight]);
                } else if (this.allowCreate && (this.q ?? '').trim() !== '') {
                    this.startCreate();
                }
            }
        },

        pick(row) {
            this.selected = {
                id: row.id,
                name: row.name,
                subtitle: row.subtitle ?? '',
                phone: Array.isArray(row.phones) ? (row.phones[0] ?? '') : (row.phone ?? ''),
                email: Array.isArray(row.emails) ? (row.emails[0] ?? '') : (row.email ?? ''),
            };
            this.closeMenu();
            this.results = [];
            this.q = '';
            this.creating = false;
            this.matches = [];
            this.createName = '';
            this.highlight = -1;
            this.$dispatch('directory-picked', { field: this.field, record: this.selected });
        },

        clear({ silent = false } = {}) {
            this.selected = null;
            this.q = '';
            this.creating = false;
            this.matches = [];

            if (! silent) {
                this.$dispatch('directory-picked', { field: this.field, record: null });
            }
        },

        startCreate(prefill = null) {
            this.creating = true;
            this.closeMenu();
            this.error = '';
            this.matches = [];
            this.createName = (prefill ?? this.q ?? '').trim();
            this.extra = { phone: '', email: '' };
        },

        cancelCreate() {
            this.creating = false;
            this.matches = [];
            this.error = '';
            this.openMenu();
        },

        async create({ confirmDuplicate = false } = {}) {
            const name = (this.createName || this.q || '').trim();

            if (name === '' || this.saving) {
                this.error = this.type === 'organization' ? 'Company name is required.' : 'Name is required.';

                return;
            }

            this.saving = true;
            this.error = '';

            const endpoints = [];

            if ((this.extra.phone ?? '').trim() !== '') {
                endpoints.push({ channel: 'phone', label: 'main', value: this.extra.phone.trim(), is_primary: true });
            }

            if ((this.extra.email ?? '').trim() !== '') {
                endpoints.push({ channel: 'email', label: 'main', value: this.extra.email.trim(), is_primary: true });
            }

            const payload = this.type === 'organization'
                ? {
                    name,
                    kind: this.kind || 'general',
                    endpoints,
                    confirm_duplicate: confirmDuplicate,
                }
                : {
                    first_name: name.split(/\s+/)[0],
                    last_name: name.split(/\s+/).slice(1).join(' '),
                    organization_id: this.organizationId,
                    endpoints,
                    confirm_duplicate: confirmDuplicate,
                };

            try {
                const response = await fetch(this.createUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrf || csrfToken(this.$el),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(payload),
                });
                const json = await response.json();

                if (response.status === 422 && Array.isArray(json.matches) && json.matches.length > 0) {
                    this.matches = json.matches;
                    this.error = json.message ?? 'A matching record already exists.';

                    return;
                }

                if (! response.ok) {
                    this.error = Object.values(json.errors ?? {}).flat()[0] ?? json.message ?? 'Could not create.';

                    return;
                }

                this.extra = { phone: '', email: '' };
                this.matches = [];
                this.pick(json);
            } catch (error) {
                this.error = 'Could not create. Try again.';
            } finally {
                this.saving = false;
            }
        },
    };
}

/**
 * In-context vehicle history. Loads one tab at a time as JSON { html, counts, filters } and leaves the repair order
 * page - including any unsaved form fields - exactly where it is. Tab, scope, search, date/mileage filters, and
 * paging are all fetch() reloads of the overlay body; nothing here navigates.
 *
 * Focus: after every JSON action the overlay re-renders its body, so focus is put back on the row or field the
 * advisor was working in (or the body itself) instead of falling to the top of the page.
 *
 * Limitations: "Add to estimate" goes through the worksheet form submit, which refreshes the estimate in place and
 * may move focus into the worksheet once; focus is returned to the overlay afterwards. The price-changed warning is
 * shown on the Deferred row after the reload, not in a toast. Links to historic documents open in a new tab by design.
 */
export function arkRoHistoryOverlay(config = {}) {
    return {
        url: config.url,
        tab: 'repairs',
        scope: 'vehicle',
        q: '',
        from: '',
        to: '',
        mileageMin: '',
        mileageMax: '',
        page: 1,
        html: '',
        counts: config.counts ?? {},
        loading: false,
        message: '',
        messageTone: 'success',
        searchTimer: null,

        init() {
            this.$watch('$store.roOverlay.active', (active) => {
                if (active !== 'history') {
                    return;
                }

                const detail = this.$store.roOverlay.detail ?? {};
                this.tab = detail.tab ?? this.tab ?? 'repairs';
                this.page = 1;
                this.message = '';
                this.load();
            });
        },

        get open() {
            return this.$store.roOverlay.active === 'history';
        },

        close() {
            this.$store.roOverlay.close();
        },

        get filtersActive() {
            return [this.from, this.to, this.mileageMin, this.mileageMax].some((value) => String(value ?? '').trim() !== '');
        },

        get filtersApply() {
            return ['repairs', 'inspections', 'other'].includes(this.tab);
        },

        /** Query string for the current tab, scope, search, filters, and page. Empty filters are omitted. */
        queryParams() {
            const params = new URLSearchParams({
                tab: this.tab,
                scope: this.scope,
                q: this.q,
                page: String(this.page),
            });

            const filters = { from: this.from, to: this.to, mileage_min: this.mileageMin, mileage_max: this.mileageMax };

            Object.entries(filters).forEach(([key, value]) => {
                if (String(value ?? '').trim() !== '') {
                    params.set(key, String(value).trim());
                }
            });

            return params;
        },

        filtersChanged() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => {
                this.page = 1;
                this.load();
            }, 350);
        },

        clearFilters() {
            this.from = '';
            this.to = '';
            this.mileageMin = '';
            this.mileageMax = '';
            this.page = 1;
            this.load();
        },

        /** Put focus back inside the freshly rendered body: a specific row/field when it still exists, else the body. */
        restoreFocus(selector = null) {
            this.$nextTick(() => {
                const root = this.$refs.content;
                const target = (selector ? root?.querySelector(selector) : null) ?? root?.querySelector('[data-history-body]');

                if (target instanceof HTMLElement) {
                    target.focus({ preventScroll: true });
                }
            });
        },

        async load(focusSelector = null) {
            this.loading = true;

            try {
                const params = this.queryParams();
                const response = await fetch(`${this.url}?${params}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (! response.ok) {
                    throw new Error('history');
                }

                const json = await response.json();

                this.html = json.html;
                this.counts = json.counts ?? this.counts;

                // The server normalizes bad dates/mileage (and swapped ranges); show what was actually applied.
                if (json.filters) {
                    this.from = json.filters.from ?? '';
                    this.to = json.filters.to ?? '';
                    this.mileageMin = json.filters.mileage_min ?? '';
                    this.mileageMax = json.filters.mileage_max ?? '';
                }
            } catch (error) {
                this.html = '<div class="alert alert-danger mb-0">Could not load history. Close and try again.</div>';
            } finally {
                this.loading = false;
            }

            if (focusSelector !== null) {
                this.restoreFocus(focusSelector);
            }
        },

        setTab(tab) {
            this.tab = tab;
            this.page = 1;
            this.load();
        },

        setScope(scope) {
            this.scope = scope;
            this.page = 1;
            this.load();
        },

        searchChanged() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => {
                this.page = 1;
                this.load();
            }, 250);
        },

        notify(message, tone = 'success') {
            this.message = message;
            this.messageTone = tone;
        },

        selectedKeys(root, attribute) {
            return [...root.querySelectorAll(`[${attribute}]:checked`)].map((input) => input.value);
        },

        async onContentClick(event) {
            const pageButton = event.target.closest('[data-history-page]');

            if (pageButton) {
                this.page = Number(pageButton.dataset.historyPage);
                this.load('');

                return;
            }

            const addButton = event.target.closest('[data-history-add]');

            if (addButton) {
                const row = addButton.closest('[data-history-deferred]');

                await this.addToEstimate([addButton.dataset.historyAdd], row ? `[data-history-deferred="${row.dataset.historyDeferred}"]` : '');

                return;
            }

            const addSelected = event.target.closest('[data-history-add-selected]');

            if (addSelected) {
                const keys = this.selectedKeys(event.currentTarget, 'data-history-deferred-select');

                if (keys.length === 0) {
                    this.notify('Select at least one item first.', 'warning');

                    return;
                }

                await this.addToEstimate(keys, '[data-history-add-selected]');

                return;
            }

            const unlink = event.target.closest('[data-history-unlink]');

            if (unlink) {
                const row = unlink.closest('[data-history-note]');

                await this.postJson(unlink.dataset.historyUnlink, null, 'DELETE', row ? `[data-history-note="${row.dataset.historyNote}"]` : '');
            }
        },

        /** Reuse the existing add-to-estimate routes through the worksheet so the estimate refreshes in place. */
        async addToEstimate(formIds, focusSelector = '') {
            let added = 0;

            for (const formId of formIds) {
                const form = document.getElementById(formId);

                if (! (form instanceof HTMLFormElement)) {
                    continue;
                }

                const ok = await window.arkWorksheetFormSubmit(form);

                if (ok !== false) {
                    added += 1;
                }
            }

            this.notify(
                added > 0 ? `Added ${added} ${added === 1 ? 'item' : 'items'} to this estimate.` : 'Nothing was added.',
                added > 0 ? 'success' : 'warning',
            );
            await this.load(focusSelector);
        },

        async onContentSubmit(event) {
            const form = event.target.closest('form[data-history-json-form]');

            if (! form) {
                return;
            }

            event.preventDefault();

            // Link selected vehicle notes to this repair order (one shared-route call per note).
            if (form.hasAttribute('data-history-link-notes')) {
                const selected = this.selectedKeys(form.closest('[data-history-body]') ?? document, 'data-history-note-select');

                if (selected.length === 0) {
                    this.notify('Select at least one note first.', 'warning');

                    return;
                }

                let linked = 0;

                for (const id of selected) {
                    const body = new FormData();
                    body.set('_token', csrfToken(form));

                    if (form.querySelector('[name="snapshot"]')?.checked) {
                        body.set('snapshot', '1');
                    }

                    const result = await this.request(formSubmitUrl(form).replace('__NOTE__', id), body);

                    if (! result.ok) {
                        this.notify(result.message, 'danger');

                        return;
                    }

                    linked += 1;
                }

                this.notify(`Added ${linked} ${linked === 1 ? 'note' : 'notes'} to this repair order.`);
                await this.load('[data-history-link-notes] button');

                return;
            }

            // One request creates the vehicle note and (when ticked) links it to this repair order in a single
            // server transaction: the note is never copied, and it is never saved without the link you asked for.
            const wantsLink = form.querySelector('[name="link_to_repair_order"]')?.checked === true;
            const created = await this.request(formSubmitUrl(form), new FormData(form));

            if (! created.ok) {
                this.notify(created.message, 'danger');
                this.restoreFocus('#history-note-body');

                return;
            }

            form.reset();
            this.notify(wantsLink ? 'Vehicle note saved and added to this repair order.' : 'Vehicle note saved.');
            await this.load('#history-note-body');
        },

        async request(url, body, method = 'POST') {
            try {
                const response = await fetch(url, {
                    method,
                    body,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken(this.$el),
                    },
                });
                const json = await response.json().catch(() => ({}));

                if (! response.ok) {
                    return { ok: false, json, message: Object.values(json.errors ?? {}).flat()[0] ?? json.message ?? 'Could not save.' };
                }

                return { ok: true, json, message: json.message ?? 'Saved.' };
            } catch (error) {
                return { ok: false, json: {}, message: 'Could not save. Try again.' };
            }
        },

        async postJson(url, body, method = 'POST', focusSelector = '') {
            const result = await this.request(url, body, method);

            this.notify(result.message, result.ok ? 'success' : 'danger');

            if (result.ok) {
                await this.load(focusSelector);
            } else {
                this.restoreFocus(focusSelector);
            }
        },
    };
}
