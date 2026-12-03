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
 * Searchable directory field with inline create. Writes the chosen record id into a hidden input named by
 * `field`, so it works inside any normal form post.
 */
export function arkRoDirectoryPicker(config = {}) {
    return {
        type: config.type ?? 'person',
        kind: config.kind ?? '',
        searchUrl: config.searchUrl,
        createUrl: config.createUrl,
        organizationId: config.organizationId ?? null,
        csrf: config.csrf ?? '',
        field: config.field ?? 'person_id',
        selected: config.selected ?? null,
        q: '',
        results: [],
        open: false,
        loading: false,
        creating: false,
        saving: false,
        error: '',
        extra: { phone: '', email: '' },
        timer: null,

        search() {
            clearTimeout(this.timer);
            this.error = '';
            this.open = true;

            this.timer = setTimeout(async () => {
                const term = this.q.trim();

                if (term === '') {
                    this.results = [];

                    return;
                }

                this.loading = true;

                try {
                    const params = new URLSearchParams({ q: term, type: this.type, limit: '8' });

                    if (this.kind) {
                        params.set('kind', this.kind);
                    }

                    const response = await fetch(`${this.searchUrl}?${params}`, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const json = await response.json();

                    this.results = json.results ?? [];
                } catch (error) {
                    this.error = 'Search failed. Try again.';
                } finally {
                    this.loading = false;
                }
            }, 200);
        },

        pick(row) {
            this.selected = { id: row.id, name: row.name, subtitle: row.subtitle ?? '' };
            this.open = false;
            this.results = [];
            this.q = '';
            this.creating = false;
            this.$dispatch('directory-picked', { field: this.field, record: this.selected });
        },

        clear() {
            this.selected = null;
            this.$dispatch('directory-picked', { field: this.field, record: null });
        },

        startCreate() {
            this.creating = true;
            this.open = false;
            this.error = '';
        },

        async create() {
            const name = this.q.trim();

            if (name === '' || this.saving) {
                return;
            }

            this.saving = true;
            this.error = '';

            const endpoints = [];

            if (this.extra.phone.trim() !== '') {
                endpoints.push({ channel: 'phone', label: 'main', value: this.extra.phone.trim(), is_primary: true });
            }

            if (this.extra.email.trim() !== '') {
                endpoints.push({ channel: 'email', label: 'main', value: this.extra.email.trim(), is_primary: true });
            }

            const payload = this.type === 'organization'
                ? { name, kind: this.kind || 'general', endpoints }
                : {
                    first_name: name.split(/\s+/)[0],
                    last_name: name.split(/\s+/).slice(1).join(' '),
                    organization_id: this.organizationId,
                    endpoints,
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

                if (! response.ok) {
                    this.error = Object.values(json.errors ?? {}).flat()[0] ?? json.message ?? 'Could not create.';

                    return;
                }

                this.extra = { phone: '', email: '' };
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
