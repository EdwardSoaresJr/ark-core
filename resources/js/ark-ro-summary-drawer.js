/**
 * One-action access to the repair order financial sidebar on screens too narrow
 * to show it beside the work. The same sidebar opens as a drawer, so every
 * total, tab and closeout action stays in one place.
 */
const STATE = 'data-ro-summary';
const NARROW = '(max-width: 1279.98px)';
const HASHES = ['#financial-rail', '#estimate-total-panel', '#estimate-builder-rail'];

const rail = () => document.getElementById('estimate-builder-rail');
const isOpen = () => document.documentElement.getAttribute(STATE) === 'open';
const available = () => window.matchMedia(NARROW).matches && !! rail()?.querySelector('[data-ro-summary-bar]');

function measure() {
    const footer = document.querySelector('[data-ro-orientation-header]');
    const bar = document.querySelector('[data-ark-phone-bar]');
    const edge = footer ?? (bar && bar.getClientRects().length > 0 ? bar : null);
    const bottom = edge ? Math.max(0, Math.round(window.innerHeight - edge.getBoundingClientRect().top)) : 0;
    document.documentElement.style.setProperty('--ark-ro-drawer-bottom', `${bottom}px`);

    // The top bar can sit lower than its own height, below the brand strip on tablets.
    const top = Math.max(0, ...Array.from(document.querySelectorAll('[data-ark-topbar], #ops-workspace-tabs'))
        .filter((el) => el.getClientRects().length > 0)
        .map((el) => Math.round(el.getBoundingClientRect().bottom)));
    document.documentElement.style.setProperty('--ark-ro-drawer-top', `${top}px`);
}

function syncToggles() {
    const expanded = isOpen() ? 'true' : 'false';
    document.querySelectorAll('[data-ro-summary-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-expanded', expanded);
    });
}

function setOpen(open, { restoreFocus = false } = {}) {
    const root = document.documentElement;

    if (open) {
        measure();
        root.setAttribute(STATE, 'open');
    } else {
        root.removeAttribute(STATE);
    }
    syncToggles();

    if (open) {
        const panel = rail();
        panel.setAttribute('tabindex', '-1');
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', 'Totals and closeout');
        panel.focus({ preventScroll: true });

        return;
    }

    ['tabindex', 'role', 'aria-label'].forEach((name) => rail()?.removeAttribute(name));
    if (restoreFocus) {
        Array.from(document.querySelectorAll('[data-ro-summary-toggle]'))
            .find((el) => el.getClientRects().length > 0)
            ?.focus({ preventScroll: true });
    }
}

function openFromHash() {
    if (available() && HASHES.includes(window.location.hash)) {
        setOpen(true);
    }
}

export function initRoSummaryDrawer() {
    if (window.__arkRoSummaryDrawerBound) {
        return;
    }
    window.__arkRoSummaryDrawerBound = true;

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (! target) {
            return;
        }

        if (target.closest('[data-ro-summary-toggle]')) {
            if (available()) {
                event.preventDefault();
                setOpen(! isOpen(), { restoreFocus: true });
            }

            return;
        }

        if (! isOpen()) {
            return;
        }

        if (target.closest('[data-ro-summary-close]')) {
            setOpen(false, { restoreFocus: true });

            return;
        }

        // Links that jump to the work, and footer actions that open their own
        // dialogs, hand the screen back to the workspace.
        const jump = target.closest('#estimate-builder-rail a[href^="#"]');
        const hash = jump?.getAttribute('href') ?? '';
        const inside = hash.length > 1 && rail().contains(document.getElementById(hash.slice(1)));
        if ((hash.length > 1 && ! inside && ! HASHES.includes(hash))
            || target.closest('[data-ro-footer] [data-workspace-modal-trigger], [data-ro-footer-tools] button, [data-ro-footer-tools-toggle], [data-ro-footer-top]')) {
            setOpen(false);
        }
    });

    // Capture runs before inner dialogs close themselves on the same key press.
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || ! isOpen()) {
            return;
        }
        const layered = Array.from(document.querySelectorAll('.modal.show, .offcanvas.show, .dropdown-menu.show, .ops-review-rail--payment-open, #estimate-builder-rail .ops-workspace-modal'))
            .some((el) => el.getClientRects().length > 0);
        if (! layered) {
            setOpen(false, { restoreFocus: true });
        }
    }, true);

    window.addEventListener('ark-ro-builder-open', () => {
        if (isOpen()) {
            setOpen(false);
        }
    });

    window.addEventListener('ops-show-closeout', () => {
        if (available() && ! isOpen()) {
            setOpen(true);
        }
    });
    window.addEventListener('hashchange', openFromHash);
    window.addEventListener('resize', () => {
        if (! isOpen()) {
            return;
        }
        if (available()) {
            measure();
        } else {
            setOpen(false);
        }
    });

    openFromHash();
    initRailFit();
    initInspectionTabTitle();

    // A payment that reopens by itself (validation error, terminal in progress) needs the drawer open too.
    const followPayment = () => {
        if (! isOpen() && available() && rail().classList.contains('ops-review-rail--payment-open')) {
            setOpen(true);
        }
    };
    if (rail() && typeof MutationObserver !== 'undefined') {
        new MutationObserver(followPayment).observe(rail(), { attributes: true, attributeFilter: ['class'] });
        followPayment();
    }
}

/**
 * Beside the work, a sidebar taller than the space above the footer scrolls on
 * its own. This covers pages where the inline fit script ran before the sidebar
 * existed, and follows the sidebar when worksheet refreshes replace it.
 */
function initRailFit() {
    let queued = false;
    let watched = null;
    const sizes = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(() => schedule()) : null;

    const watch = (panel) => {
        if (! sizes || watched === panel) {
            return;
        }
        watched = panel;
        sizes.disconnect();
        [panel, ...panel.children, document.querySelector('[data-ro-orientation-header]')]
            .filter(Boolean)
            .forEach((el) => sizes.observe(el));
    };

    const fit = () => {
        queued = false;
        const panel = rail();
        if (! panel?.querySelector('[data-ro-summary-bar]')) {
            return;
        }
        watch(panel);

        if (window.matchMedia(NARROW).matches) {
            panel.classList.remove('ops-review-rail--scrolls');

            return;
        }

        const footer = document.querySelector('[data-ro-orientation-header]');
        const header = panel.querySelector('#estimate-total-panel > .card-header');
        const summary = panel.querySelector('[data-rail-summary]');
        const top = parseFloat(getComputedStyle(panel).top) || 0;
        const container = panel.parentElement.getBoundingClientRect().bottom + window.scrollY;
        const below = document.documentElement.scrollHeight - container;
        const reserved = Math.max((footer ? footer.offsetHeight : 0) + 12, below);
        const available = Math.max(240, Math.floor(window.innerHeight - top - reserved));
        const headerHeight = header ? header.offsetHeight : 0;

        panel.style.setProperty('--ops-rail-max-height', `${available}px`);
        panel.style.setProperty('--ops-rail-header-height', `${headerHeight}px`);
        panel.classList.toggle('ops-review-rail--scrolls', panel.scrollHeight > available + 1);
        panel.style.setProperty('--ops-rail-pinned-height', `${headerHeight + (summary ? summary.offsetHeight : 0)}px`);
    };

    function schedule() {
        if (! queued) {
            queued = true;
            window.requestAnimationFrame(fit);
        }
    }

    if (! rail()) {
        return;
    }
    fit();
    window.addEventListener('resize', schedule);
    window.addEventListener('ark-ro-header-resize', schedule);
    window.addEventListener('load', schedule, { once: true });
    document.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('[data-totals-tab]') && rail()) {
            rail().scrollTop = 0;
        }
        schedule();
    });
    document.addEventListener('toggle', schedule, true);
    const layout = rail().parentElement;
    if (layout && typeof MutationObserver !== 'undefined') {
        new MutationObserver(() => {
            watched = null;
            schedule();
        }).observe(layout, { childList: true });
    }
}

/** Worksheet refreshes replace only the inspection signal, so the whole tab follows its tooltip. */
function initInspectionTabTitle() {
    const sync = (event) => {
        const tab = event.target instanceof Element ? event.target.closest('[data-workspace-tab="inspect"]') : null;
        const title = tab?.querySelector('#ro-inspection-tab-signal')?.getAttribute('title');
        if (title && tab.getAttribute('title') !== title) {
            tab.setAttribute('title', title);
        }
    };
    document.addEventListener('pointerover', sync);
    document.addEventListener('focusin', sync);
}
