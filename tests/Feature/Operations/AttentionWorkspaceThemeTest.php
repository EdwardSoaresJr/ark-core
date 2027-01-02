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
        ->toContain('nav nav-tabs px-3')
        ->not->toContain('card-header-tabs')
        ->toContain('Open')
        ->toContain('Snoozed')
        ->toContain('Completed')
        ->toContain('Follow up on approval')
        ->toContain('Order shop towels')
        ->toContain('data-attention-detail')
        ->toContain('Mark complete')
        ->toContain('Snooze')
        ->toContain('Assign')
        ->toContain('data-attention-actions')
        ->toContain('Opening this task does not contact the customer')
        ->toContain('Text draft not recorded')
        ->toContain('Text to customer (draft)')
        ->not->toContain('Review text')
        ->not->toContain('Next seven days of appointments');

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

test('attention counts open tasks without mixing appointments into the task badge', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    AdvisorTask::query()->create([
        'created_by_user_id' => $advisor->id,
        'notes' => 'Call the machine shop',
        'due_at' => now()->addHours(2),
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.work.queue', 'tasks'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Call the machine shop')
        ->toContain('data-attention-detail')
        ->toContain('Mark complete');
});

test('attention can assign and snooze a task without contacting the customer', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $assignee = User::factory()->create(['name' => 'Molly Advisor'])->assignRole(ArkRole::Advisor->value);
    $task = AdvisorTask::query()->create([
        'created_by_user_id' => $advisor->id,
        'notes' => 'Follow up on approval',
        'due_at' => now()->addHours(2),
    ]);

    $this->actingAs($advisor)
        ->patch(route('operations.work.tasks.assign', $task), [
            'assigned_user_id' => $assignee->id,
            'redirect' => route('operations.work.queue', 'tasks'),
        ])
        ->assertRedirect();

    expect($task->fresh()->assigned_user_id)->toBe($assignee->id);

    $this->actingAs($advisor)
        ->patch(route('operations.work.tasks.snooze', $task), [
            'until' => '1h',
            'redirect' => route('operations.work.queue', 'tasks'),
        ])
        ->assertRedirect();

    expect($task->fresh()->snoozed_until)->not->toBeNull();

    $openHtml = $this->actingAs($advisor)
        ->get(route('operations.work.queue', 'tasks'))
        ->assertOk()
        ->getContent();

    expect($openHtml)->not->toContain('Follow up on approval');

    $snoozedHtml = $this->actingAs($advisor)
        ->get(route('operations.work.queue', ['queue' => 'tasks', 'tab' => 'snoozed', 'item' => $task->id]))
        ->assertOk()
        ->getContent();

    expect($snoozedHtml)
        ->toContain('Follow up on approval')
        ->toContain('Unsnooze')
        ->toContain('Opening this task does not contact the customer');
});
