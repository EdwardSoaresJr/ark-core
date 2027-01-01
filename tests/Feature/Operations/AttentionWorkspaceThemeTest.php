<?php

use App\Ark\Operations\Work\AdvisorTask;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
});

test('attention keeps the task list and selected task together without contacting the customer', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $other = User::factory()->create(['name' => 'Other Advisor'])->assignRole(ArkRole::Advisor->value);

    $mine = AdvisorTask::query()->create([
        'created_by_user_id' => $advisor->id,
        'notes' => 'Follow up on approval',
        'due_at' => now()->addHours(2),
    ]);
    AdvisorTask::query()->create([
        'created_by_user_id' => $other->id,
        'notes' => 'Order shop towels',
        'due_at' => now()->addHours(4),
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.work.queue', 'tasks'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-ark-attention')
        ->toContain('data-attention-header')
        ->toContain('Attention')
        ->toContain('Advisor task center')
        ->toContain('My tasks')
        ->toContain('All shop')
        ->toContain('data-attention-tabs')
        ->toContain('Open')
        ->toContain('Snoozed')
        ->toContain('Completed')
        ->toContain('Follow up on approval')
        ->toContain('Order shop towels')
        ->toContain('data-attention-detail')
        ->toContain('Mark complete')
        ->toContain('Opening this task does not contact the customer')
        ->not->toContain('Review text');

    $mineHtml = $this->actingAs($advisor)
        ->get(route('operations.work.queue', ['queue' => 'tasks', 'scope' => 'mine', 'item' => $mine->id]))
        ->assertOk()
        ->getContent();

    expect($mineHtml)
        ->toContain('Follow up on approval')
        ->toContain('data-attention-scope="mine"')
        ->not->toContain('Order shop towels');

    $mine->forceFill(['completed_at' => now()])->save();

    $completedHtml = $this->actingAs($advisor)
        ->get(route('operations.work.queue', ['queue' => 'tasks', 'tab' => 'completed', 'item' => $mine->id]))
        ->assertOk()
        ->getContent();

    expect($completedHtml)
        ->toContain('Follow up on approval')
        ->toContain('data-attention-tab="completed"')
        ->toContain('Completed')
        ->not->toContain('Mark complete');
});
