import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { isWorkspaceModalOpen } from './ark-form-unsaved.js';
import { blockedPanelIds } from './ark-worksheet-draft.js';

const modalSource = readFileSync(new URL('./ark-workspace-modal.js', import.meta.url), 'utf8');
const modalBlade = readFileSync(
    new URL('../views/components/tabler/workspace-modal.blade.php', import.meta.url),
    'utf8',
);
const formUnsavedSource = readFileSync(new URL('./ark-form-unsaved.js', import.meta.url), 'utf8');
const dirtyBindingsSource = readFileSync(new URL('./ark-workspace-dirty-bindings.js', import.meta.url), 'utf8');
const continuitySource = readFileSync(new URL('./ark-worksheet-continuity.js', import.meta.url), 'utf8');

test('workspace modal blade uses a static backdrop and never wires outside-click dismiss', () => {
    assert.match(modalBlade, /data-workspace-modal-static-backdrop/);
    assert.match(modalBlade, /data-bs-backdrop="static"/);
    assert.match(modalBlade, /data-workspace-modal-open="0"/);
    assert.doesNotMatch(modalBlade, /@click\.self=.*onBackdrop/);
    assert.doesNotMatch(modalBlade, /onBackdrop\(\)/);
});

test('opening a line editor focuses the authoring field after the form paints', () => {
    assert.match(modalSource, /scheduleAuthoringFocus\(\)/);
    assert.match(modalSource, /alreadyAuthoring/);
    assert.match(modalSource, /focusFirstUsefulInput\(\)/);
});

test('requestClose confirms dirty drafts and onBackdrop is a no-op', () => {
    assert.match(modalSource, /hasUnsavedModalChanges/);
    assert.match(modalSource, /Discard unsaved changes in this form\?/);
    assert.match(modalSource, /discardModalDrafts/);
    assert.match(modalSource, /onBackdrop\(\)\s*\{\s*return;/);
    assert.match(modalSource, /syncOpenAttr/);
    assert.match(modalSource, /data-workspace-modal-open/);
});

test('declining discard confirmation does not emit review-request dismissal', () => {
    const requestCloseStart = modalSource.indexOf('requestClose()');
    const requestCloseEnd = modalSource.indexOf('async submitWorksheetForm', requestCloseStart);
    const requestClose = modalSource.slice(requestCloseStart, requestCloseEnd);

    assert.match(requestClose, /hasUnsavedModalChanges/);
    assert.match(requestClose, /window\.confirm\('Discard unsaved changes in this form\?'\)/);
    assert.match(requestClose, /return;/);

    const confirmIndex = requestClose.indexOf("window.confirm('Discard unsaved changes in this form?')");
    const dismissIndex = requestClose.indexOf('ark-review-request-dismissed');
    const closeIndex = requestClose.indexOf('this.close({ force: true })');

    assert.ok(confirmIndex !== -1, 'dirty confirm must exist');
    assert.ok(dismissIndex !== -1, 'review-request dismissal must still exist after accept');
    assert.ok(closeIndex !== -1, 'forced close must still exist after accept');
    assert.ok(
        confirmIndex < dismissIndex,
        'confirm/decline path must run before ark-review-request-dismissed',
    );
    assert.ok(
        dismissIndex < closeIndex,
        'accepted dismissal event must fire before close',
    );
});

test('closed modal drafts are ignored by workspace dirty tracking', () => {
    assert.match(formUnsavedSource, /#workspace-modal-host\[data-workspace-modal-open="0"\]/);
    assert.match(dirtyBindingsSource, /#workspace-modal-host\[data-workspace-modal-open="0"\]/);
    assert.match(formUnsavedSource, /isWorkspaceModalOpen/);
});

test('open modal host is detected and blocks continuity remount', () => {
    const host = {
        id: 'workspace-modal-host',
        getAttribute(name) {
            return name === 'data-workspace-modal-open' ? '1' : null;
        },
        parentElement: null,
        querySelectorAll() {
            return [];
        },
    };
    const root = {
        getElementById(id) {
            return id === 'workspace-modal-host' ? host : null;
        },
        querySelectorAll() {
            return [];
        },
    };

    assert.equal(isWorkspaceModalOpen(root), true);
    assert.equal(isWorkspaceModalOpen({
        getElementById() {
            return {
                getAttribute() {
                    return '0';
                },
            };
        },
    }), false);

    const blocked = blockedPanelIds(root, ['estimate-lines', 'workspace-modal-host', 'estimate-total-panel']);

    assert.equal(blocked.has('workspace-modal-host'), true);
    assert.equal(blocked.has('estimate-lines'), false);
    assert.match(continuitySource, /isWorkspaceModalOpen\(\)/);
    assert.match(continuitySource, /blocked\.add\('workspace-modal-host'\)/);
});

test('canned job reopen resets the picker from the modal root', () => {
    const openStart = modalSource.indexOf('openTask(task, context = {}, invokeEl = null)');
    const openEnd = modalSource.indexOf('syncLineCreateForm()', openStart);
    const openTask = modalSource.slice(openStart, openEnd);

    assert.match(openTask, /this\.\$root instanceof HTMLElement/);
    assert.match(openTask, /data-workspace-modal-form="saved-work"/);
    assert.match(openTask, /resetForOpen/);
    assert.doesNotMatch(openTask, /this\.\$el\?\.querySelector/);
});

test('canned job arrow keys focus the option from the picker root', () => {
    const pickerSource = readFileSync(new URL('./ark-saved-work-picker.js', import.meta.url), 'utf8');
    const moveStart = pickerSource.indexOf('moveSelection(delta)');
    const move = pickerSource.slice(moveStart, pickerSource.indexOf('linesOf(type)', moveStart));

    assert.match(move, /this\.\$root instanceof HTMLElement/);
    assert.match(move, /data-canned-job-index/);
    assert.doesNotMatch(move, /this\.\$el\?\.querySelector/);
});
