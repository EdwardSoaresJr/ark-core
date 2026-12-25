<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('authenticated ARKademy pages opt into the Tabler staff shell', function (string $route, array $params): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($admin)
        ->followingRedirects()
        ->get(route($route, $params))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertDontSee('class="ops-learn"', false)
        ->assertDontSee('ops-rail-nav', false);
})->with([
    'index' => ['operations.learn.index', []],
    'article' => ['operations.learn.show', ['role' => 'admin', 'article' => 'parts-pricing']],
    'team progress' => ['operations.learn.team-progress', []],
    'print selection' => ['operations.learn.print', []],
]);

test('Pricing Guide opens the requested article before unrelated training queues', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $html = $this->actingAs($admin)
        ->get(route('operations.learn.show', ['role' => 'admin', 'article' => 'parts-pricing']))
        ->assertOk()
        ->assertSee('Parts Pricing')
        ->assertSee('How a Shop Prices Parts')
        ->getContent();

    $article = strpos($html, 'data-learn-article');
    $nav = strpos($html, 'data-learn-nav');
    $nextWave = strpos($html, 'data-learn-next-wave');

    expect($article)->not->toBeFalse()
        ->and($nav)->not->toBeFalse()
        ->and($article)->toBeLessThan($nav);

    if ($nextWave !== false) {
        expect($article)->toBeLessThan($nextWave);
    }
});

test('reachable staff app views declare the Tabler shell', function (): void {
    $files = File::allFiles(resource_path('views'));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $contents = File::get($file->getPathname());

        if (! preg_match('/<x-operations\.app[\s>]/', $contents)) {
            continue;
        }

        expect($contents)->toContain('ui="tabler"');
    }
});

test('authenticated staff pages load the Tabler staff bundle and never the legacy stylesheet', function (): void {
    $shell = File::get(resource_path('views/components/operations/app.blade.php'));
    $tablet = File::get(resource_path('views/components/layouts/inspection-tablet.blade.php'));

    expect($shell)
        ->toContain('resources/css/staff-behavior.css')
        ->toContain('resources/css/tabler.css')
        ->not->toContain('resources/css/app.css')
        ->not->toContain('ops-left-rail')
        ->not->toContain('ark-legacy');

    expect($tablet)
        ->toContain('resources/css/staff-behavior.css')
        ->not->toContain('resources/css/app.css');
});

test('retired legacy staff views stay deleted', function (): void {
    foreach ([
        'operations/intake/index.blade.php',
        'operations/conversations/reply.blade.php',
        'operations/communications/workspace/attention.blade.php',
        'operations/communications/workboard.blade.php',
        'operations/briefing.blade.php',
        'components/operations/worksheet-island.blade.php',
        'components/operations/rail-icon.blade.php',
        'operations/appointments/partials/week-schedule-list.blade.php',
        'operations/appointments/partials/capacity-bar.blade.php',
        'operations/repair-orders/partials/workspace-strip.blade.php',
        'operations/vehicles/partials/workspace-vehicle-fields.blade.php',
        'components/ark-command-bar.blade.php',
        'components/ark-queue-row.blade.php',
        'components/ark-financial-rail.blade.php',
        'components/operations/user-menu.blade.php',
        'operations/workboard/partials/home-cockpit-strip.blade.php',
        'operations/workboard/partials/home-hot-queue.blade.php',
        'operations/workboard/partials/home-column.blade.php',
        'operations/workboard/partials/home-card.blade.php',
        'components/operations/line-item/status-chip.blade.php',
        'components/operations/line-item/supplier-chip.blade.php',
        'components/operations/line-item/part-flag-chip.blade.php',
    ] as $relative) {
        expect(file_exists(resource_path('views/'.$relative)))->toBeFalse();
    }
});

test('staff views do not reintroduce ark-legacy islands', function (): void {
    $files = File::allFiles(resource_path('views'));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        expect(File::get($file->getPathname()))->not->toContain('ark-legacy');
    }
});

test('staff interface labels are not forced to Title Case with CSS', function (): void {
    $css = File::get(resource_path('css/tabler.css')).File::get(resource_path('css/staff-behavior.css'));

    expect($css)->not->toContain('text-transform: capitalize')
        ->and($css)->not->toContain('text-transform:capitalize');
});
