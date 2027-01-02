/*
 * The top bar's page actions (components.tabler.page-context). Below md the secondary actions move into the bar's
 * overflow menu (More page actions), so the bar stays one row with the primary action in view. From md they return
 * to the bar, and any secondary action that would cover Inbox or the account menu moves back into overflow. The
 * elements themselves move, keeping their listeners and forms. A worksheet refresh that replaces the bar is
 * arranged again by the observer.
 */
const narrow = window.matchMedia('(max-width: 767.98px)');
const phone = window.matchMedia('(max-width: 700px)');

const placeContext = () => {
    const context = document.getElementById('ark-page-context');
    const bar = document.querySelector('[data-ark-topbar] > .container-fluid');
    const body = document.querySelector('main .page-body');
    if (! context || ! bar || ! body) {
        return;
    }
    if (phone.matches) {
        if (context.parentElement !== body.parentElement) {
            body.before(context);
        }
    } else if (context.parentElement !== bar) {
        const cluster = bar.querySelector(':scope > .navbar-nav.ms-auto');
        if (cluster) {
            cluster.before(context);
        } else {
            bar.append(context);
        }
    }
};

const restoreAction = (action, overflow) => {
    action.classList.replace('dropdown-item', 'btn');
    const marker = action.arkPageActionMarker;

    if (marker?.isConnected) {
        marker.replaceWith(action);
    } else {
        overflow.before(action);
    }

    delete action.arkPageActionMarker;
};

const moveActionToMenu = (action, menu) => {
    const marker = document.createComment('ark-page-action');
    action.before(marker);
    action.arkPageActionMarker = marker;
    action.classList.replace('btn', 'dropdown-item');
    menu.append(action);
};

const actionsFit = (group) => {
    const cluster = group.closest('[data-ark-topbar]')?.querySelector(':scope > .container-fluid > .navbar-nav.ms-auto');
    const search = [...document.querySelectorAll('.ark-topbar-search, [data-ark-topbar-global] [data-ops-global-search-open]')]
        .find((el) => el.getBoundingClientRect().width > 0);
    if (! cluster) {
        return true;
    }

    const actionsBox = group.getBoundingClientRect();
    const clusterBox = cluster.getBoundingClientRect();
    if (clusterBox.right > window.innerWidth + 0.5) {
        return false;
    }
    if (actionsBox.right > clusterBox.left - 8) {
        return false;
    }

    if (search) {
        const searchBox = search.getBoundingClientRect();
        if (searchBox.right > actionsBox.left - 4) {
            return false;
        }
        const context = group.closest('.ark-page-context');
        const heading = context?.querySelector('.ark-page-context__heading');
        if (heading && getComputedStyle(heading).display !== 'none') {
            const headingBox = heading.getBoundingClientRect();
            if (headingBox.width > 0 && searchBox.right > headingBox.left - 4) {
                return false;
            }
        }
    }

    return true;
};

const arrange = (group) => {
    const overflow = group.querySelector(':scope > [data-ark-page-overflow]');
    const menu = overflow?.querySelector('[data-ark-page-overflow-menu]');

    if (! menu) {
        return;
    }

    for (const action of [...menu.querySelectorAll(':scope > [data-ark-page-action]')]) {
        restoreAction(action, overflow);
    }

    overflow.hidden = true;

    if (narrow.matches) {
        for (const action of group.querySelectorAll(':scope > [data-ark-page-action="secondary"]')) {
            moveActionToMenu(action, menu);
        }
    } else {
        let guard = 0;
        while (guard < 12) {
            overflow.hidden = menu.children.length === 0;
            if (actionsFit(group)) {
                break;
            }
            const secondary = [...group.querySelectorAll(':scope > [data-ark-page-action="secondary"]')].at(-1);
            if (! secondary) {
                break;
            }
            moveActionToMenu(secondary, menu);
            overflow.hidden = false;
            guard += 1;
        }
    }

    overflow.hidden = menu.children.length === 0;

    if (! narrow.matches && ! actionsFit(group)) {
        const secondary = [...group.querySelectorAll(':scope > [data-ark-page-action="secondary"]')].at(-1);
        if (secondary) {
            moveActionToMenu(secondary, menu);
            overflow.hidden = false;
        }
    }
};

let arranging = false;

const arrangeAll = () => {
    if (arranging) {
        return;
    }
    arranging = true;
    try {
        document.querySelectorAll('[data-ark-page-actions]').forEach(arrange);
    } finally {
        // Observer callbacks from these moves run before the next frame.
        requestAnimationFrame(() => {
            arranging = false;
        });
    }
};

const start = () => {
    placeContext();
    arrangeAll();
    narrow.addEventListener('change', arrangeAll);
    window.addEventListener('resize', arrangeAll);
    phone.addEventListener('change', () => {
        placeContext();
        arrangeAll();
    });

    for (const bar of document.querySelectorAll('[data-ark-topbar]')) {
        // Arranging is idempotent, so the observer's own moves settle after one pass.
        new MutationObserver(() => {
            if (arranging) {
                return;
            }
            placeContext();
            arrangeAll();
        }).observe(bar, { childList: true, subtree: true });
    }
    const main = document.querySelector('main');
    if (main) {
        new MutationObserver(() => {
            if (arranging) {
                return;
            }
            placeContext();
            arrangeAll();
        }).observe(main, { childList: true });
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, { once: true });
} else {
    start();
}
