<?php

use App\Ark\Operations\Communications\CommunicationsInbox;
use App\Ark\Operations\Communications\CommunicationsNeedsYou;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('primary communications inbox helper opens all not needs', function (): void {
    expect(CommunicationsInbox::params())->toBe(['filter' => 'all'])
        ->and(CommunicationsNeedsYou::params())->toBe(['filter' => 'needs']);
});

test('staff communications page uses filters menu not prominent status lanes', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557201',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);
    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557202',
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subDay(),
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('data-comms-filters-menu', false)
        ->assertSee('Any status', false)
        ->assertDontSee('data-comms-status-filter', false)
        ->assertSee('(719) 555-7202', false)
        ->assertSee('need attention', false);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertOk()
        ->assertSee('Clear filters / Show all', false)
        ->assertSee('data-comms-clear-filters', false)
        ->assertSee('(719) 555-7201', false)
        ->assertDontSee('(719) 555-7202', false);
});

test('resolving under needs filter keeps selection and marks out of filter', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557210',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'needs',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'resolved')
        ->assertJsonPath('in_list', false)
        ->assertJsonPath('leave', false);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $conversation->id,
        null,
        null,
        listFilter: 'needs',
    );

    expect($workspace['selected']['key'] ?? null)->toBe('conversation:'.$conversation->id)
        ->and($workspace['selected']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['show_in_all_url'] ?? null)->toContain('filter=all');
});

test('waiting and resolve remain visible after status transitions on all', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557220',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'wait',
            'filter' => 'all',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->fresh()->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('in_list', true);

    $conversation->refresh();

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'all',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'resolved')
        ->assertJsonPath('in_list', true);

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
    );

    expect(collect($all['list_items'])->pluck('key'))->toContain('conversation:'.$conversation->id)
        ->and($all['selected']['out_of_filter'] ?? false)->toBeFalse();
});

test('empty filtered inbox explains filters and offers show all', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'resolved']))
        ->assertOk()
        ->assertSee('No conversations match your current filters.', false)
        ->assertSee('Show all conversations', false)
        ->assertSee('data-comms-clear-filters', false);
});

test('inbox has no permanent assignment selector and shows ownership on rows', function (): void {
    $edward = User::factory()->create(['name' => 'Edward Soares'])->assignRole(ArkRole::Advisor->value);
    $molly = User::factory()->create(['name' => 'Molly Advisor'])->assignRole(ArkRole::Advisor->value);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557301',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Customer,
        'owned_by_user_id' => $edward->id,
        'posture_changed_at' => now(),
    ]);
    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557302',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => $molly->id,
        'posture_changed_at' => now()->subMinute(),
    ]);
    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557303',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => null,
        'posture_changed_at' => now()->subMinutes(2),
    ]);

    $this->actingAs($edward)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertDontSee('aria-label="Advisor filter"', false)
        ->assertSee('data-comms-filters-menu', false)
        ->assertSee('All assignments', false)
        ->assertSee('Assigned to me', false)
        ->assertSee('Assigned to Edward Soares', false)
        ->assertSee('Assigned to Molly Advisor', false)
        ->assertSee('data-comms-row-assignment', false)
        ->assertSee('Unassigned', false);

    expect(CommunicationsInbox::params(['owner' => 'mine', 'channel' => 'sms']))
        ->toBe(['filter' => 'all']);
});

test('reassignment under mine filter keeps selection and offers show in all', function (): void {
    $edward = User::factory()->create(['name' => 'Edward Soares'])->assignRole(ArkRole::Advisor->value);
    $molly = User::factory()->create(['name' => 'Molly Advisor'])->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557310',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => $edward->id,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($edward)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'assign',
            'assign_to' => 'user',
            'user_id' => $molly->id,
            'filter' => 'all',
            'owner' => 'mine',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('in_list', false)
        ->assertJsonPath('leave', false);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $edward,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
        ownerFilter: 'mine',
    );

    expect($workspace['selected']['key'] ?? null)->toBe('conversation:'.$conversation->id)
        ->and($workspace['selected']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['show_in_all_url'] ?? null)->toContain('filter=all');

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $edward,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
        ownerFilter: 'everyone',
    );

    $row = collect($all['list_items'])->firstWhere('key', 'conversation:'.$conversation->id);

    expect($row)->not->toBeNull()
        ->and($row['assigned_label'] ?? null)->toBe('Assigned to Molly Advisor')
        ->and($all['selected']['out_of_filter'] ?? false)->toBeFalse();
});
