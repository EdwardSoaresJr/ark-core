<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\Preferences\RepairOrderJobSectionPreference;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('job section defaults fall back to parts and labor', function (): void {
    expect(RepairOrderJobSectionPreference::defaults(null))->toBe(['lines']);
});

test('an employee can save shop-scoped job section defaults', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.job-section-defaults'), [
            'sections' => ['activity', 'details'],
        ])
        ->assertOk()
        ->assertJsonPath('sections', ['details', 'activity']);

    expect(RepairOrderJobSectionPreference::defaults($advisor->fresh()))->toBe(['details', 'activity']);
});

test('job section defaults reject unknown sections', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.job-section-defaults'), [
            'sections' => ['pricing'],
        ])
        ->assertStatus(422);
});

test('the worksheet opens job sections from the employee defaults', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    RepairOrderJobSectionPreference::persist($advisor, ['details', 'lines']);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('My defaults')
        ->getContent();

    expect($html)
        ->toContain('id="concern-'.$concern->id.'-section-details"')
        ->toContain('data-job-section="details"')
        ->toMatch('/id="concern-'.$concern->id.'-section-details"[^>]*\sopen/')
        ->toMatch('/id="concern-'.$concern->id.'-section-lines"[^>]*\sopen/')
        ->not->toMatch('/id="concern-'.$concern->id.'-section-activity"[^>]*\sopen/');
});
