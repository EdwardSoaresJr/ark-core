<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('shop board canonical route is /app/shop-board and keeps operations.index name', function (): void {
    expect(route('operations.index', absolute: false))->toBe('/app/shop-board');

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get('/app/shop-board')
        ->assertOk()
        ->assertSee('Shop Board', false);
});

test('legacy /app redirects to shop board and preserves query parameters', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $response = $this->actingAs($advisor)
        ->get('/app?view=list&lane=waiting_approval');

    $response->assertRedirect();
    $location = parse_url($response->headers->get('Location'), PHP_URL_PATH);
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($location)->toBe('/app/shop-board')
        ->and($query)->toMatchArray([
            'view' => 'list',
            'lane' => 'waiting_approval',
        ]);
});

test('legacy /app sends a technician to the production board', function (): void {
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get('/app?view=list')
        ->assertRedirect('/app/workboard?view=list');
});

test('dashboard canonical route is /app/dashboard and legacy /dashboard uses staff front door landing', function (): void {
    expect(route('operations.dashboard', absolute: false))->toBe('/app/dashboard');

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get('/dashboard?tab=overview')
        ->assertRedirect(route('operations.today').'?tab=overview');

    $this->actingAs($advisor)
        ->get('/app/dashboard')
        ->assertOk();
});

test('staff navigation labels shop board and keeps dashboard distinct', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $html = $this->actingAs($advisor)
        ->get(route('operations.index'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Shop Board')
        ->toContain('Dashboard')
        ->not->toContain('>Shop Queue<')
        ->and(route('operations.index'))->toContain('/app/shop-board')
        ->and(route('operations.dashboard'))->toContain('/app/dashboard');
});
