<?php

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

test('all inbox keeps resolved waiting needs and unmatched discoverable', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $needs = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557001',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(3),
        'updated_at' => now()->subMinutes(3),
    ]);
    $waiting = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557002',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Customer,
        'posture_changed_at' => now()->subMinutes(2),
        'updated_at' => now()->subMinutes(2),
    ]);
    $resolved = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557003',
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    $unmatched = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557099',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
        'updated_at' => now(),
    ]);

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        listFilter: 'all',
    );

    $keys = collect($all['list_items'])->pluck('key')->all();
    expect($keys)->toContain('conversation:'.$needs->id)
        ->and($keys)->toContain('conversation:'.$waiting->id)
        ->and($keys)->toContain('conversation:'.$resolved->id)
        ->and($keys)->toContain('conversation:'.$unmatched->id)
        ->and($all['list_filter'])->toBe('all')
        ->and($all['filter_counts']['all'])->toBeGreaterThanOrEqual(4);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('Inbox', false)
        ->assertSee('(719) 555-7003', false)
        ->assertSee('Filters', false)
        ->assertSee('Any status', false)
        ->assertSee('SMS', false)
        ->assertSee('Calls &amp; VM', false);
});

test('empty inbox filter redirects to all not needs', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox'))
        ->assertRedirect(route('operations.communications.inbox', ['filter' => 'all']));
});

test('resolving keeps conversation in all inbox list membership', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557010',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);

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
    expect(collect($all['list_items'])->pluck('key'))->toContain('conversation:'.$conversation->id);
});
