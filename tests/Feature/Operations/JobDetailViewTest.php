<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
});

test('job detail keeps existing controls and opens a focused complete view', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-job-focus')
        ->toContain('Job details')
        ->toContain('Labor')
        ->toContain('Parts')
        ->toContain('Linked inspection')
        ->toContain('Technician notes')
        ->toContain('data-job-phone-notes')
        ->toContain('data-job-note-add')
        ->toContain('data-job-phone-visit')
        ->toContain('Bay not recorded')
        ->toContain('Due not recorded')
        ->toContain('Job subtotal')
        ->toContain('data-job-phone-progress')
        ->toContain('data-job-dictate')
        ->toContain('data-job-note-open')
        ->toContain('data-ro-dock-merged')
        ->toContain('data-job-dock-complete')
        ->toContain('data-ro-footer-more-extra')
        ->toContain('data-job-labor')
        ->toContain('data-job-parts')
        ->toContain('data-job-complete-form')
        ->toContain('Complete job');

    $completeHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'complete' => 1]))
        ->assertOk()
        ->getContent();

    expect($completeHtml)
        ->toContain('data-job-complete-view')
        ->not->toContain('data-ro-dock-merged')
        ->toContain('Complete job')
        ->toContain('Work performed')
        ->toContain('After-repair photos')
        ->toContain('Add photo')
        ->toContain('data-job-complete-footer')
        ->toContain('Verification')
        ->toContain('data-job-complete-visit')
        ->toContain('Bay not recorded')
        ->toContain('Wheel torque not recorded')
        ->toContain('Brake pedal not recorded')
        ->toContain('Road test not recorded')
        ->toContain('will stay open')
        ->toContain('Confirm completion')
        ->toContain('data-job-complete-form')
        ->toContain('Add recommendation')
        ->toContain('/recommendations')
        ->toContain('will stay open');
});
