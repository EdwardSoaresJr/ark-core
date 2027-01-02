<?php

use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\Inspections\InspectionItem;
use App\Ark\Operations\Inspections\InspectionTemplate;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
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
        ->toContain('<strong>Labor</strong> ·')
        ->toContain('<strong>Parts</strong> ·')
        ->not->toContain('data-ro-phone-inspection-counts')
        ->toContain('Inspection not started')
        ->toContain('data-ro-phone-customer')
        ->toContain('data-ro-phone-message')
        ->toContain('data-ro-phone-vehicle')
        ->toContain('data-ro-phone-people')
        ->toContain('data-ro-tabs-more')
        ->toContain('data-ro-phone-inspection-status')
        ->toContain('data-ro-phone-job-meta')
        ->toContain('Unassigned')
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

test('the phone repair order summarizes recorded inspection results and folds extra job actions', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);
    $concern->forceFill(['disposition' => RepairOrderConcernDisposition::Approved])->save();
    $inspection = Inspection::query()->create(['repair_order_id' => $repairOrder->id, 'inspection_template_id' => InspectionTemplate::query()->create(['name' => 'Multi-point'])->id]);
    foreach (['Wipers' => 'pass', 'Horn' => 'pass', 'Tires' => 'monitor', 'Front brake pads' => 'fail'] as $label => $state) {
        InspectionItem::query()->create([
            'inspection_id' => $inspection->id, 'category' => 'brakes', 'label' => $label, 'observed_state' => $state, 'position' => 1,
            'repair_order_concern_id' => $state === 'fail' ? $concern->id : null,
        ]);
    }

    $html = $this->actingAs($advisor)->get(route('operations.repair-orders.show', $repairOrder))->assertOk()->getContent();

    expect($html)
        ->toContain('data-ro-phone-inspection-counts')
        ->toContain('2 passed')
        ->toContain('1 monitor')
        ->toContain('1 attention')
        ->toContain('data-ro-phone-finding')
        ->toContain('Linked to '.$concern->summary)
        ->toContain('data-ro-phone-job-menu')
        ->toContain('Start job')
        ->toContain('Work approved');

    $job = $this->actingAs($advisor)->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))->assertOk()->getContent();
    $focus = substr($job, strpos($job, 'data-job-focus'), strpos($job, 'data-job-more-toggle') - strpos($job, 'data-job-focus'));

    expect($focus)
        ->toContain('ark-tone--success')
        ->toContain('Job total')
        ->not->toContain('Approved subtotal')
        ->toContain('Front brake pads')
        ->not->toContain('Tires');
});
