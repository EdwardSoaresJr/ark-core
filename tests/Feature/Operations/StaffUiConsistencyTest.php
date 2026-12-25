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
    $legacyViews = [
        'operations/intake/index.blade.php',
        'operations/conversations/reply.blade.php',
        'operations/communications/workspace/attention.blade.php',
        'operations/communications/workboard.blade.php',
        'operations/briefing.blade.php',
    ];

    $files = File::allFiles(resource_path('views'));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = str_replace(resource_path('views').'/', '', $file->getPathname());
        $contents = File::get($file->getPathname());

        if (! preg_match('/<x-operations\.app[\s>]/', $contents)) {
            continue;
        }

        if (in_array($relative, $legacyViews, true)) {
            expect($contents)->not->toContain('ui="tabler"');

            continue;
        }

        if ($relative === 'operations/index.blade.php') {
            expect($contents)->toContain(":ui=\"\$isAdvisorTriage ? 'legacy' : 'tabler'\"");

            continue;
        }

        expect($contents)->toContain('ui="tabler"');
    }
});

test('staff interface labels are not forced to Title Case with CSS', function (): void {
    $css = File::get(resource_path('css/tabler.css')).File::get(resource_path('css/app.css'));

    expect($css)->not->toContain('text-transform: capitalize')
        ->and($css)->not->toContain('text-transform:capitalize');
});
