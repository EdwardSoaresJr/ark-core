import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const controlsBlade = readFileSync(
    new URL('../views/operations/repair-orders/partials/repair-order-line-financial-controls.blade.php', import.meta.url),
    'utf8',
);
const controlsScript = readFileSync(
    new URL('../views/operations/repair-orders/partials/ark-line-financial-controls-script.blade.php', import.meta.url),
    'utf8',
);
const modalSource = readFileSync(new URL('./ark-workspace-modal.js', import.meta.url), 'utf8');
const tablerCss = readFileSync(new URL('../css/tabler.css', import.meta.url), 'utf8');
const laborEdit = readFileSync(
    new URL('../views/operations/repair-orders/partials/repair-order-labor-line-edit.blade.php', import.meta.url),
    'utf8',
);

test('sales tax and shop fee share one listbox component', () => {
    assert.match(controlsBlade, /ops-fin-dropdown__trigger/g);
    const triggers = controlsBlade.match(/ops-fin-dropdown__trigger/g) || [];
    assert.equal(triggers.length, 2, 'tax and fee must both use the shared trigger');

    assert.doesNotMatch(controlsBlade, /<select[\s\S]*shop_fee/);
    assert.doesNotMatch(controlsBlade, /role="combobox"/);
    assert.match(controlsBlade, /toggleMenu\('tax'\)/);
    assert.match(controlsBlade, /toggleMenu\('fee'\)/);
    assert.match(controlsScript, /openMenu/);
    assert.match(controlsScript, /taxSearchEnabled\(\)/);
});

test('financial menus dismiss without changing values and close each other', () => {
    assert.match(controlsScript, /toggleMenu\(which\)/);
    assert.match(controlsScript, /if \(this\.openMenu === which\)/);
    assert.match(controlsScript, /closeMenus\(\)/);
    assert.match(controlsScript, /addEventListener\('keydown', this\.onEscapeCapture, true\)/);
    assert.match(controlsScript, /addEventListener\('pointerdown', this\.onDocPointerDown, true\)/);
    assert.match(controlsScript, /stopImmediatePropagation/);
    assert.match(controlsBlade, /fieldPrefix \+ '_shop_fee_mode'/);
    assert.match(controlsBlade, /:value="feeValue"/);
});

test('workspace modal Escape closes innermost financial menu first', () => {
    const onEscapeStart = modalSource.indexOf('onEscape()');
    const onEscapeEnd = modalSource.indexOf('onBackdrop()', onEscapeStart);
    const onEscape = modalSource.slice(onEscapeStart, onEscapeEnd);

    assert.match(onEscape, /data-fin-menu-open/);
    assert.match(onEscape, /closeMenus/);
    assert.match(onEscape, /requestClose/);
    assert.ok(
        onEscape.indexOf('closeMenus') < onEscape.indexOf('requestClose'),
        'financial close must run before modal requestClose',
    );
});

test('shared dropdown chrome is theme-aware and labor edit includes controls', () => {
    assert.match(tablerCss, /\.ops-fin-dropdown__trigger/);
    assert.match(tablerCss, /\[data-bs-theme='dark'\] \.ops-fin-dropdown__trigger/);
    assert.match(tablerCss, /Keep triggers above sibling menus/);
    assert.match(laborEdit, /repair-order-line-financial-controls/);
});
