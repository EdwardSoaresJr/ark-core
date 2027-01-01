import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(new URL('./ark-job-board-layout.js', import.meta.url), 'utf8');
const css = readFileSync(new URL('../css/tabler.css', import.meta.url), 'utf8');

test('mobile Kanban column select syncs a single active lane instead of only scrolling', () => {
    assert.match(source, /data-job-board-kanban-column-select/);
    assert.match(source, /is-kanban-column-active/);
    assert.match(source, /data-job-board-kanban-active-column/);
    assert.match(source, /max-width:\s*767\.98px/);
    assert.match(source, /setAttribute\('inert'/);
    assert.match(source, /mobileColumnMq\.matches/);
    assert.match(source, /scrollIntoView/);
    assert.match(source, /data-phone-board/);
    assert.match(source, /data-job-board-phone-filter/);
});

test('mobile Cards CSS shows stacked All groups and one focused stage', () => {
    assert.match(css, /\.ark-job-board-kanban-column\.is-kanban-column-active/);
    assert.match(css, /Re-assert mobile single-lane after container/);
    assert.match(
        css,
        /\.ark-job-board-kanban-column\s*\{[^}]*display:\s*none;[^}]*width:\s*100%;[^}]*max-width:\s*100%/s,
    );
    assert.match(
        css,
        /\.ark-job-board-kanban-column\.is-kanban-column-active\s*\{[^}]*display:\s*flex/s,
    );
    assert.match(
        css,
        /\.ark-job-board-kanban-scroller\s*\{[^}]*overflow-x:\s*clip/s,
    );
    assert.match(
        css,
        /@media \(max-width:\s*767\.98px\)\s*\{[\s\S]*?\.ark-job-board-kanban-column-head\s*\{[^}]*position:\s*static/s,
    );
    assert.match(css, /@media \(max-width:\s*700px\)\s*\{[\s\S]*?\[data-job-board-chrome\]/);
    assert.match(css, /@media \(max-width:\s*700px\)\s*\{[\s\S]*?\[data-job-board\]\s*\{[^}]*gap:\s*0\.15rem/s);
    assert.match(css, /ark-job-board-status-tabs/);
    assert.match(css, /ark-job-board-filter-drawer/);
    assert.match(css, /data-phone-board="all"/);
    assert.match(css, /ark-job-board-phone-card/);
    assert.match(css, /ark-job-board-phone-group__count/);
    assert.match(css, /aria-expanded="false"/);
    assert.match(source, /data-job-board-status-tab/);
    assert.match(source, /data-job-board-filter-toggle/);
});
