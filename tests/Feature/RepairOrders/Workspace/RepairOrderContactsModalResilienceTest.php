<?php

require_once __DIR__.'/WorkspaceFixtures.php';

use App\Ark\Operations\Directory\RepairOrderContactOverride;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($this->advisor);
});

test('manage contacts modal loads even when a legacy override purpose is invalid', function () {
    $ro = workspaceRepairOrder();

    // Corrupt row: purpose string that is not a RoutingPurpose backing value (staging Gate D probe).
    RepairOrderContactOverride::query()->insert([
        'repair_order_id' => $ro->id,
        'purpose' => 'updates',
        'person_id' => null,
        'organization_id' => null,
        'endpoint_id' => null,
        'set_by_user_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->get(route('operations.repair-orders.contacts-modal', $ro))
        ->assertOk()
        ->assertSee('Recipients for this repair order only', false)
        ->assertDontSee('Server Error', false);
});
