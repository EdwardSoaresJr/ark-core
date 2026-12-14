import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');

test('vendor selector reuses ops-fin-dropdown chrome', () => {
    const blade = readFileSync(
        join(root, 'resources/views/operations/repair-orders/partials/repair-order-vendor-selector.blade.php'),
        'utf8',
    );
    assert.match(blade, /ops-fin-dropdown__trigger/);
    assert.match(blade, /Add New Vendor/);
    assert.match(blade, /arkVendorSelector/);
    assert.match(blade, /onEscape/);
    assert.match(blade, /@click\.outside/);
});

test('part and sublet editors include vendor selector', () => {
    const part = readFileSync(
        join(root, 'resources/views/operations/repair-orders/partials/repair-order-part-line-entry.blade.php'),
        'utf8',
    );
    const sublet = readFileSync(
        join(root, 'resources/views/operations/repair-orders/partials/repair-order-sublet-line-edit.blade.php'),
        'utf8',
    );
    assert.match(part, /repair-order-vendor-selector/);
    assert.match(sublet, /repair-order-vendor-selector/);
});

test('settings nav lists Vendors', () => {
    const nav = readFileSync(
        join(root, 'resources/views/operations/settings/partials/section-nav.blade.php'),
        'utf8',
    );
    assert.match(nav, /Vendors/);
    assert.match(nav, /operations\.settings\.vendors\.index/);
});
