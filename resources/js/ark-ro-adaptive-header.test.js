import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(new URL('./ark-ro-adaptive-header.js', import.meta.url), 'utf8');

test('desktop header starts semi-expanded and expands only after deliberate interaction', () => {
    assert.match(source, /this\.expanded = false;/);
    assert.match(source, /this\.pinnedExpanded = false;/);
    assert.match(source, /if \(this\.compact && ! this\.pinnedExpanded\)/);
    assert.match(source, /this\.pinnedExpanded = this\.expanded;/);
    assert.doesNotMatch(source, /localStorage/);
    assert.doesNotMatch(source, /stored === null \? true/);
    assert.match(source, /this\.\$root/);
    assert.match(source, /root\.dataset\.roHeaderSection = this\.section/);
});

test('the scrolled desktop header collapses only after its resting space has left the viewport', async () => {
    const { arkRoAdaptiveHeader } = await import('./ark-ro-adaptive-header.js');
    const header = arkRoAdaptiveHeader();
    header.rest = { height: 103, gap: 8, lead: 8 };
    globalThis.window = { scrollY: 72 };
    assert.equal(header.wantsSingleRow(), false);
    globalThis.window.scrollY = 73;
    assert.equal(header.wantsSingleRow(), true);
    globalThis.window.scrollY = 0;
    assert.equal(header.wantsSingleRow(), false);
    delete globalThis.window;
    assert.doesNotMatch(source, /new Event\('resize'\)/);
});
