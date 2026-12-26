import assert from 'node:assert/strict';
import test from 'node:test';
import postcss from 'postcss';
import scopeDocumentSurface from './postcss-scope-document-surface.js';

async function transform(css, from = 'resources/css/document.css') {
    const result = await postcss([
        scopeDocumentSurface({ entry: 'resources/css/document.css' }),
    ]).process(css, { from });

    return result.css;
}

test('prefixes utility selectors with the document surface', async () => {
    const css = await transform('.bg-white { background: white; }');
    assert.match(css, /\[data-document-surface\] \.bg-white/);
});

test('rewrites html and body preflight onto the document surface', async () => {
    const css = await transform('html, body { color: black; }');
    assert.match(css, /\[data-document-surface\]/);
    assert.doesNotMatch(css, /(^|})\s*html\s*,/);
});

test('keeps class suffixes when rewriting html.dark selectors', async () => {
    const css = await transform('html.dark .ops-workspace-modal__backdrop, .dark .ops-workspace-modal__backdrop { background: black; }');
    assert.match(css, /\[data-document-surface\]\.dark \.ops-workspace-modal__backdrop/);
    assert.match(css, /\[data-document-surface\] \.dark \.ops-workspace-modal__backdrop/);
    assert.doesNotMatch(css, /backdrop\*/);
});

test('scopes universal preflight selectors under the document surface', async () => {
    const css = await transform('*, ::before, ::after { box-sizing: border-box; }');
    assert.match(css, /\[data-document-surface\] \*/);
    assert.match(css, /\[data-document-surface\] ::before/);
});

test('leaves unrelated stylesheets alone', async () => {
    const css = await transform('.btn { color: red; }', 'resources/css/tabler.css');
    assert.equal(css, '.btn { color: red; }');
});
