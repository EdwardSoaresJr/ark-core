/**
 * Inbox list live-update policy: auto-apply near the top; when scrolled, keep
 * scroll stable and apply the pending order once the advisor returns to the top.
 * Never requires a manual "New activity · Show" click.
 */

export const LIST_NEAR_TOP_PX = 48;

export function listNearTop(scrollTop, threshold = LIST_NEAR_TOP_PX) {
    return ! Number.isFinite(scrollTop) || scrollTop < threshold;
}

/**
 * @param {{ hasActiveRow: boolean, scrollTop: number }} state
 */
export function shouldAutoApplyList(state) {
    return ! state.hasActiveRow || listNearTop(state.scrollTop);
}

/**
 * @param {{ echoEnabled: boolean, socketLive: boolean }} state
 * @returns {'live'|'polling'|null}
 */
export function inboxSyncStatus(state) {
    if (! state.echoEnabled) {
        return null;
    }

    return state.socketLive ? 'live' : 'polling';
}

/**
 * @param {'live'|'polling'|null} status
 */
export function inboxSyncStatusLabel(status) {
    if (status === 'polling') {
        return 'Reconnecting…';
    }

    return '';
}
