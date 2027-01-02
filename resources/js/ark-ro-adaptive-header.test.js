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
