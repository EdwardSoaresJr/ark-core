import assert from 'node:assert/strict';
import test from 'node:test';

const store = new Map();
const document = new EventTarget();
document.readyState = 'complete';
document.body = { classList: { contains: () => false } };
document.getElementById = () => null;
document.querySelectorAll = () => [];
document.addEventListener = () => {};

const window = new EventTarget();
window.__ARK_WORKSPACE__ = {
    enabled: true,
    boot: { entityType: 'repair_order', entityId: '16' },
};
window.location = {
    pathname: '/app/repair-orders/16',
    search: '',
    href: 'http://ark-ro-financial.test/app/repair-orders/16',
};
window.scrollY = 40;
window.scrollTo = () => {};
window.setTimeout = (fn) => {
    fn();

    return 0;
};
window.clearTimeout = () => {};
window.location.replace = () => {
    throw new Error('location.replace must not restore editing_line');
};

globalThis.window = window;
globalThis.document = document;
globalThis.requestAnimationFrame = (callback) => callback();
globalThis.sessionStorage = {
    getItem: (key) => (store.has(key) ? store.get(key) : null),
    setItem: (key, value) => store.set(key, String(value)),
    removeItem: (key) => store.delete(key),
};

store.set('ark:ro-memory:16', JSON.stringify({
    version: 1,
    scrollY: 120,
    pathname: '/app/repair-orders/16',
    search: '?editing_line=76',
    editingLine: '76',
    openDetails: [],
    focusedConcernId: null,
    savedAt: Date.now(),
}));

const {
    restoreRoWorkspaceMemory,
    clearRoEditingLineMemory,
} = await import('../../resources/js/ark-ro-workspace-memory.js');

test('clean RO URL does not restore a remembered editing_line into the address bar', () => {
    assert.doesNotThrow(() => restoreRoWorkspaceMemory());
    assert.equal(window.location.search, '');

    const saved = JSON.parse(store.get('ark:ro-memory:16'));
    assert.equal(saved.editingLine, null);
});

test('clearRoEditingLineMemory drops editor memory while keeping the RO key', () => {
    store.set('ark:ro-memory:16', JSON.stringify({
        version: 1,
        scrollY: 10,
        pathname: '/app/repair-orders/16',
        search: '?editing_line=77',
        editingLine: '77',
        openDetails: ['concern-1'],
        focusedConcernId: '1',
        savedAt: Date.now(),
    }));

    clearRoEditingLineMemory();

    const saved = JSON.parse(store.get('ark:ro-memory:16'));
    assert.equal(saved.editingLine, null);
    assert.deepEqual(saved.openDetails, ['concern-1']);
    assert.equal(saved.focusedConcernId, '1');
});
