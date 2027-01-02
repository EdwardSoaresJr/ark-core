/**
 * Temporary job-section expansion for the live repair order worksheet.
 * Ordinary toggles stay in sessionStorage for this repair order. They do not
 * write employee defaults.
 */

const SECTION_KEYS = ['details', 'lines', 'activity'];

function shopRoId() {
    const boot = window.__ARK_WORKSPACE__?.boot;
    if (boot?.entityType === 'repair_order' && boot.entityId) {
        return String(boot.entityId);
    }

    const match = window.location.pathname.match(/\/app\/repair-orders\/(\d+)/);
    return match ? match[1] : null;
}

function storageKey(id) {
    return `ark:ro-job-sections:${id}`;
}

function readState(id) {
    try {
        const raw = sessionStorage.getItem(storageKey(id));
        const parsed = raw ? JSON.parse(raw) : null;
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function writeState(id, state) {
    try {
        sessionStorage.setItem(storageKey(id), JSON.stringify(state));
    } catch {
        /* ignore */
    }
}

function sectionNode(concernId, key) {
    return document.getElementById(`concern-${concernId}-section-${key}`);
}

export function rememberJobSection(details) {
    const id = shopRoId();
    const concernId = details?.getAttribute?.('data-ro-job-section');
    const key = details?.getAttribute?.('data-job-section');
    if (!id || !concernId || !SECTION_KEYS.includes(key)) {
        return;
    }

    const state = readState(id);
    const open = new Set(Array.isArray(state[concernId]) ? state[concernId] : []);
    if (details.open) {
        open.add(key);
    } else {
        open.delete(key);
    }
    state[concernId] = [...open];
    writeState(id, state);
}

export function restoreJobSections(root = document) {
    const id = shopRoId();
    if (!id) {
        return;
    }

    const state = readState(id);
    root.querySelectorAll?.('[data-ro-job-section][data-job-section]').forEach((details) => {
        const concernId = details.getAttribute('data-ro-job-section');
        const key = details.getAttribute('data-job-section');
        if (!concernId || !SECTION_KEYS.includes(key) || !Array.isArray(state[concernId])) {
            return;
        }

        details.open = state[concernId].includes(key);
    });
}

export function revealJobSection(concernId, key) {
    const details = sectionNode(concernId, key);
    if (!details) {
        return;
    }

    details.open = true;
    rememberJobSection(details);
}

function sectionForInvalidField(field) {
    const section = field.closest?.('[data-job-section]');
    if (section) {
        return section;
    }

    const concern = field.closest?.('[id^="concern-"]');
    const concernId = concern?.id?.replace('concern-', '');
    if (!concernId) {
        return null;
    }

    if (field.closest?.('[data-concern-narrative], [id^="concern-narrative-"]')) {
        return sectionNode(concernId, 'details');
    }

    if (field.closest?.('[data-authorization-exception-dialog], [data-authorization-exception-record]')) {
        return sectionNode(concernId, 'activity');
    }

    return sectionNode(concernId, 'lines');
}

export function revealInvalidJobSections(root = document) {
    root.querySelectorAll?.('.is-invalid, [data-field-error], .ops-field-error, [aria-invalid="true"]').forEach((field) => {
        const section = sectionForInvalidField(field);
        if (section && !section.open) {
            section.open = true;
            rememberJobSection(section);
        }
    });
}

function bindDefaultForm() {
    const form = document.querySelector('[data-ro-job-defaults-form]');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const id = shopRoId();
        const body = new FormData(form);
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body,
            credentials: 'same-origin',
        });

        if (!response.ok) {
            form.submit();
            return;
        }

        if (id) {
            try {
                sessionStorage.removeItem(storageKey(id));
            } catch {
                /* ignore */
            }
        }

        window.location.reload();
    });
}

export function initRoJobSections() {
    bindDefaultForm();

    if (!shopRoId() || !document.querySelector('[data-ro-job]')) {
        return;
    }

    restoreJobSections();
    revealInvalidJobSections();

    document.addEventListener('toggle', (event) => {
        if (event.target?.matches?.('[data-ro-job-section][data-job-section]')) {
            rememberJobSection(event.target);
        }
    }, true);

    window.addEventListener('ark-workspace-modal-open', (event) => {
        const task = event.detail?.task;
        const concernId = event.detail?.context?.concernId;
        if (!concernId) {
            return;
        }

        if (['labor', 'part', 'sublet', 'note', 'fee', 'edit-line', 'saved-work', 'evidence'].includes(task)) {
            revealJobSection(concernId, 'lines');
        }

        if (['concern-narrative', 'review-estimate-notes', 'dragon-service-advisor'].includes(task)) {
            revealJobSection(concernId, 'details');
        }
    });

    const concerns = document.getElementById('worksheet-concerns');
    if (concerns && typeof MutationObserver === 'function') {
        const observer = new MutationObserver(() => {
            restoreJobSections(concerns);
            revealInvalidJobSections(concerns);
        });
        observer.observe(concerns, { childList: true, subtree: true });
    }
}
