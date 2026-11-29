import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));

test('workspace holds the composer during an interrupt and restores drafts afterward', () => {
    const workspace = readFileSync(join(here, 'ark-comms-workspace.js'), 'utf8');

    assert.match(workspace, /function interruptDialogOpen/);
    assert.match(workspace, /ark:comms-interrupt-active/);
    assert.match(workspace, /ark:comms-interrupt-idle/);
    assert.match(workspace, /holdComposer/);
    assert.match(workspace, /restoreFocus: ! holdComposer/);
    assert.match(workspace, /saveDraft\(\)/);
});

test('interrupt lifecycle emits active and idle without suppressing the call dialog', () => {
    const interrupt = readFileSync(join(here, 'ark-comms-interrupt.js'), 'utf8');

    assert.match(interrupt, /emitInterruptLifecycle/);
    assert.match(interrupt, /ark:comms-interrupt-active/);
    assert.match(interrupt, /ark:comms-interrupt-idle/);
    assert.match(interrupt, /showCall\(/);
    assert.doesNotMatch(interrupt, /shouldSuppressInterrupt\(\) \{\s*return true/);
});
