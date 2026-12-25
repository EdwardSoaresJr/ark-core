<?php

test('staff app.js no longer imports Preline', function () {
    $appJs = file_get_contents(resource_path('js/app.js'));

    expect($appJs)->not->toContain("import('preline')")
        ->and($appJs)->not->toMatch("/import\\(['\"]preline['\"]\\)/")
        ->and($appJs)->toContain('TABLER_LEGACY_ASSET_RETIREMENT');
});

test('tailwind content scan does not include Preline sources', function () {
    $config = file_get_contents(base_path('tailwind.config.js'));

    expect($config)->not->toContain("node_modules/preline/dist")
        ->and($config)->toContain('TABLER_LEGACY_ASSET_RETIREMENT');
});

test('unused Preline disclosure component is removed', function () {
    expect(file_exists(resource_path('views/components/ark-disclosure.blade.php')))->toBeFalse();
});

test('Preline is uninstalled and staff pages do not restore the legacy stylesheet', function () {
    $package = file_get_contents(base_path('package.json'));
    $shell = file_get_contents(resource_path('views/components/operations/app.blade.php'));

    expect($package)->not->toContain('"preline"')
        ->and($shell)->toContain('resources/css/staff-behavior.css')
        ->and($shell)->not->toContain('resources/css/app.css')
        ->and(file_exists(resource_path('css/postcss-exclude-legacy-islands.js')))->toBeFalse()
        ->and(file_exists(resource_path('css/staff-behavior.css')))->toBeTrue()
        ->and(file_exists(resource_path('css/document.css')))->toBeTrue();
});

test('staff behavior CSS does not ship Tailwind utilities or preflight', function () {
    $css = file_get_contents(resource_path('css/staff-behavior.css'));

    expect($css)->not->toContain('@tailwind base')
        ->and($css)->not->toContain('@tailwind utilities')
        ->and($css)->not->toMatch('/^@layer /m')
        ->and($css)->toContain('TABLER_LEGACY_ASSET_RETIREMENT');
});

test('conversation queue rows keep behavior hooks and use Tabler controls', function () {
    $row = file_get_contents(resource_path('views/components/operations/queue-row.blade.php'));
    $procurement = file_get_contents(resource_path('views/operations/repair-orders/partials/repair-order-part-procurement-actions.blade.php'));

    expect($row)
        ->toContain('list-group-item')
        ->toContain('ops-queue-row')
        ->toContain('btn btn-sm')
        ->toContain('badge ')
        ->and($procurement)
        ->toContain('form-select form-select-sm')
        ->not->toContain('ops-chip');
});
