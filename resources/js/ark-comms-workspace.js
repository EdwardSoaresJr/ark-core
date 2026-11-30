import { arkEchoEnabled, getArkEcho } from './ark-echo';
import { arkRealtimeSync } from './ark-realtime-sync';
import {
    inboxSyncStatusLabel,
    listNearTop as listScrollNearTop,
    shouldAutoApplyList,
} from './ark-comms-list-sync';

const POLL_MS = 4000;
const LIST_ROW = '[data-comms-list-row], .ops-comms-workspace__list-row';
const ACTIVE_LIST_ROW = '[data-comms-list-row].active, .ops-comms-workspace__list-row--active';

function fragmentUrl(signature = '') {
    const base = document.getElementById('ops-comms-workspace-live')?.dataset.fragmentUrl ?? '';

    if (base === '' || signature === '') {
        return base;
    }

    const url = new URL(base, window.location.origin);
    url.searchParams.set('signature', signature);

    return `${url.pathname}${url.search}`;
}

function syncListCount(count) {
    const title = document.getElementById('ops-comms-workspace');

    if (! title) {
        return;
    }

    const tabler = title.classList.contains('page-title');
    let countEl = title.querySelector('[data-comms-workspace-count]')
        || title.querySelector('[data-page-title-count]')
        || title.querySelector('.ops-pressure-count');
    const value = Number(count ?? 0);

    if (value > 0) {
        if (! countEl) {
            countEl = document.createElement('span');
            countEl.className = tabler ? 'badge bg-red-lt ms-1' : 'ops-pressure-count ops-pressure-count--inline';
            countEl.dataset.commsWorkspaceCount = '';
            title.appendChild(countEl);
        }

        countEl.dataset.commsWorkspaceCount = '';
        countEl.textContent = tabler ? String(value) : `(${value})`;
        countEl.hidden = false;
    } else if (countEl) {
        countEl.textContent = '';
        countEl.hidden = true;
    }
}

function replaceSection(sectionId, html) {
    const section = document.getElementById(sectionId);

    if (! section || typeof html !== 'string' || html === '') {
        return;
    }

    if (window.Alpine?.destroyTree) {
        window.Alpine.destroyTree(section);
    }

    section.innerHTML = html;

    if (window.Alpine?.initTree) {
        window.Alpine.initTree(section);
    }
}

function replaceSectionNav(html) {
    // Inbox uses data-comms-section-bar (compact toolbar); other sections use data-comms-section-nav.
    const nav = document.querySelector('[data-comms-section-bar], [data-comms-section-nav]');

    if (! nav || typeof html !== 'string' || html === '') {
        return;
    }

    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const fresh = template.content.querySelector('[data-comms-section-bar], [data-comms-section-nav]');

    if (fresh) {
        nav.replaceWith(fresh);
    }
}

const rowKey = (row) => row.getAttribute('data-comms-row-key') || '';

let pendingListHtml = null;

function listNearTop(list = listItemsEl()) {
    return ! list || listScrollNearTop(list.scrollTop);
}

function showSyncStatus(status) {
    const panel = document.querySelector('[data-comms-list-panel]');
    let note = panel?.querySelector('[data-comms-sync-status]');
    const label = inboxSyncStatusLabel(status);

    if (! label) {
        note?.remove();

        return;
    }

    if (! panel) {
        return;
    }

    if (! note) {
        note = document.createElement('span');
        note.className = 'badge bg-secondary-lt text-secondary';
        note.dataset.commsSyncStatus = '';
        note.setAttribute('role', 'status');
        const header = panel.querySelector('[data-comms-inbox-header]');
        (header ?? panel).append(note);
    }

    note.textContent = label;
}

/**
 * Apply list updates automatically. Near the top, replace with the fresh order.
 * When scrolled down, refresh visible rows in place, preserve scroll, and apply
 * the pending full order once the advisor returns to the top — no manual Show click.
 */
function mergeListSection(html, { anchor: keepAnchor = true } = {}) {
    const body = document.getElementById('ops-comms-workspace-list-body');
    const current = listItemsEl();
    const template = document.createElement('template');
    template.innerHTML = html;
    const freshItems = template.content.querySelector('[data-comms-list-items]');

    if (! body) {
        return;
    }

    if (shouldAutoApplyList({
        hasActiveRow: Boolean(current?.querySelector(ACTIVE_LIST_ROW)),
        scrollTop: current?.scrollTop ?? 0,
    })) {
        const selected = activeListRowHref();
        const top = current?.scrollTop ?? 0;
        replaceSection('ops-comms-workspace-list-body', html);
        restoreListScroll(top);
        if (selected) {
            markSelectedRow(selected);
        }
        pendingListHtml = null;
        showNewerAbove(false);

        return;
    }

    pendingListHtml = html;

    if (! freshItems) {
        current.querySelectorAll('[data-comms-row-key]').forEach((row) => {
            if (! row.matches(ACTIVE_LIST_ROW)) {
                row.remove();
            }
        });
        showNewerAbove(true);

        return;
    }

    const anchorKey = rowKey(current.querySelector(ACTIVE_LIST_ROW));
    const anchorTop = current.querySelector(ACTIVE_LIST_ROW).getBoundingClientRect().top;
    const freshRows = new Map([...freshItems.querySelectorAll('[data-comms-row-key]')].map((row) => [rowKey(row), row]));
    const currentRows = [...current.querySelectorAll('[data-comms-row-key]')];
    const currentKeys = currentRows.map(rowKey);
    const freshKeys = [...freshRows.keys()];

    if (freshKeys.length === currentKeys.length && freshKeys.every((key, index) => key === currentKeys[index])) {
        const selected = activeListRowHref();
        const top = current.scrollTop;
        replaceSection('ops-comms-workspace-list-body', html);
        restoreListScroll(top);
        if (selected) {
            markSelectedRow(selected);
        }
        pendingListHtml = null;
        showNewerAbove(false);

        return;
    }

    currentRows.forEach((row) => {
        const fresh = freshRows.get(rowKey(row));

        if (fresh) {
            const copy = fresh.cloneNode(true);
            copy.classList.toggle('active', row.classList.contains('active'));
            if (row.classList.contains('active')) {
                copy.setAttribute('aria-current', 'true');
            } else {
                copy.removeAttribute('aria-current');
            }
            row.replaceWith(copy);
        } else if (! row.classList.contains('active')) {
            row.remove();
        }
    });

    const kept = currentKeys.filter((key) => freshRows.has(key));
    const lastKept = Math.max(-1, ...kept.map((key) => freshKeys.indexOf(key)));
    const more = current.querySelector('[data-comms-list-more]');
    freshKeys.slice(lastKept + 1).filter((key) => ! currentKeys.includes(key)).forEach((key) => {
        current.insertBefore(freshRows.get(key).cloneNode(true), more);
    });
    const added = freshKeys.slice(0, lastKept + 1).filter((key) => ! currentKeys.includes(key)).length;
    const activeKey = rowKey(current.querySelector(ACTIVE_LIST_ROW) ?? document.createElement('a'));
    const wasAbove = new Set(currentKeys.slice(0, Math.max(0, currentKeys.indexOf(activeKey))));
    const moved = freshKeys.slice(0, Math.max(0, freshKeys.indexOf(activeKey)))
        .some((key) => key !== activeKey && currentKeys.includes(key) && ! wasAbove.has(key));
    const freshMore = freshItems.querySelector('[data-comms-list-more]');
    if (more && freshMore) {
        more.replaceWith(freshMore.cloneNode(true));
    } else if (more) {
        more.remove();
    } else if (freshMore) {
        current.append(freshMore.cloneNode(true));
    }

    const anchor = keepAnchor ? current.querySelector(`[data-comms-row-key="${CSS.escape(anchorKey)}"]`) : null;
    if (anchor) {
        current.scrollTop += anchor.getBoundingClientRect().top - anchorTop;
    }

    showNewerAbove(added > 0 || moved);
}

function showNewerAbove(show) {
    const list = listItemsEl();
    const panel = list?.closest('[data-comms-list-panel]');
    let note = panel?.querySelector('[data-comms-newer-above]');

    if (! show) {
        note?.remove();

        return;
    }

    if (! list || ! panel || note) {
        return;
    }

    panel.classList.add('position-relative');
    note = document.createElement('div');
    note.className = 'badge bg-azure-lt position-absolute start-50 translate-middle-x shadow-sm';
    note.style.top = `${list.offsetTop + 8}px`;
    note.style.zIndex = '5';
    note.dataset.commsNewerAbove = '';
    note.setAttribute('role', 'status');
    note.textContent = 'Newer conversations above';
    panel.append(note);
}

function applyPendingListIfAtTop() {
    if (! pendingListHtml || ! listNearTop()) {
        return;
    }

    const selected = activeListRowHref();
    replaceSection('ops-comms-workspace-list-body', pendingListHtml);
    pendingListHtml = null;
    showNewerAbove(false);
    if (selected) {
        markSelectedRow(selected);
    }
}

function showActionError(message) {
    const thread = document.getElementById('ops-comms-workspace-thread');

    if (! thread) {
        return;
    }

    thread.querySelector('[data-comms-action-error]')?.remove();
    const alert = document.createElement('div');
    alert.className = 'alert alert-danger m-2 mb-0';
    alert.setAttribute('role', 'alert');
    alert.dataset.commsActionError = '';
    alert.textContent = message;
    thread.prepend(alert);
}

function listItemsEl() {
    return document.querySelector('#ops-comms-workspace-list [data-comms-list-items], #ops-comms-workspace-list .ops-comms-workspace__list-items');
}

function captureListScroll() {
    return listItemsEl()?.scrollTop ?? 0;
}

function restoreListScroll(top) {
    const el = listItemsEl();

    if (el) {
        el.scrollTop = top;
    }
}

function hrefKey(href) {
    if (! href) {
        return '';
    }

    try {
        const url = new URL(href, window.location.origin);
        // Row links never carry the advisor and channel filters or loaded-row count that the address keeps.
        url.searchParams.delete('owner');
        url.searchParams.delete('channel');
        url.searchParams.delete('shown');
        url.searchParams.sort();

        return `${url.pathname}${url.search}`;
    } catch {
        return href;
    }
}

const SELECTION_FEEDBACK_MS = 180;

function wait(ms) {
    if (ms <= 0) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        window.setTimeout(resolve, ms);
    });
}

function markSelectedRow(href) {
    if (! href) {
        return;
    }

    const selected = hrefKey(href);

    document.querySelectorAll(LIST_ROW).forEach((row) => {
        const active = hrefKey(row.getAttribute('href')) === selected;

        if (row.hasAttribute('data-comms-list-row')) {
            row.classList.toggle('active', active);

            if (active) {
                row.setAttribute('aria-current', 'true');
            } else {
                row.removeAttribute('aria-current');
            }

            return;
        }

        row.classList.toggle('ops-comms-workspace__list-row--active', active);
    });
}

function activeListRowHref() {
    return document.querySelector(ACTIVE_LIST_ROW)?.getAttribute('href') ?? null;
}

let selectionSwitching = false;
let actionBusyDepth = 0;

function paintActionBubble() {
    const thread = document.getElementById('ops-comms-workspace-thread');

    if (! thread) {
        return;
    }

    const active = selectionSwitching || actionBusyDepth > 0;

    thread.classList.toggle('is-switching', active);
    thread.querySelector('[data-comms-switch]')?.classList.toggle('d-none', ! active);

    if (active) {
        thread.setAttribute('aria-busy', 'true');
    } else {
        thread.removeAttribute('aria-busy');
    }
}

function setSelectionSwitching(active) {
    selectionSwitching = active;
    paintActionBubble();
}

function setActionBusy(active) {
    actionBusyDepth += active ? 1 : -1;

    if (actionBusyDepth < 0) {
        actionBusyDepth = 0;
    }

    paintActionBubble();
}

function selectionFeedbackRemaining(startedAt, now = performance.now()) {
    return Math.max(0, SELECTION_FEEDBACK_MS - (now - startedAt));
}

function syncFragmentUrl(nextUrl) {
    const live = document.getElementById('ops-comms-workspace-live');

    if (! live) {
        return;
    }

    const fragment = new URL(live.dataset.fragmentUrl || nextUrl.href, window.location.origin);

    ['conversation', 'lead', 'call', 'filter', 'section', 'platform_conversation', 'owner'].forEach((key) => {
        if (nextUrl.searchParams.has(key)) {
            fragment.searchParams.set(key, nextUrl.searchParams.get(key));
        } else if (key === 'conversation' || key === 'lead' || key === 'call' || key === 'platform_conversation') {
            fragment.searchParams.delete(key);
        }
    });

    fragment.searchParams.delete('signature');
    live.dataset.fragmentUrl = `${fragment.pathname}${fragment.search}`;
}

function selectionHref(url) {
    return url.searchParams.has('conversation')
        || url.searchParams.has('lead')
        || url.searchParams.has('call')
        || url.searchParams.has('platform_conversation');
}

function setThreadOpen(open) {
    const workspace = document.querySelector('[data-comms-workspace], .ops-comms-workspace');
    const state = window.Alpine?.$data?.(workspace) ?? workspace?._x_dataStack?.[0];

    if (! state || ! ('threadOpen' in state)) {
        return;
    }

    state.threadOpen = Boolean(open);
}

function threadMessagesEl() {
    return document.getElementById('comms-workspace-thread-messages');
}

function captureThreadScroll() {
    const el = threadMessagesEl();

    if (! el) {
        return null;
    }

    return {
        distanceFromBottom: el.scrollHeight - el.scrollTop - el.clientHeight,
    };
}

function scrollThreadToBottom() {
    const el = threadMessagesEl();

    if (! el) {
        return;
    }

    el.scrollTop = el.scrollHeight;
}

function restoreThreadScroll(state) {
    const el = threadMessagesEl();

    if (! el) {
        return;
    }

    if (state === null || state.distanceFromBottom < 96) {
        scrollThreadToBottom();

        return;
    }

    el.scrollTop = el.scrollHeight - el.clientHeight - state.distanceFromBottom;
}

function composerFieldKey(field) {
    return field?.name || field?.id || '';
}

function interruptDialogOpen() {
    const root = document.querySelector('[data-ark-comms-interrupt]');

    if (! root) {
        return false;
    }

    try {
        const data = window.Alpine?.$data?.(root);

        if (data) {
            return data.activeCall != null || data.activeMessage != null;
        }
    } catch {
        // Fall through to DOM visibility.
    }

    return [...root.querySelectorAll('[role="alertdialog"], [role="dialog"]')]
        .some((dialog) => dialog.getClientRects().length > 0);
}

function captureComposerState() {
    const active = document.activeElement;
    const composerRoot = document.getElementById('comms-thread-composer')
        || document.getElementById('comms-call-note-composer');
    const tabsRoot = document.querySelector('[data-comms-composer-tabs]');

    if (! composerRoot) {
        return null;
    }

    const fields = {};
    composerRoot.querySelectorAll('textarea, input:not([type="hidden"])').forEach((field) => {
        const key = composerFieldKey(field);

        if (! key || field.readOnly || field.disabled) {
            return;
        }

        fields[key] = field.value;
    });

    let tab = null;
    try {
        tab = window.Alpine?.$data?.(tabsRoot)?.tab ?? null;
    } catch {
        tab = null;
    }

    const activeKey = active && composerRoot.contains(active) ? composerFieldKey(active) : '';
    const activeField = activeKey
        ? {
            name: activeKey,
            selectionStart: typeof active.selectionStart === 'number' ? active.selectionStart : null,
            selectionEnd: typeof active.selectionEnd === 'number' ? active.selectionEnd : null,
        }
        : null;

    return { fields, activeField, tab };
}

function restoreComposerState(state, { restoreFocus = true } = {}) {
    if (! state) {
        return;
    }

    const composerRoot = document.getElementById('comms-thread-composer')
        || document.getElementById('comms-call-note-composer');
    const tabsRoot = document.querySelector('[data-comms-composer-tabs]');

    if (! composerRoot) {
        return;
    }

    if (state.tab && tabsRoot) {
        try {
            const tabs = window.Alpine?.$data?.(tabsRoot);

            if (tabs && typeof tabs.tab !== 'undefined') {
                tabs.tab = state.tab;
            }
        } catch {
            // Tab restore is best-effort under Alpine remounts.
        }
    }

    Object.entries(state.fields || {}).forEach(([name, value]) => {
        const field = composerRoot.querySelector(`[name="${CSS.escape(name)}"], #${CSS.escape(name)}`);

        if (! field || (field.tagName !== 'TEXTAREA' && field.tagName !== 'INPUT') || field.readOnly || field.disabled) {
            return;
        }

        if (typeof value === 'string') {
            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });

    if (! restoreFocus || interruptDialogOpen() || ! state.activeField?.name) {
        return;
    }

    const focusField = composerRoot.querySelector(
        `[name="${CSS.escape(state.activeField.name)}"], #${CSS.escape(state.activeField.name)}`,
    );

    if (! focusField) {
        return;
    }

    focusField.focus({ preventScroll: true });

    if (
        typeof state.activeField.selectionStart === 'number'
        && typeof state.activeField.selectionEnd === 'number'
        && typeof focusField.setSelectionRange === 'function'
    ) {
        focusField.setSelectionRange(state.activeField.selectionStart, state.activeField.selectionEnd);
    }
}

let lastMarkedReadKey = '';

const NEAR_BOTTOM = 96;
const DRAFT_PREFIX = 'ark-comms-draft:';

function threadKey() {
    return threadMessagesEl()?.dataset.conversationKey ?? '';
}

function distanceFromBottom(el) {
    return el.scrollHeight - el.scrollTop - el.clientHeight;
}

function composerFields() {
    return [...document.querySelectorAll('#ops-comms-workspace-thread [data-comms-composer] textarea')]
        .filter((field) => field.id || field.name);
}

function saveDraft() {
    const key = threadKey();

    if (key === '') {
        return;
    }

    const draft = {};
    composerFields().forEach((field) => {
        if (field.value.trim() !== '') {
            draft[field.id || field.name] = field.value;
        }
    });

    try {
        if (Object.keys(draft).length === 0) {
            sessionStorage.removeItem(DRAFT_PREFIX + key);
        } else {
            sessionStorage.setItem(DRAFT_PREFIX + key, JSON.stringify(draft));
        }
    } catch {
        // Private browsing without storage: drafts last until the page changes.
    }
}

function restoreDraft() {
    const key = threadKey();
    let draft = null;

    try {
        draft = key === '' ? null : JSON.parse(sessionStorage.getItem(DRAFT_PREFIX + key) || 'null');
    } catch {
        draft = null;
    }

    if (! draft) {
        return;
    }

    composerFields().forEach((field) => {
        const value = draft[field.id || field.name];

        if (typeof value === 'string' && field.value === '') {
            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });
}

function forgetDraftField(field) {
    const key = threadKey();

    if (key === '' || ! field) {
        return;
    }

    try {
        const draft = JSON.parse(sessionStorage.getItem(DRAFT_PREFIX + key) || 'null');

        if (! draft) {
            return;
        }

        delete draft[field.id || field.name];

        if (Object.keys(draft).length === 0) {
            sessionStorage.removeItem(DRAFT_PREFIX + key);
        } else {
            sessionStorage.setItem(DRAFT_PREFIX + key, JSON.stringify(draft));
        }
    } catch {
        // Nothing stored.
    }
}

function lastEntryKey(scope = document) {
    const entries = scope.querySelectorAll('#comms-workspace-thread-messages [data-comms-entry], [data-comms-thread-body] [data-comms-entry]');

    return entries.length > 0 ? entries[entries.length - 1].dataset.commsEntry : '';
}

/**
 * Appends the refreshed thread's entries that came after the newest one on screen; returns how many.
 */
function appendNewEntries(threadHtml, afterKey) {
    const body = threadMessagesEl();

    if (! body || afterKey === '') {
        return 0;
    }

    const template = document.createElement('template');
    template.innerHTML = threadHtml;
    const freshBody = template.content.querySelector('[data-comms-thread-body]');

    if (! freshBody) {
        return 0;
    }

    const children = [...freshBody.children];
    const at = children.findIndex((child) => child.dataset?.commsEntry === afterKey);

    if (at === -1) {
        return 0;
    }

    const fresh = children.slice(at + 1).filter((child) => ! child.dataset?.commsEntry || ! body.querySelector(`[data-comms-entry="${CSS.escape(child.dataset.commsEntry)}"]`));
    const lastDate = [...body.querySelectorAll('[data-comms-date]')].pop()?.dataset.commsDate;
    fresh.forEach((child) => {
        if (child.dataset?.commsDate && child.dataset.commsDate === lastDate) {
            return;
        }
        body.appendChild(child);
    });

    return fresh.filter((child) => child.dataset?.commsEntry).length;
}

function newBelowButton() {
    return document.querySelector('#ops-comms-workspace-thread [data-comms-new-below]');
}

function showNewBelow() {
    newBelowButton()?.classList.remove('d-none');
}

function hideNewBelow() {
    newBelowButton()?.classList.add('d-none');
}

function syncViewportHeight() {
    const viewport = window.visualViewport;

    if (viewport) {
        document.documentElement.style.setProperty('--ark-viewport-height', `${Math.round(viewport.height)}px`);
    }
}

function markOpenConversationRead() {
    const body = threadMessagesEl();
    const markUrl = body?.dataset.markReadUrl ?? '';
    const key = body?.dataset.conversationKey ?? '';

    if (markUrl === '' || key === '' || key === lastMarkedReadKey) {
        return;
    }

    lastMarkedReadKey = key;

    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    fetch(markUrl, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body: '{}',
    }).then(() => {
        // The message popup and attention count follow the read state.
        document.dispatchEvent(new CustomEvent('ark:call-queue-refresh', { bubbles: true }));
    }).catch(() => {
        // Read state catches up on the next open - stay quiet.
    });
}

export function initCommsWorkspace() {
    const root = document.getElementById('ops-comms-workspace-live');
    const url = fragmentUrl();

    if (! root || url === '') {
        return;
    }

    let inflight = false;
    let selectionGeneration = 0;
    let lastSignature = root.dataset.pollSignature ?? '';

    const applyPayload = (payload, { replaceList = true, mergeList = false, selectedHref = null, preserveThread = false } = {}) => {
        if (! payload || payload.unchanged) {
            return;
        }

        saveDraft();
        const threadScroll = captureThreadScroll();
        const composerState = captureComposerState();
        const listScroll = captureListScroll();
        const selectedKey = selectedHref
            ?? activeListRowHref();
        const keyBefore = threadKey();
        const newestBefore = lastEntryKey();
        const thread = threadMessagesEl();
        // Explicit conversation selection must always paint. Interrupt overlays only hold the
        // composer during background poll/realtime refresh — never block click-to-open.
        const holdComposer = interruptDialogOpen() && selectedHref === null;
        // A reader who loaded earlier messages and is reading them keeps them: the refresh would cut the thread back
        // to its latest page. New messages still arrive live, with the indicator.
        // Work actions (pin/archive/spam) refresh the list in place and keep the open thread/composer.
        const keepThread = preserveThread
            || holdComposer
            || (selectedHref === null && thread?.dataset.extended === '1'
                && threadScroll !== null && threadScroll.distanceFromBottom >= NEAR_BOTTOM);

        if (mergeList && typeof payload.list === 'string' && payload.list !== '') {
            // After the advisor's own action the next row takes the departed one's place; a live update keeps the
            // open row still.
            mergeListSection(payload.list, { anchor: selectedHref === null });
        } else if (replaceList && typeof payload.list === 'string' && payload.list !== '') {
            replaceSection('ops-comms-workspace-list-body', payload.list);
        }
        replaceSectionNav(payload.nav);
        let appended = 0;
        // preserveThread (work-action list refresh): update list/context only — never remount or
        // append into the open composer thread.
        if (! preserveThread) {
            if (! holdComposer && typeof payload.thread === 'string' && payload.thread !== '' && ! keepThread) {
                replaceSection('ops-comms-workspace-thread', payload.thread);
            } else if (! holdComposer && keepThread && typeof payload.thread === 'string' && payload.thread !== '') {
                appended = appendNewEntries(payload.thread, newestBefore);
            }
        }
        const sameConversation = keyBefore !== '' && keyBefore === threadKey();
        if (! holdComposer && typeof payload.context === 'string' && payload.context !== '') {
            replaceSection('ops-comms-workspace-context', payload.context);
        }
        // selection_only responses omit the list; do not zero the Inbox count from that path.
        if (payload.list_count !== undefined && typeof payload.list === 'string') {
            syncListCount(payload.list_count);
        }

        requestAnimationFrame(() => {
            if (! keepThread && ! holdComposer) {
                restoreThreadScroll(sameConversation ? threadScroll : null);
            }
            if (sameConversation || holdComposer) {
                restoreComposerState(composerState, { restoreFocus: ! holdComposer });
                restoreDraft();
            } else {
                restoreDraft();
            }
            if (! (mergeList && selectedHref === null)) {
                restoreListScroll(listScroll);
            }
            if (! holdComposer) {
                markOpenConversationRead();
            }

            const newArrived = keepThread ? appended > 0 : (newestBefore !== '' && lastEntryKey() !== newestBefore);
            if (sameConversation && newArrived && threadScroll !== null && threadScroll.distanceFromBottom >= NEAR_BOTTOM) {
                showNewBelow();
            }

            if (selectedKey) {
                markSelectedRow(selectedKey);
            }
        });
    };

    const fetchWorkspace = async (requestUrl) => {
        const response = await fetch(requestUrl, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (! response.ok) {
            return null;
        }

        return response.json();
    };

    const openSelection = async (nextUrl, {
        push = true,
        replace = false,
        refreshList = false,
        mergeList = false,
        preserveThread = false,
    } = {}) => {
        const live = document.getElementById('ops-comms-workspace-live');

        if (! live) {
            return false;
        }

        const fragment = new URL(live.dataset.fragmentUrl || nextUrl.href, window.location.origin);

        ['conversation', 'lead', 'call', 'filter', 'section', 'platform_conversation', 'owner'].forEach((key) => {
            if (nextUrl.searchParams.has(key)) {
                fragment.searchParams.set(key, nextUrl.searchParams.get(key));
            } else if (key === 'conversation' || key === 'lead' || key === 'call' || key === 'platform_conversation') {
                fragment.searchParams.delete(key);
            }
        });

        fragment.searchParams.delete('signature');

        const selectedHref = `${nextUrl.pathname}${nextUrl.search}`;
        const currentHref = activeListRowHref() ?? '';
        const changing = hrefKey(currentHref) !== hrefKey(selectedHref);

        // Row click: fetch selected panels only. Thread first so the composer is usable;
        // customer sidebar follows in a second request. Never rebuild the Inbox list.
        // Work actions pass refreshList so pin/archive/spam reorder the Inbox immediately.
        const selectionOnly = ! refreshList && (fragment.searchParams.has('conversation')
            || fragment.searchParams.has('lead')
            || fragment.searchParams.has('call')
            || fragment.searchParams.has('platform_conversation'));

        if (selectionOnly) {
            fragment.searchParams.set('selection_only', '1');
            fragment.searchParams.set('panels', 'thread');
        } else {
            fragment.searchParams.delete('selection_only');
            fragment.searchParams.delete('panels');
        }

        markSelectedRow(selectedHref);

        if (changing) {
            setSelectionSwitching(true);
        }

        inflight = true;
        selectionGeneration += 1;
        const generation = selectionGeneration;
        const startedAt = performance.now();
        const stillCurrent = () => generation === selectionGeneration;

        try {
            const payload = await fetchWorkspace(`${fragment.pathname}${fragment.search}`);

            if (! stillCurrent()) {
                return 'stale';
            }

            if (! payload || (payload.unchanged === true && ! payload.thread)) {
                setSelectionSwitching(false);

                if (payload?.unchanged === true) {
                    setThreadOpen(selectionHref(nextUrl));
                }

                return false;
            }

            setThreadOpen(selectionHref(nextUrl));

            if (changing) {
                await wait(selectionFeedbackRemaining(startedAt));
            }

            if (! stillCurrent()) {
                return 'stale';
            }

            lastSignature = String(payload.signature ?? lastSignature);
            setSelectionSwitching(false);
            applyPayload(payload, {
                replaceList: refreshList,
                mergeList,
                selectedHref,
                preserveThread: preserveThread && ! changing,
            });
            syncFragmentUrl(nextUrl);

            if (selectionOnly && stillCurrent()) {
                // Drop the previous conversation's actions immediately so Resolve/Assign/RO
                // cannot target the wrong customer while the sidebar request is in flight.
                const contextMount = document.getElementById('ops-comms-workspace-context');
                if (contextMount) {
                    contextMount.innerHTML = '<div class="card flex-fill overflow-hidden" data-comms-context-card data-comms-context-loading aria-busy="true"><div class="card-body text-secondary small p-3">Loading customer context…</div></div>';
                }

                const contextUrl = new URL(fragment.href);
                contextUrl.searchParams.set('panels', 'context');
                fetchWorkspace(`${contextUrl.pathname}${contextUrl.search}`).then((contextPayload) => {
                    if (! stillCurrent() || ! contextPayload || typeof contextPayload.context !== 'string') {
                        return;
                    }

                    replaceSection('ops-comms-workspace-context', contextPayload.context);
                }).catch(() => {
                    // Sidebar catches up on the next poll or re-open.
                });
            }

            // Row links name only the conversation and lane; the address keeps the advisor and channel filters and
            // how many rows are loaded, so Back, Forward and reload return to the same list.
            const address = new URL(selectedHref, window.location.origin);
            ['owner', 'channel', 'shown'].forEach((key) => {
                if (! address.searchParams.has(key) && fragment.searchParams.has(key)) {
                    address.searchParams.set(key, fragment.searchParams.get(key));
                }
            });
            const historyHref = `${address.pathname}${address.search}`;

            if (push) {
                window.history.pushState({ commsWorkspace: true }, '', historyHref);
            } else if (replace) {
                window.history.replaceState({ commsWorkspace: true }, '', historyHref);
            }

            requestAnimationFrame(() => {
                scrollThreadToBottom();
                markOpenConversationRead();
            });

            return true;
        } catch {
            if (! stillCurrent()) {
                return 'stale';
            }

            setSelectionSwitching(false);

            return false;
        } finally {
            if (stillCurrent()) {
                inflight = false;
            }
        }
    };

    const refresh = async () => {
        if (inflight || document.hidden || actionBusyDepth > 0) {
            return;
        }

        inflight = true;
        const generation = selectionGeneration;

        try {
            const response = await fetch(fragmentUrl(lastSignature) || url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (! response.ok || generation !== selectionGeneration) {
                return;
            }

            const payload = await response.json();

            if (generation !== selectionGeneration) {
                return;
            }

            const signature = String(payload.signature ?? '');

            if (payload.unchanged) {
                lastSignature = signature || lastSignature;

                return;
            }

            if (signature !== '') {
                lastSignature = signature;
            }

            applyPayload(payload, { replaceList: false, mergeList: true });
        } catch {
            // Polling backup when realtime misses - stay quiet.
        } finally {
            if (generation === selectionGeneration) {
                inflight = false;
            }
        }
    };

    const sync = arkRealtimeSync({
        refresh,
        fastMs: POLL_MS,
        slowMs: 30000,
        onStatus: showSyncStatus,
    });

    const bindRealtime = () => {
        if (! arkEchoEnabled()) {
            return;
        }

        const echo = getArkEcho();

        if (! echo) {
            return;
        }

        echo.private(window.arkShopChannel('operations.incoming-calls'))
            .listen('.call.updated', sync.trigger);

        const conversations = echo.private(window.arkShopChannel('operations.conversations'))
            .listen('.conversation.message.received', sync.trigger);

        let liveEvents = [];
        try {
            liveEvents = JSON.parse(document.getElementById('ops-comms-workspace-live')?.dataset.liveEvents || '[]');
        } catch {
            liveEvents = [];
        }
        liveEvents
            .filter((name) => typeof name === 'string' && name !== '')
            .forEach((name) => conversations.listen(name.startsWith('.') ? name : `.${name}`, sync.trigger));

        echo.private(window.arkShopChannel('operations.comms-interrupts'))
            .listen('.comms.interrupt', sync.trigger);
    };

    document.addEventListener('ark:call-queue-changed', sync.trigger);

    document.addEventListener('ark:comms-action-busy', (event) => {
        if (! document.getElementById('ops-comms-workspace-live')) {
            return;
        }

        setActionBusy(Boolean(event.detail?.active));
    });

    document.addEventListener('ark:comms-interrupt-active', () => {
        saveDraft();
        captureComposerState();
    });

    document.addEventListener('ark:comms-interrupt-idle', () => {
        restoreDraft();
        const composer = document.querySelector('#ops-comms-workspace-thread [data-comms-composer] textarea:not([readonly])');

        if (composer && ! interruptDialogOpen()) {
            composer.focus({ preventScroll: true });
        }
    });

    const SELECTION_KEYS = ['conversation', 'lead', 'call', 'platform_conversation'];

    // Assign, follow-up, waiting, resolve, reopen and mark unread change the conversation in place: the list, the
    // lane counts, the thread and the context lane update without leaving the page, and a conversation that no
    // longer belongs in the lane hands over to its neighbour. The server's answer decides; nothing is assumed.
    const runWorkAction = async (form, submitter) => {
        const rows = [...(listItemsEl()?.querySelectorAll(LIST_ROW) ?? [])];
        const at = rows.findIndex((row) => row.matches(ACTIVE_LIST_ROW));
        const neighbour = at >= 0 ? (rows[at + 1] ?? rows[at - 1] ?? null) : null;
        const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
        const here = new URL(window.location.href);

        setActionBusy(true);

        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                credentials: 'same-origin',
                body: new FormData(form, submitter ?? undefined),
            });
            const result = await response.json().catch(() => null);

            if (! response.ok || result?.ok !== true) {
                const invalid = result?.errors ? Object.values(result.errors).flat()[0] : null;
                await openSelection(here, { push: false, mergeList: true });
                showActionError(result?.message && ! invalid ? result.message : (invalid ?? 'That did not go through. Nothing changed - try again.'));

                return;
            }

            let next = here;
            // Mark-unread "leave" still advances off the thread. A workflow status that leaves a
            // restrictive filter must keep the conversation open and explain the mismatch.
            if (result.leave === true) {
                next = new URL(here.href);
                SELECTION_KEYS.forEach((key) => next.searchParams.delete(key));

                if (neighbour) {
                    const target = new URL(neighbour.getAttribute('href'), window.location.origin);
                    SELECTION_KEYS.forEach((key) => {
                        if (target.searchParams.has(key)) {
                            next.searchParams.set(key, target.searchParams.get(key));
                        }
                    });
                }
            } else if (result.in_list === false) {
                next = here;
            }

            pendingListHtml = null;
            showNewerAbove(false);
            document.dispatchEvent(new CustomEvent('ark:call-queue-refresh', { bubbles: true }));
            // Must refreshList: otherwise selection_only skips the Inbox and pins/archive/spam
            // look unchanged until a full browser reload. Replace (not soft-merge) so pin order
            // and folder moves apply immediately even when the list is scrolled.
            const sameSelection = hrefKey(`${next.pathname}${next.search}`) === hrefKey(`${here.pathname}${here.search}`);
            const opened = await openSelection(next, {
                push: false,
                replace: true,
                refreshList: true,
                mergeList: false,
                preserveThread: sameSelection && result.leave !== true,
            });

            if (opened === false) {
                window.location.assign(next.href);
            }
        } catch {
            showActionError('That did not go through. Nothing changed - try again.');
        } finally {
            setActionBusy(false);
        }
    };

    root.addEventListener('submit', (event) => {
        const form = event.target;

        if (! (form instanceof HTMLFormElement) || event.defaultPrevented
            || (form.method || 'get').toLowerCase() !== 'post'
            // The work forms carry an input named "action", which hides form.action.
            || ! /\/communications\/conversations\/\d+\/work$/.test(new URL(form.getAttribute('action') ?? '', window.location.origin).pathname)) {
            return;
        }

        event.preventDefault();
        runWorkAction(form, event.submitter);
    });

    root.addEventListener('submit', (event) => {
        const form = event.target;

        if (! (form instanceof HTMLFormElement) || event.defaultPrevented) {
            return;
        }

        if ((form.method || 'get').toLowerCase() !== 'post') {
            return;
        }

        setActionBusy(true);
    });

    let loadingOlder = false;

    const loadOlder = async () => {
        const body = threadMessagesEl();
        const marker = body?.querySelector('[data-comms-older]');
        const live = document.getElementById('ops-comms-workspace-live');

        if (! body || ! marker || ! live || loadingOlder) {
            return;
        }

        loadingOlder = true;
        const button = marker.querySelector('[data-comms-older-load]');
        button?.classList.add('disabled');
        const request = new URL(live.dataset.fragmentUrl || url, window.location.origin);
        request.searchParams.set('older_before', marker.dataset.before ?? '');
        request.searchParams.set('older_key', marker.dataset.key ?? '');
        request.searchParams.set('loaded', marker.dataset.loaded ?? '0');
        request.searchParams.delete('signature');

        try {
            const payload = await fetchWorkspace(`${request.pathname}${request.search}`);

            if (! payload || threadMessagesEl() !== body || typeof payload.older_html !== 'string') {
                return;
            }

            const heightBefore = body.scrollHeight;
            const topBefore = body.scrollTop;
            marker.insertAdjacentHTML('afterend', payload.older_html);

            let previous = null;
            body.querySelectorAll('[data-comms-date]').forEach((line) => {
                if (previous && previous.dataset.commsDate === line.dataset.commsDate) {
                    line.remove();
                } else {
                    previous = line;
                }
            });

            body.scrollTop = topBefore + (body.scrollHeight - heightBefore);
            body.dataset.extended = '1';
            marker.dataset.loaded = String(Number(marker.dataset.loaded || 0) + Number(payload.count || 0));

            if (payload.older) {
                marker.dataset.before = payload.older.before;
                marker.dataset.key = payload.older.key;
            } else {
                marker.remove();
            }
        } catch {
            // The button stays for another try.
        } finally {
            loadingOlder = false;
            button?.classList.remove('disabled');
        }
    };

    root.addEventListener('scroll', (event) => {
        const body = event.target;

        if (! (body instanceof Element) || ! body.matches('[data-comms-thread-body]')) {
            return;
        }

        if (distanceFromBottom(body) < NEAR_BOTTOM) {
            hideNewBelow();
        }

        if (body.scrollTop < 150 && body.querySelector('[data-comms-older]')) {
            loadOlder();
        }
    }, true);

    root.addEventListener('input', (event) => {
        if (event.target instanceof HTMLTextAreaElement && event.target.closest('[data-comms-composer]')) {
            saveDraft();
        }
    });

    root.addEventListener('ark:composer-sent', (event) => {
        const composer = event.target instanceof Element ? event.target.closest('[data-ark-conversation-composer], #comms-thread-composer') : null;
        forgetDraftField(composer?.querySelector('textarea') ?? null);
    });

    root.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement && event.target.closest('[data-comms-composer]')) {
            forgetDraftField(event.target.querySelector('textarea'));
        }
    });

    document.addEventListener('ark:comms-new-below', showNewBelow);

    window.visualViewport?.addEventListener('resize', syncViewportHeight);
    syncViewportHeight();

    let loadingMore = false;

    const loadMore = async (link) => {
        const live = document.getElementById('ops-comms-workspace-live');
        const list = listItemsEl();

        if (loadingMore || inflight || ! live || ! link || ! list) {
            return;
        }

        const rows = [...list.querySelectorAll('[data-comms-row-key]')];
        const last = rows.at(-1);
        const afterKey = last?.dataset.commsRowKey ?? '';
        const afterSort = last?.dataset.commsSortAt ?? '';

        if (afterKey === '' || afterSort === '') {
            return;
        }

        loadingMore = true;
        inflight = true;
        const generation = selectionGeneration;
        const fragment = new URL(live.dataset.fragmentUrl || url, window.location.origin);
        fragment.searchParams.set('list_append', '1');
        fragment.searchParams.set('after', afterKey);
        fragment.searchParams.set('after_sort', afterSort);
        fragment.searchParams.set('loaded', String(rows.length));
        fragment.searchParams.delete('shown');
        fragment.searchParams.delete('signature');
        fragment.searchParams.delete('selection_only');
        fragment.searchParams.delete('panels');
        link.classList.add('disabled');
        link.setAttribute('aria-busy', 'true');

        try {
            const payload = await fetchWorkspace(`${fragment.pathname}${fragment.search}`);

            if (! payload || generation !== selectionGeneration) {
                return;
            }

            // Append-only page: insert new rows; do not rebuild the Inbox or touch the thread.
            if (payload.list_append) {
                const template = document.createElement('template');
                template.innerHTML = String(payload.rows ?? '');
                const existing = new Set(rows.map((row) => row.dataset.commsRowKey));
                const more = list.querySelector('[data-comms-list-more]');
                [...template.content.querySelectorAll('[data-comms-row-key]')].forEach((row) => {
                    const key = row.dataset.commsRowKey ?? '';

                    if (key === '' || existing.has(key)) {
                        return;
                    }

                    list.insertBefore(row, more);
                    existing.add(key);
                });

                if (more) {
                    if (payload.more) {
                        const moreTemplate = document.createElement('template');
                        moreTemplate.innerHTML = String(payload.more);
                        const freshMore = moreTemplate.content.querySelector('[data-comms-list-more]');
                        if (freshMore) {
                            more.replaceWith(freshMore);
                        } else {
                            more.remove();
                        }
                    } else {
                        more.remove();
                    }
                } else if (payload.more) {
                    const moreTemplate = document.createElement('template');
                    moreTemplate.innerHTML = String(payload.more);
                    const freshMore = moreTemplate.content.querySelector('[data-comms-list-more]');
                    if (freshMore) {
                        list.append(freshMore);
                    }
                }

                fragment.searchParams.delete('list_append');
                fragment.searchParams.delete('after');
                fragment.searchParams.delete('after_sort');
                fragment.searchParams.delete('loaded');
                live.dataset.fragmentUrl = `${fragment.pathname}${fragment.search}`;
                lastSignature = String(payload.signature ?? lastSignature);

                const page = new URL(window.location.href);
                if (payload.list_shown) {
                    page.searchParams.set('shown', String(payload.list_shown));
                }
                window.history.replaceState(window.history.state, '', `${page.pathname}${page.search}`);

                return;
            }

            // Legacy full-list refresh fallback.
            live.dataset.fragmentUrl = `${fragment.pathname}${fragment.search}`;
            lastSignature = String(payload.signature ?? lastSignature);
            applyPayload(payload);

            const page = new URL(window.location.href);
            page.searchParams.set('shown', link.dataset.shown ?? '');
            window.history.replaceState(window.history.state, '', `${page.pathname}${page.search}`);
        } catch {
            link.classList.remove('disabled');
            link.removeAttribute('aria-busy');
        } finally {
            loadingMore = false;
            link.removeAttribute('aria-busy');

            if (generation === selectionGeneration) {
                inflight = false;
            }
        }
    };

    root.addEventListener('scroll', (event) => {
        const list = event.target;

        if (! (list instanceof Element) || ! list.matches('[data-comms-list-items]')) {
            return;
        }

        applyPendingListIfAtTop();

        if (list.scrollHeight - list.scrollTop - list.clientHeight < 240) {
            const more = list.querySelector('[data-comms-list-more]');
            if (more && more.getAttribute('aria-busy') !== 'true') {
                loadMore(more);
            }
        }
    }, true);

    root.addEventListener('click', async (event) => {
        if (event.target instanceof Element && event.target.closest('[data-comms-older-load]')) {
            event.preventDefault();
            loadOlder();

            return;
        }

        if (event.target instanceof Element && event.target.closest('[data-comms-new-below]')) {
            scrollThreadToBottom();
            hideNewBelow();

            return;
        }

        const more = event.target instanceof Element
            ? event.target.closest('[data-comms-list-more]')
            : null;

        if (more && ! event.defaultPrevented && event.button === 0 && ! event.metaKey && ! event.ctrlKey) {
            event.preventDefault();
            loadMore(more);

            return;
        }

        const row = event.target instanceof Element
            ? event.target.closest(LIST_ROW)
            : null;

        if (
            ! row
            || event.defaultPrevented
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || event.button !== 0
        ) {
            return;
        }

        const href = row.getAttribute('href');

        if (! href) {
            return;
        }

        const next = new URL(href, window.location.origin);

        if (! selectionHref(next)) {
            return;
        }

        event.preventDefault();

        const opened = await openSelection(next);

        if (opened === false) {
            window.location.assign(href);
        }
    });

    // The message popup's Open conversation, while the workspace is on screen: open it here, not by a page load.
    document.addEventListener('ark:comms-open-conversation', (event) => {
        const request = event.detail;
        const target = request?.url ? new URL(request.url, window.location.origin) : null;

        if (! target || target.pathname !== window.location.pathname || ! selectionHref(target)) {
            return;
        }

        request.handled = true;
        const next = new URL(window.location.href);
        ['conversation', 'lead', 'call', 'platform_conversation'].forEach((key) => next.searchParams.delete(key));
        next.searchParams.set('conversation', target.searchParams.get('conversation'));
        openSelection(next, { refreshList: false }).then((opened) => {
            if (opened === false) {
                window.location.assign(target.href);
            }
        });
    });

    window.addEventListener('popstate', () => {
        if (! document.getElementById('ops-comms-workspace-live')) {
            return;
        }

        openSelection(new URL(window.location.href), { push: false, refreshList: true });
    });

    bindRealtime();
    refresh();

    requestAnimationFrame(() => {
        scrollThreadToBottom();
        restoreDraft();
        markOpenConversationRead();
    });
}
