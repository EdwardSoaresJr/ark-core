<?php

use App\Ark\Operations\Diagnostics\QueryCompositionFixtures;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
});

test('opening a repair order reuses settlement catalog and messaging reads', function () {
    $repairOrder = QueryCompositionFixtures::representativeRepairOrder();
    $this->actingAs(actingAsLearnCurrentAdvisor());

    $this->get(route('operations.repair-orders.show', $repairOrder))->assertOk();

    $measured = measureQueries(function () use ($repairOrder) {
        return $this->get(route('operations.repair-orders.show', $repairOrder))
            ->assertOk()
            ->assertSee('+ Add Work', false)
            ->assertSee('id="estimate-lines"', false)
            ->assertSee('id="workspace-modal-host"', false)
            ->assertSee('Customer View', false);
    });

    // Includes one read each of labor_policies, operation_classes and operations for the labor rates the editors show.
    // Pricing-context reads (labor/commercial/tax profiles) add a couple queries on this pin.
    // Core #337 workspace header adds service-history counts + visit participants (contacts modal is lazy).
    // Measured 94 on main tip 729c8cab; keep headroom so unrelated catalog/messaging reads do not flake the gate.
    expect($measured['count'])->toBeLessThanOrEqual(100);
});
