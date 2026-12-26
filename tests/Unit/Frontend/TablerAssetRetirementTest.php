<?php

use Illuminate\Support\Facades\File;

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

test('staff behavior CSS is not a renamed copy of the legacy stylesheet', function () {
    $staff = file_get_contents(resource_path('css/staff-behavior.css'));
    $legacy = file_get_contents(resource_path('css/app.css'));

    expect(substr_count($staff, "\n"))->toBeLessThan(substr_count($legacy, "\n"))
        ->and($staff)->not->toContain('.ops-left-rail')
        ->and($staff)->not->toContain('.customer-header')
        ->and($staff)->not->toContain('.customer-shell')
        ->and($staff)->not->toContain('.public-surface')
        ->and($staff)->not->toContain('.ops-shop-display')
        ->and($staff)->not->toContain('.ops-learn-print')
        ->and($staff)->not->toContain('.ops-page-link')
        ->and($staff)->not->toContain('.ops-btn')
        ->and($staff)->not->toContain('.ops-chip')
        ->and($staff)->not->toContain('.ops-topbar-user-menu')
        ->and($staff)->not->toContain('text-transform: uppercase')
        ->and($staff)->toContain('.ops-estimate-layout')
        ->and($staff)->toContain('.ops-review-rail--pinned')
        ->and($staff)->toContain('--ops-estimate-rail-width');
});

test('staff behavior selectors still have a staff, script, or document-chrome consumer', function () {
    $css = file_get_contents(resource_path('css/staff-behavior.css'));
    preg_match_all('/(?<![\w-])\.(-?[_a-zA-Z][_a-zA-Z0-9-]*)/', $css, $matches);
    $selectors = array_values(array_unique($matches[1]));

    $corpus = '';
    foreach (File::allFiles(resource_path('views')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $relative = str_replace('\\', '/', $file->getRelativePathname());
        if (preg_match('#^(portal|guest|auth|cloud|website|public|partials/customer|components/customer|components/cloud|operations/display|operations/documents)/#', $relative)
            || in_array($relative, [
                'welcome.blade.php',
                'layouts/guest.blade.php',
                'layouts/learn-print.blade.php',
                'operations/learn/print.blade.php',
                'operations/learn/partials/article-block.blade.php',
                'operations/scoreboard/wall.blade.php',
                'operations/repair-orders/customer-display.blade.php',
                'operations/repair-orders/partials/operational-identity-band-document.blade.php',
                'operations/repair-orders/partials/repair-order-identity-customer-inline.blade.php',
                'operations/repair-orders/partials/repair-order-identity-vehicle-inline.blade.php',
                'components/layouts/operations-display.blade.php',
                'components/layouts/operations-customer-display.blade.php',
                'components/layouts/operations-scoreboard-wall.blade.php',
                'partials/public-notice.blade.php',
            ], true)
        ) {
            continue;
        }
        $corpus .= File::get($file->getPathname())."\n";
    }
    foreach (File::allFiles(resource_path('js')) as $file) {
        if (in_array($file->getExtension(), ['js', 'mjs'], true)) {
            $corpus .= File::get($file->getPathname())."\n";
        }
    }
    foreach (File::allFiles(app_path()) as $file) {
        if ($file->getExtension() === 'php') {
            $corpus .= File::get($file->getPathname())."\n";
        }
    }
    $corpus .= File::get(resource_path('views/operations/repair-orders/partials/repair-order-concern-disposition-decision.blade.php'));

    $unused = [];
    foreach ($selectors as $selector) {
        if (in_array($selector, ['dark', 'hidden', 'show', 'active', 'loading', 'd-none'], true)) {
            continue;
        }
        if (str_contains($corpus, $selector)) {
            continue;
        }

        $stem = str_contains($selector, '--') ? strstr($selector, '--', true) : null;
        if (is_string($stem) && $stem !== '' && str_contains($corpus, $stem.'--')) {
            continue;
        }

        $unused[] = $selector;
    }

    expect($unused)->toBe([]);
});

test('reachable staff views use Tabler presentation instead of retired page-link and chip classes', function () {
    $forbidden = ['ops-page-link', 'ops-btn', 'ops-chip', 'ops-left-rail', 'ops-topbar-user-menu', 'ark-legacy'];
    $allowedDocumentViews = [
        'operations/repair-orders/partials/operational-identity-band-document.blade.php',
        'operations/repair-orders/partials/repair-order-identity-customer-inline.blade.php',
        'operations/repair-orders/partials/repair-order-identity-vehicle-inline.blade.php',
    ];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $relative = str_replace('\\', '/', $file->getRelativePathname());
        if (in_array($relative, $allowedDocumentViews, true)
            || preg_match('#^(portal|guest|auth|cloud|website|public|partials/customer|components/customer|operations/display|operations/documents)/#', $relative)
            || str_starts_with($relative, 'layouts/learn-print')
            || $relative === 'operations/learn/print.blade.php'
        ) {
            continue;
        }

        $contents = File::get($file->getPathname());
        foreach ($forbidden as $token) {
            expect($contents)->not->toContain($token);
        }
    }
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
