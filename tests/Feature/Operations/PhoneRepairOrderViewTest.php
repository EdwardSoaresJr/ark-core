<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
});

test('the phone repair order keeps existing worksheet records and job actions', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-ro-phone-jobs')
        ->toContain('data-ro-phone-inspection')
        ->toContain('data-ro-phone-approved-subtotal')
        ->toContain('View job')
        ->toContain('Mileage not recorded')
        ->toContain('Bay not recorded')
        ->toContain('Approved subtotal')
        ->toContain('View totals')
        ->toContain('data-ro-phone-labor')
        ->toContain('data-ro-phone-parts')
        ->toContain('Labor ·')
        ->toContain('Parts ·')
        ->toContain('data-ro-phone-inspection-counts')
        ->toContain('data-ro-phone-inspection-status')
        ->toContain('data-ro-phone-job-meta')
        ->toContain('Unassigned')
        ->toContain('checked')
        ->toContain('remaining')
        ->toContain('attention')
        ->toContain('Inspection')
        ->toContain('Repair verification')
        ->toContain($concern->summary)
        ->toContain('data-identity-band')
        ->toContain('id="worksheet-concerns"')
        ->toContain('Repair order #'.$repairOrder->repair_order_id)
        ->toContain('RO #'.$repairOrder->repair_order_id)
        ->toContain('data-ro-open-release')
        ->toContain('Vehicle release')
        ->toContain('Communications')
        ->toContain('data-workspace-tab="comms"')
        ->toContain('History')
        ->toContain('data-workspace-tab="history"');
});
