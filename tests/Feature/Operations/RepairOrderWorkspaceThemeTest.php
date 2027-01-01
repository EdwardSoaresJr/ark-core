<?php

use App\Ark\Operations\Commitments\CommitmentStatus;
use App\Ark\Operations\Commitments\CommitmentType;
use App\Ark\Operations\Commitments\OperationalCommitment;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

test('the repair order workspace keeps customer, vehicle, due time, and assignment visible', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $repairOrder->forceFill(['visit_reason' => 'Squeak from front brakes when slowing down.'])->save();

    OperationalCommitment::query()->create([
        'repair_order_id' => $repairOrder->id,
        'owner_user_id' => $advisor->id,
        'created_by' => $advisor->id,
        'type' => CommitmentType::cases()[0],
        'status' => CommitmentStatus::Open,
        'reason' => 'Customer pickup',
        'due_at' => now()->addHours(3),
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-ark-ro-workspace')
        ->toContain('data-ro-workspace-header')
        ->toContain('data-ro-adaptive-header')
        ->toContain('Expand details')
        ->toContain('Repair order #'.$repairOrder->repair_order_id)
        ->toContain('RO #'.$repairOrder->repair_order_id)
        ->toContain('Rosa Garcia')
        ->toContain('2018 Honda Accord')
        ->toContain('data-ro-workspace-due')
        ->toContain('Due ')
        ->toContain('data-ro-workspace-advisor')
        ->toContain('data-ro-workspace-technician')
        ->toContain('Unassigned')
        ->toContain('data-identity-band')
        ->toContain('data-identity-band-summary')
        ->toContain('Show details')
        ->toContain('data-identity-present="customer"')
        ->toContain('data-identity-present="vehicle"')
        ->toContain('data-identity-present="visit"')
        ->toContain('data-identity-present="due"')
        ->toContain('Reason for Visit')
        ->toContain('Squeak from front brakes when slowing down.')
        ->toContain('Approved subtotal')
        ->toContain('Before tax')
        ->toContain('Estimate Total')
        ->toContain('Order summary')
        ->toContain('Authorization history')
        ->toContain('Assigned technician')
        ->toContain('Customer concern')
        ->toContain('Technician notes')
        ->toContain('Call')
        ->toContain('Message');
});

test('the repair order workspace still exposes visit commands, print, and identity editing', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('id="review-toolbar"', false)
        ->assertSee('data-lifecycle-select', false)
        ->assertSee('data-technician-select', false)
        ->assertSee('aria-label="Print"', false)
        ->assertSee('data-identity-edit="customer"', false)
        ->assertSee('data-identity-edit="vehicle"', false)
        ->assertSee('Shop Board', false)
        ->assertSee('Work', false)
        ->assertSee('Inspection', false)
        ->assertSee('Parts', false)
        ->assertSee('Recommendations', false)
        ->assertSee('History', false)
        ->assertSee('data-workspace-tab-panel="parts"', false);
});
