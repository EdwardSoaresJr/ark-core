<?php

use App\Ark\Operations\Directory\Acceptance\Seed337WorkspaceAcceptance;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));
});

test('337 acceptance seed is idempotent and creates marked scenarios', function () {
    $first = app(Seed337WorkspaceAcceptance::class)->handle(auth()->user());
    $second = app(Seed337WorkspaceAcceptance::class)->handle(auth()->user());

    expect($first['scenarios'])->toHaveKeys(['A', 'B', 'C', 'D', 'E'])
        ->and($second['scenarios']['A']['urls'])->toEqual($first['scenarios']['A']['urls']);

    $engineRos = RepairOrder::query()->where('concern_summary', 'like', '337-ACC-A%')->count();
    expect($engineRos)->toBeGreaterThanOrEqual(2);

    $this->artisan('ark:acceptance:seed-337-workspace')->assertSuccessful();
});
