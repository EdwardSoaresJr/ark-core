import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(new URL('./ark-ro-job-sections.js', import.meta.url), 'utf8');

test('job section memory stays temporary and does not write employee defaults', () => {
    assert.match(source, /ark:ro-job-sections:/);
    assert.match(source, /sessionStorage/);
    assert.doesNotMatch(source, /localStorage/);
    assert.match(source, /revealJobSection/);
    assert.match(source, /revealInvalidJobSections/);
});
