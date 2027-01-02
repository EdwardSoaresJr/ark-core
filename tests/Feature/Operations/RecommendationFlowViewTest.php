<?php

use App\Ark\Operations\Inspections\EnsureInspectionAction;
use App\Ark\Operations\Inspections\InspectionItem;
use App\Ark\Operations\Inspections\InspectionItemCategory;
use App\Ark\Operations\Inspections\InspectionObservedState;
use App\Ark\Operations\Recommendations\Recommendation;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
});

test('recommendation flow screens reuse existing records without contacting the customer', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.recommendations.store', $repairOrder), [
            'title' => 'Front wiper blades',
            'customer_description' => 'Replace worn front wiper blades.',
            'advisor_note' => 'Internal only',
            'return_to' => 'flow',
            'concern_id' => $concern->id,
        ])
        ->assertRedirect();

    $recommendation = Recommendation::query()->where('title', 'Front wiper blades')->first();
    expect($recommendation)->not->toBeNull();

    $addHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]))
        ->assertOk()
        ->getContent();

    expect($addHtml)
        ->toContain('data-recommendation-add')
        ->toContain('data-recommendation-add-back')
        ->toContain('Complete job')
        ->toContain('Add recommendation')
        ->toContain('From this inspection')
        ->toContain('Other options')
        ->toContain('New finding')
        ->toContain('Canned job')
        ->toContain('Deferred work')
        ->toContain('Front wiper blades')
        ->toContain('Back to completion');

    $inspection = app(EnsureInspectionAction::class)->execute($repairOrder, $advisor);
    $item = InspectionItem::query()->create([
        'inspection_id' => $inspection->id,
        'category' => InspectionItemCategory::Steering->value,
        'label' => 'LF Brake pads',
        'observed_state' => InspectionObservedState::Fail,
        'notes' => '[Safety] Pads are worn',
        'position' => 1,
    ]);

    $findingHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.jobs.findings.show', [$repairOrder, $concern, $item]))
        ->assertOk()
        ->getContent();

    expect($findingHtml)
        ->toContain('data-recommendation-finding')
        ->toContain('data-finding-back')
        ->toContain('Add recommendation')
        ->toContain('LF Brake pads')
        ->toContain('data-finding-visit')
        ->toContain('Mileage not recorded')
        ->toContain('Linked inspection')
        ->toContain('Priority')
        ->toContain('Finding')
        ->toContain('Recommendation')
        ->toContain('Photos & video')
        ->toContain('Camera')
        ->toContain('Video')
        ->toContain('Review recommendation')
        ->toContain('does not contact the customer')
        ->toContain('Pads are worn');

    $reviewHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.recommendations.review', [$repairOrder, $recommendation, 'concern_id' => $concern->id]))
        ->assertOk()
        ->getContent();

    expect($reviewHtml)
        ->toContain('data-recommendation-review')
        ->toContain('data-review-back')
        ->toContain('data-review-visit')
        ->toContain('Mileage not recorded')
        ->toContain('Review recommendation')
        ->toContain('Finding')
        ->toContain('Recommended work')
        ->toContain('Send to advisor')
        ->toContain('does not contact the customer')
        ->toContain('No work is authorized')
        ->toContain('Internal note: Internal only');

    $advisorHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.recommendations.finding-review', [$repairOrder, $recommendation]))
        ->assertOk()
        ->getContent();

    expect($advisorHtml)
        ->toContain('data-recommendation-advisor')
        ->toContain('data-advisor-back')
        ->toContain('Needs attention')
        ->toContain('Advisor review')
        ->toContain('data-advisor-visit')
        ->toContain('Mileage not recorded')
        ->toContain('Choose next step')
        ->toContain('Build estimate')
        ->toContain('Keep on file')
        ->toContain('does not record a customer decision')
        ->not->toContain('Send to Technician');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $recommendation]), [
            'return_to' => 'flow',
            'concern_id' => $concern->id,
        ])
        ->assertRedirect();

    $addonHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.recommendations.addon', [$repairOrder, $recommendation]))
        ->assertOk()
        ->getContent();

    expect($addonHtml)
        ->toContain('data-recommendation-addon')
        ->toContain('data-addon-back')
        ->toContain('Advisor review')
        ->toContain('Estimate add-on')
        ->toContain('Mileage not recorded')
        ->toContain('RO summary')
        ->toContain('Approved subtotal')
        ->toContain('Proposed subtotal')
        ->toContain('Subtotal if approved')
        ->toContain('Customer preview');

    $previewHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.customer-preview', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($previewHtml)
        ->toContain('data-customer-preview')
        ->toContain('data-preview-back')
        ->toContain('Customer preview')
        ->toContain('Preview')
        ->toContain('Return to edit')
        ->toContain('Continue to send')
        ->toContain('Additional total')
        ->toContain('Private notes, cost, and margin stay off this screen')
        ->not->toContain('Internal only');

    $approvedHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.jobs.approved', [$repairOrder, $concern]))
        ->assertOk()
        ->getContent();

    expect($approvedHtml)
        ->toContain('data-job-approved')
        ->toContain('data-job-approved-back')
        ->toContain('Work approved')
        ->toContain('does not start labor')
        ->toContain('Open job')
        ->toContain('View RO #')
        ->toContain('Approval history')
        ->toContain('ark-ro-approved-actions');

    $followHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.recommendations.follow-up.show', [$repairOrder, $recommendation]))
        ->assertOk()
        ->getContent();

    expect($followHtml)
        ->toContain('data-recommendation-follow-up')
        ->toContain('data-follow-up-back')
        ->toContain('Deferred follow-up')
        ->toContain('Schedule follow-up')
        ->toContain('Approved subtotal stays')
        ->toContain('Schedule draft review')
        ->toContain('Skip follow-up')
        ->toContain('does not send a message')
        ->toContain('No automatic delivery')
        ->toContain('data-follow-up-schedule')
        ->toContain('data-follow-up-status')
        ->toContain('Recommended')
        ->not->toContain('badge bg-yellow-lt">Deferred')
        ->not->toContain('The deferred item stays on file');

    expect($concern->fresh()->disposition->value)->toBe('recommended')
        ->and($recommendation->fresh()->lifecycle->value)->toBe('open')
        ->and($recommendation->fresh()->follow_up_at)->toBeNull();

    $verifyHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.verification', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($verifyHtml)
        ->toContain('data-repair-verification')
        ->toContain('data-visit-verification-actions')
        ->toContain('Repair verification')
        ->toContain('Verify repair')
        ->toContain('Bay not recorded')
        ->toContain('Unassigned')
        ->toContain('View all media')
        ->toContain('data-verification-evidence')
        ->toContain('Review quality checks')
        ->toContain('Review invoice')
        ->toContain('Final checks not recorded')
        ->toContain('Wheel torque not recorded')
        ->toContain('Brake pedal not recorded')
        ->toContain('Road test not recorded')
        ->toContain('Not ready for final review')
        ->toContain('Original inspection evidence');

    $roHtml = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($roHtml)
        ->toContain('data-ro-phone-jobs')
        ->toContain('View job')
        ->toContain('Repair verification');
});

test('a technician can open recommendation follow-up without estimate amounts', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.recommendations.store', $repairOrder), [
            'title' => 'Front wiper blades',
            'customer_description' => 'Replace worn front wiper blades.',
            'advisor_note' => 'Internal only',
            'return_to' => 'flow',
            'concern_id' => $concern->id,
        ])
        ->assertRedirect();

    $recommendation = Recommendation::query()->where('title', 'Front wiper blades')->firstOrFail();
    $technician = User::factory()->create(['name' => 'Follow Tech'])->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.recommendations.follow-up.show', [$repairOrder, $recommendation]))
        ->assertOk()
        ->assertSee('Schedule follow-up')
        ->assertDontSee('Approved subtotal stays')
        ->assertDontSee('Estimate:');
});
