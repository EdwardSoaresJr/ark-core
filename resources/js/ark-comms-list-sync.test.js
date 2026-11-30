import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import {
    inboxSyncStatus,
    inboxSyncStatusLabel,
    listNearTop,
    shouldAutoApplyList,
} from './ark-comms-list-sync.js';

const here = dirname(fileURLToPath(import.meta.url));

test('list near the top auto-applies without a manual refresh click', () => {
    assert.equal(listNearTop(0), true);
    assert.equal(listNearTop(47), true);
    assert.equal(listNearTop(48), false);
    assert.equal(shouldAutoApplyList({ hasActiveRow: true, scrollTop: 0 }), true);
    assert.equal(shouldAutoApplyList({ hasActiveRow: true, scrollTop: 120 }), false);
    assert.equal(shouldAutoApplyList({ hasActiveRow: false, scrollTop: 120 }), true);
});

test('sync status is restrained and only warns when live falls back to polling', () => {
    assert.equal(inboxSyncStatus({ echoEnabled: false, socketLive: false }), null);
    assert.equal(inboxSyncStatus({ echoEnabled: true, socketLive: true }), 'live');
    assert.equal(inboxSyncStatus({ echoEnabled: true, socketLive: false }), 'polling');
    assert.equal(inboxSyncStatusLabel('live'), '');
    assert.equal(inboxSyncStatusLabel(null), '');
    assert.equal(inboxSyncStatusLabel('polling'), 'Reconnecting…');
});

test('workspace script removes the New activity Show control', () => {
    const source = readFileSync(join(here, 'ark-comms-workspace.js'), 'utf8');

    assert.equal(source.includes('New activity · Show'), false);
    assert.equal(source.includes('data-comms-list-pending'), false);
    assert.equal(source.includes('showListPending'), false);
    assert.equal(source.includes('applyPendingListIfAtTop'), true);
    assert.equal(source.includes('Newer conversations above'), true);
    assert.equal(source.includes('ark-comms-list-sync'), true);
});

test('workspace script uses Inbox keyset append and preserves older-thread scroll', () => {
    const source = readFileSync(join(here, 'ark-comms-workspace.js'), 'utf8');

    assert.equal(source.includes("searchParams.set('list_append', '1')"), true);
    assert.equal(source.includes("searchParams.set('after_sort', afterSort)"), true);
    assert.equal(source.includes('payload.list_append'), true);
    assert.equal(source.includes('body.scrollTop = topBefore + (body.scrollHeight - heightBefore)'), true);
    assert.equal(source.includes("searchParams.set('older_before'"), true);
    assert.equal(source.includes("searchParams.set('selection_only', '1')"), true);
    assert.equal(
        source.includes('interruptDialogOpen() && selectedHref === null'),
        true,
        'selection must paint even when an interrupt overlay is open',
    );
});

test('work actions refresh the Inbox list immediately without a full page reload', () => {
    const source = readFileSync(join(here, 'ark-comms-workspace.js'), 'utf8');
    const runWork = source.slice(source.indexOf('const runWorkAction'));

    assert.equal(source.includes('window.location.reload'), false);
    assert.match(runWork, /refreshList:\s*true/);
    assert.match(runWork, /preserveThread:\s*sameSelection && result\.leave !== true/);
    assert.match(runWork, /mergeList:\s*false/);
    assert.equal(source.includes('preserveThread: preserveThread && ! changing'), true);
});
