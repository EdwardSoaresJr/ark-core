/**
 * Job Board List | Cards switcher.
 * List = lane tabs + table. Cards = Kanban columns (List lane tabs do not constrain Cards).
 *
 * Authority: server `users.job_board_view` (PATCH profile.job-board-view.update).
 * Browser localStorage / legacy cookie are mirrors and one-time migration sources.
 * Does not rewrite ?view= into the URL. Does not use viewport to override a saved preference.
 */
import {
    UiLayoutModule,
    normalizeLayout,
    readExplicitLayout,
    readViewQueryParam,
    scopeFromDocument,
    stripViewQueryParam,
    writeExplicitLayout,
} from './ark-ui-layout-preference';

function boardScope(board) {
    const docScope = scopeFromDocument(document);
    return {
        tenant: board.getAttribute('data-ark-ui-tenant') || docScope.tenant,
        userId: board.getAttribute('data-ark-ui-user') || docScope.userId,
        module: UiLayoutModule.JobBoard,
        cookieDomain: board.getAttribute('data-job-board-cookie-domain') || null,
    };
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function syncToggle(board, layout) {
    board.querySelectorAll('[data-job-board-layout-option]').forEach((btn) => {
        const option = btn.getAttribute('data-job-board-layout-option');
        const active = option === layout;
        btn.classList.toggle('active', active);
        if (active) {
            btn.setAttribute('aria-current', 'true');
        } else {
            btn.removeAttribute('aria-current');
        }
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
}

function setStatus(board, message, { isError = false } = {}) {
    const status = board.querySelector('[data-job-board-layout-status]');
    if (!status) {
        return;
    }
    if (!message) {
        status.textContent = '';
        status.classList.add('d-none');
        status.classList.remove('text-danger', 'text-secondary');
        return;
    }
    status.textContent = message;
    status.classList.remove('d-none');
    status.classList.toggle('text-danger', isError);
    status.classList.toggle('text-secondary', !isError);
}

function applyLayout(board, layout, { mode = null } = {}) {
    const nextMode = mode || layout;
    board.setAttribute('data-job-board-layout', nextMode);
    board.setAttribute('data-job-board-layout-explicit', '1');
    board.setAttribute('data-job-board-effective-layout', layout);
    syncToggle(board, layout);
}

async function persistLayout(board, layout, scope, sequence) {
    const url = board.getAttribute('data-job-board-view-persist-url');
    const token = csrfToken();
    if (!url || !token) {
        setStatus(board, 'Could not save view preference (missing security token).', { isError: true });
        return false;
    }

    try {
        const response = await fetch(url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ job_board_view: layout }),
            credentials: 'same-origin',
        });

        if (sequence !== Number(board.dataset.jobBoardLayoutPersistSeq || '0')) {
            // A newer switch superseded this request; ignore stale result.
            return true;
        }

        if (!response.ok) {
            let detail = 'Could not save view preference.';
            try {
                const payload = await response.json();
                if (payload?.message) {
                    detail = String(payload.message);
                } else if (payload?.errors?.job_board_view?.[0]) {
                    detail = String(payload.errors.job_board_view[0]);
                }
            } catch {
                // keep default message
            }
            setStatus(board, `${detail} Keeping the current view on screen.`, { isError: true });
            return false;
        }

        const payload = await response.json().catch(() => ({}));
        const saved = normalizeLayout(payload?.job_board_view) || layout;
        writeExplicitLayout(scope, saved, { cookieDomain: scope.cookieDomain });
        setStatus(board, '');
        return true;
    } catch {
        if (sequence !== Number(board.dataset.jobBoardLayoutPersistSeq || '0')) {
            return true;
        }
        setStatus(board, 'Could not save view preference. Keeping the current view on screen.', {
            isError: true,
        });
        return false;
    }
}

function initBoard(board) {
    if (board.dataset.jobBoardLayoutReady === '1') {
        return;
    }
    board.dataset.jobBoardLayoutReady = '1';
    board.dataset.jobBoardLayoutPersistSeq = '0';

    const scope = boardScope(board);
    const fromQuery = readViewQueryParam();
    const fromStore = readExplicitLayout(scope);
    const modeAttr = board.getAttribute('data-job-board-layout') || 'cards';
    const serverLayout = normalizeLayout(modeAttr) || 'cards';
    const serverExplicit = board.getAttribute('data-job-board-layout-explicit') === '1';

    let layout = serverLayout;

    if (fromQuery) {
        layout = fromQuery;
        stripViewQueryParam();
        applyLayout(board, layout);
        writeExplicitLayout(scope, layout, { cookieDomain: scope.cookieDomain });
        const seq = Number(board.dataset.jobBoardLayoutPersistSeq || '0') + 1;
        board.dataset.jobBoardLayoutPersistSeq = String(seq);
        void persistLayout(board, layout, scope, seq);
    } else if (serverExplicit) {
        layout = serverLayout;
        applyLayout(board, layout);
        writeExplicitLayout(scope, layout, { cookieDomain: scope.cookieDomain });
    } else if (fromStore) {
        // One-time migration of legacy browser preference when the account has none.
        layout = fromStore;
        applyLayout(board, layout);
        const seq = Number(board.dataset.jobBoardLayoutPersistSeq || '0') + 1;
        board.dataset.jobBoardLayoutPersistSeq = String(seq);
        void persistLayout(board, layout, scope, seq);
    } else {
        layout = 'cards';
        applyLayout(board, layout, { mode: 'cards' });
        board.setAttribute('data-job-board-layout-explicit', '0');
        writeExplicitLayout(scope, layout, { cookieDomain: scope.cookieDomain });
    }

    board.querySelectorAll('[data-job-board-layout-option]').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.preventDefault();
            const next = normalizeLayout(btn.getAttribute('data-job-board-layout-option'));
            if (!next) {
                return;
            }
            applyLayout(board, next);
            writeExplicitLayout(scope, next, { cookieDomain: scope.cookieDomain });
            const seq = Number(board.dataset.jobBoardLayoutPersistSeq || '0') + 1;
            board.dataset.jobBoardLayoutPersistSeq = String(seq);
            setStatus(board, 'Saving view…');

            // Focus is Cards navigation state. Leaving for List clears it so List tabs
            // stay authoritative and returning to Cards shows the full board.
            const url = new URL(window.location.href);
            const hadFocus = url.searchParams.has('focus');
            if (next === 'list' && hadFocus) {
                url.searchParams.delete('focus');
                url.searchParams.delete('focus_limit');
                void persistLayout(board, next, scope, seq).finally(() => {
                    window.location.assign(url.pathname + url.search + url.hash);
                });
                return;
            }

            void persistLayout(board, next, scope, seq);
        });
    });

    // Focus entry: scroll the focused workspace into view for keyboard / SR users.
    const focusRoot = board.querySelector('[data-job-board-focus]');
    if (focusRoot) {
        focusRoot.scrollIntoView({ behavior: 'auto', block: 'start' });
        const back = focusRoot.querySelector('[data-job-board-focus-back]');
        if (back instanceof HTMLElement) {
            back.focus({ preventScroll: true });
        }
    }

    const columnSelect = board.querySelector('[data-job-board-kanban-column-select]');
    if (columnSelect instanceof HTMLSelectElement) {
        const kanban = board.querySelector('[data-job-board-kanban]');
        const mobileColumnMq = window.matchMedia('(max-width: 767.98px)');

        const phoneBoardKey = 'ark:job-board-phone-scope';
        const phoneStateKey = 'ark:job-board-phone-state';

        const syncKanbanActiveColumn = () => {
            const key = columnSelect.value;
            const mobile = mobileColumnMq.matches;
            const stacked = mobile && kanban instanceof HTMLElement && kanban.getAttribute('data-phone-board') === 'all';

            if (kanban instanceof HTMLElement) {
                kanban.setAttribute('data-job-board-kanban-active-column', key);
            }

            board.querySelectorAll('[data-job-board-kanban-column]').forEach((column) => {
                if (!(column instanceof HTMLElement)) {
                    return;
                }
                const active = column.getAttribute('data-job-board-kanban-column') === key;
                column.classList.toggle('is-kanban-column-active', active);

                // Desktop keeps every lane interactive. A focused phone stage hides
                // neighbors. Phone All keeps every group available.
                if (!mobile || stacked || active) {
                    column.removeAttribute('inert');
                    column.removeAttribute('aria-hidden');
                    return;
                }

                column.setAttribute('inert', '');
                column.setAttribute('aria-hidden', 'true');
            });
        };

        const syncStatusTabs = () => {
            const stacked = kanban instanceof HTMLElement && kanban.getAttribute('data-phone-board') === 'all';
            board.querySelectorAll('[data-job-board-status-tab], [data-job-board-phone-filter]').forEach((tab) => {
                if (!(tab instanceof HTMLElement)) {
                    return;
                }
                const filter = tab.getAttribute('data-job-board-phone-filter');
                const key = tab.getAttribute('data-job-board-status-tab');
                const active = filter === 'all'
                    ? stacked
                    : filter === 'mine'
                        ? tab.classList.contains('is-active')
                        : !stacked && key === columnSelect.value;
                if (filter === 'mine') {
                    return;
                }
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        };

        const setPhoneBoard = (mode) => {
            if (!(kanban instanceof HTMLElement)) {
                return;
            }
            kanban.setAttribute('data-phone-board', mode === 'all' ? 'all' : 'column');
            try {
                sessionStorage.setItem(phoneBoardKey, mode);
            } catch {
                // Ignore private-mode storage failures.
            }
            syncStatusTabs();
            syncKanbanActiveColumn();
        };

        board.querySelectorAll('[data-job-board-phone-filter="all"]').forEach((tab) => {
            tab.addEventListener('click', (event) => {
                if (tab instanceof HTMLAnchorElement) {
                    return;
                }
                event.preventDefault();
                setPhoneBoard('all');
            });
        });

        board.querySelectorAll('[data-job-board-status-tab]').forEach((tab) => {
            tab.addEventListener('click', () => {
                const key = tab.getAttribute('data-job-board-status-tab');
                if (!key) {
                    return;
                }
                setPhoneBoard(key);
                if (columnSelect.value === key) {
                    return;
                }
                columnSelect.value = key;
                columnSelect.dispatchEvent(new Event('change'));
            });
        });

        columnSelect.addEventListener('change', () => {
            syncStatusTabs();
            syncKanbanActiveColumn();
            // Mobile swaps visibility in place — no scrollIntoView (avoids page jump).
            if (mobileColumnMq.matches) {
                return;
            }
            const column = board.querySelector(`[data-job-board-kanban-column="${columnSelect.value}"]`);
            const scroller = board.querySelector('[data-job-board-kanban-scroller]');
            if (!(column instanceof HTMLElement) || !(scroller instanceof HTMLElement)) {
                return;
            }
            column.scrollIntoView({ behavior: 'smooth', inline: 'start', block: 'nearest' });
            scroller.focus({ preventScroll: true });
        });

        if (typeof mobileColumnMq.addEventListener === 'function') {
            mobileColumnMq.addEventListener('change', syncKanbanActiveColumn);
        } else if (typeof mobileColumnMq.addListener === 'function') {
            mobileColumnMq.addListener(syncKanbanActiveColumn);
        }

        try {
            const saved = sessionStorage.getItem(phoneBoardKey);
            if (saved && saved !== 'all' && [...columnSelect.options].some((option) => option.value === saved)) {
                columnSelect.value = saved;
                if (kanban instanceof HTMLElement) {
                    kanban.setAttribute('data-phone-board', 'column');
                }
            } else if (kanban instanceof HTMLElement) {
                kanban.setAttribute('data-phone-board', 'all');
            }
        } catch {
            if (kanban instanceof HTMLElement) {
                kanban.setAttribute('data-phone-board', 'all');
            }
        }

        syncStatusTabs();
        syncKanbanActiveColumn();

        const phoneMq = window.matchMedia('(max-width: 767.98px)');
        const applyPhoneCardLimits = () => {
            if (!phoneMq.matches) {
                board.querySelectorAll('.is-phone-extra, .is-phone-empty, .is-phone-collapsed').forEach((node) => {
                    node.classList.remove('is-phone-extra', 'is-phone-empty', 'is-phone-collapsed');
                });
                return;
            }
            const stacked = kanban instanceof HTMLElement && kanban.getAttribute('data-phone-board') === 'all';
            const phoneOrder = ['work_in_progress', 'waiting_approval', 'completed', 'parts', 'estimates'];
            const columns = [...board.querySelectorAll('[data-job-board-kanban-column]')].sort((left, right) => {
                const leftKey = left.getAttribute('data-job-board-kanban-column') || '';
                const rightKey = right.getAttribute('data-job-board-kanban-column') || '';
                const leftRank = phoneOrder.indexOf(leftKey);
                const rightRank = phoneOrder.indexOf(rightKey);
                return (leftRank === -1 ? 99 : leftRank) - (rightRank === -1 ? 99 : rightRank);
            });
            let firstVisible = true;
            columns.forEach((column) => {
                if (!(column instanceof HTMLElement)) {
                    return;
                }
                const cards = [...column.querySelectorAll('[data-job-board-card]')];
                column.classList.toggle('is-phone-empty', stacked && cards.length === 0);
                const more = column.querySelector('[data-job-board-phone-more]');
                const expanded = more instanceof HTMLElement && more.getAttribute('aria-expanded') === 'true';
                const limit = stacked ? (firstVisible && cards.length > 0 ? 2 : 1) : cards.length;
                if (cards.length > 0) {
                    firstVisible = false;
                }
                cards.forEach((card, index) => {
                    card.classList.toggle('is-phone-extra', !expanded && index >= limit);
                });
                if (more instanceof HTMLElement) {
                    const hidden = Math.max(0, cards.length - limit);
                    more.hidden = hidden === 0 || expanded;
                    more.textContent = hidden === 1 ? 'View 1 more' : `View ${hidden} more`;
                }
            });
        };

        board.querySelectorAll('[data-job-board-phone-more]').forEach((button) => {
            button.addEventListener('click', () => {
                button.setAttribute('aria-expanded', 'true');
                applyPhoneCardLimits();
            });
        });

        board.querySelectorAll('[data-job-board-phone-collapse]').forEach((button) => {
            button.addEventListener('click', () => {
                const column = button.closest('[data-job-board-kanban-column]');
                if (!(column instanceof HTMLElement)) {
                    return;
                }
                const collapsed = column.classList.toggle('is-phone-collapsed');
                button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                const groupName = button.getAttribute('data-job-board-phone-group-label') || 'group';
                button.setAttribute('aria-label', `${collapsed ? 'Expand' : 'Collapse'} ${groupName}`);
            });
        });

        board.querySelectorAll('[data-job-board-phone-card]').forEach((card) => {
            card.addEventListener('click', (event) => {
                const target = event.target;
                if (!(target instanceof Element) || target.closest('[data-job-board-phone-stop], a, button, summary, details')) {
                    return;
                }
                const href = card.getAttribute('data-job-board-phone-open');
                if (href) {
                    window.location.assign(href);
                }
            });
        });

        const search = board.querySelector('input[name="q"]');
        const apply = board.querySelector('[data-job-board-filter-apply]');
        const techSelect = board.querySelector('[data-job-board-tech-select]');
        if (search instanceof HTMLInputElement && phoneMq.matches) {
            search.placeholder = 'Search board';
        }
        if (apply instanceof HTMLElement && phoneMq.matches) {
            apply.textContent = 'Apply';
        }
        if (techSelect instanceof HTMLSelectElement) {
            techSelect.addEventListener('change', () => {
                if (!phoneMq.matches) {
                    techSelect.form?.submit();
                }
            });
        }

        try {
            const saved = JSON.parse(sessionStorage.getItem(phoneStateKey) || 'null');
            if (saved && phoneMq.matches) {
                if (Array.isArray(saved.collapsed)) {
                    saved.collapsed.forEach((key) => {
                        board.querySelector(`[data-job-board-kanban-column="${key}"]`)?.classList.add('is-phone-collapsed');
                    });
                }
                if (typeof saved.scroll === 'number') {
                    window.scrollTo(0, saved.scroll);
                }
            }
        } catch {
            // Ignore unreadable board state.
        }

        window.addEventListener('pagehide', () => {
            if (!phoneMq.matches) {
                return;
            }
            const collapsed = [...board.querySelectorAll('[data-job-board-kanban-column].is-phone-collapsed')]
                .map((column) => column.getAttribute('data-job-board-kanban-column'));
            try {
                sessionStorage.setItem(phoneStateKey, JSON.stringify({ collapsed, scroll: window.scrollY }));
            } catch {
                // Ignore private-mode storage failures.
            }
        });

        applyPhoneCardLimits();
        if (typeof phoneMq.addEventListener === 'function') {
            phoneMq.addEventListener('change', applyPhoneCardLimits);
        }
        board.querySelectorAll('[data-job-board-phone-filter], [data-job-board-status-tab]').forEach((tab) => {
            tab.addEventListener('click', () => applyPhoneCardLimits());
        });
    }

    const filterToggle = board.querySelector('[data-job-board-filter-toggle]');
    const filterDrawer = board.querySelector('[data-job-board-filter-drawer]');
    if (filterToggle instanceof HTMLElement && filterDrawer instanceof HTMLElement) {
        const phoneFilters = window.matchMedia('(max-width: 767.98px)');
        const setFiltersOpen = (open) => {
            const phone = phoneFilters.matches;
            filterDrawer.classList.toggle('is-open', phone && open);
            filterDrawer.hidden = phone && !open;
            filterToggle.setAttribute('aria-expanded', phone && open ? 'true' : 'false');
        };
        filterToggle.addEventListener('click', () => {
            setFiltersOpen(!filterDrawer.classList.contains('is-open'));
        });
        filterDrawer.querySelector('[data-job-board-filter-close]')?.addEventListener('click', () => {
            setFiltersOpen(false);
            filterToggle.focus();
        });
        if (typeof phoneFilters.addEventListener === 'function') {
            phoneFilters.addEventListener('change', () => setFiltersOpen(false));
        }
        setFiltersOpen(false);
    }
}

export function initJobBoardLayout(root = document) {
    root.querySelectorAll('[data-job-board]').forEach((board) => initBoard(board));
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initJobBoardLayout());
    } else {
        initJobBoardLayout();
    }
}
