<?php

use App\Ark\Operations\Inspections\DefaultInspectionTemplateCatalog;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    DefaultInspectionTemplateCatalog::rebuildStandardCornerInspectionV1();
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

test('the inspection page shows the digital inspection workflow without dropping the section walk', function (): void {
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $repairOrder = productionDisciplineRepairOrder($technician);

    $html = $this->actingAs($technician)
        ->get(route('operations.repair-orders.inspection.show', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-inspection-workflow')
        ->toContain('Inspection')
        ->toContain('data-inspection-workflow-vehicle')
        ->toContain('2014 Subaru Outback')
        ->toContain('Discipline Customer')
        ->toContain('data-inspection-workflow-bay')
        ->toContain('Bay not recorded')
        ->toContain('data-inspection-back')
        ->toContain('RO #'.$repairOrder->repair_order_id)
        ->toContain('Mileage not recorded')
        ->toContain('data-inspection-list-filter')
        ->toContain('data-inspection-filter="all"')
        ->toContain('data-inspection-filter="remaining"')
        ->toContain('data-inspection-dock')
        ->toContain('data-inspection-continue')
        ->toContain('data-inspection-view-all')
        ->toContain('data-inspection-review')
        ->toContain('Review inspection')
        ->toContain('Passed')
        ->toContain('Monitor')
        ->toContain('Attention')
        ->toContain('Flagged findings')
        ->toContain('data-inspection-sections')
        ->toContain('Section Walk')
        ->toContain('Other Findings')
        ->toContain('LF Tire')
        ->toContain('Good')
        ->toContain('Needs Attention')
        ->toContain('Add Finding');
});

test('the inspection page shows the assigned bay when the appointment relation was not preloaded', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = productionDisciplineRepairOrder();
    $bay = \App\Ark\Operations\Workstations\Workstation::query()->create([
        'shop_settings_id' => \App\Ark\Operations\Settings\ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    \App\Ark\Operations\Appointments\Appointment::query()->create([
        'customer_id' => $repairOrder->customer_id,
        'repair_order_id' => $repairOrder->id,
        'created_by_user_id' => $advisor->id,
        'workstation_id' => $bay->id,
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
        'concern' => 'Inspection bay',
        'status' => \App\Ark\Operations\Appointments\AppointmentStatus::Arrived,
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.inspection.show', $repairOrder))
        ->assertOk()
        ->assertSee('Bay 1', false)
        ->assertDontSee('Bay not recorded', false);
});

test('inspection sharing still uses the existing publication guard', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = productionDisciplineRepairOrder();

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.inspection-portal-link', $repairOrder))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Record at least one inspection finding before sharing.');
});
