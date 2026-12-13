import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const memorySource = readFileSync(new URL('./ark-ro-workspace-memory.js', import.meta.url), 'utf8');
const modalSource = readFileSync(new URL('./ark-workspace-modal.js', import.meta.url), 'utf8');
const continuitySource = readFileSync(new URL('./ark-worksheet-continuity.js', import.meta.url), 'utf8');

test('RO workspace memory never re-injects editing_line onto a clean URL', () => {
    assert.doesNotMatch(memorySource, /location\.replace\(next\)/);
    assert.match(memorySource, /Never re-inject it from/);
    assert.match(memorySource, /! currentEditingLine && rememberedEditingLine/);
    assert.match(memorySource, /memory\.editingLine = null/);
});

test('scroll restore prefers the explicit URL editing_line only', () => {
    assert.match(memorySource, /if \(currentEditingLine\)/);
    assert.doesNotMatch(
        memorySource,
        /if \(rememberedEditingLine\) \{\s*anchor = document\.getElementById\(`line-\$\{rememberedEditingLine\}`\)/,
    );
});

test('clearRoEditingLineMemory is exported for Cancel and Save paths', () => {
    assert.match(memorySource, /export function clearRoEditingLineMemory/);
    assert.match(memorySource, /clearEditingLine: clearRoEditingLineMemory/);
    assert.match(modalSource, /clearEditingLine/);
    assert.match(modalSource, /clearLineEditQueryParam/);
    assert.match(continuitySource, /clearEditingLine/);
});

test('modal close clears editing_line for edit-line tasks only after accepted close', () => {
    assert.match(modalSource, /wasEditLine = this\.task === 'edit-line'/);
    assert.match(modalSource, /clearLineEditQueryParam/);
    assert.match(modalSource, /requestClose\(\) \{[\s\S]*hasUnsavedModalChanges\(\)[\s\S]*return;/);
});
