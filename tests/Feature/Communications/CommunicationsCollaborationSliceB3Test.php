<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\ConversationCollaborator;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationNoteMention;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\StaffNotification;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function b3Conversation(?User $owner = null, string $phone = '7195558301'): Conversation
{
    return Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => $owner?->id,
        'posture_changed_at' => now(),
    ]);
}

function b3Advisor(string $name = 'Ada Advisor'): User
{
    return User::factory()->create(['name' => $name])->assignRole(ArkRole::Advisor->value);
}

function b3Technician(string $name = 'Tom Tech'): User
{
    return User::factory()->create(['name' => $name])->assignRole(ArkRole::Technician->value);
}

function b3FollowUp(Conversation $conversation, User $creator, ?User $assignee, string $notes = 'Call the customer back'): AdvisorFollowUp
{
    return AdvisorFollowUp::query()->create([
        'created_by_user_id' => $creator->id,
        'assigned_to_user_id' => $assignee?->id,
        'conversation_id' => $conversation->id,
        'notes' => $notes,
        'due_at' => now()->addDay(),
    ])->refresh();
}

function b3Events(Conversation $conversation, string $type): int
{
    return ConversationCollaborationEvent::query()
        ->where('conversation_id', $conversation->id)
        ->where('event_type', $type)
        ->count();
}

test('a mention includes the user and an explicit revoke removes access even though the mention row remains', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $conversation = b3Conversation($advisor);

    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Tom, look at this', [$technician->id]);

    $access = app(ConversationCollaborationAccess::class);
    expect($access->isInvolved($technician, $conversation))->toBeTrue();
    $this->actingAs($technician)
        ->get(route('operations.communications.involved', ['conversation' => $conversation->id]))
        ->assertOk();

    $this->actingAs($advisor)
        ->delete(route('operations.communications.conversations.collaborators.destroy', [$conversation, $technician]))
        ->assertRedirect();

    expect(ConversationNoteMention::query()->where('mentioned_user_id', $technician->id)->exists())->toBeTrue()
        ->and(ConversationCollaborator::query()->where('user_id', $technician->id)->whereNotNull('revoked_at')->exists())->toBeTrue()
        ->and($access->isInvolved($technician, $conversation->refresh()))->toBeFalse()
        ->and($access->involvedConversationIds($technician)->all())->toBe([])
        ->and(b3Events($conversation, 'staff_removed'))->toBe(1);

    $this->actingAs($technician)
        ->get(route('operations.communications.involved', ['conversation' => $conversation->id]))
        ->assertForbidden();
});

test('revoke keeps access while a pending follow-up or an RO assignment still applies', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $access = app(ConversationCollaborationAccess::class);

    $withTask = b3Conversation($advisor, '7195558311');
    app(ConversationRecorder::class)->recordInternalNote($withTask, $advisor, 'Tom?', [$technician->id]);
    $followUp = b3FollowUp($withTask, $advisor, $technician);
    $this->actingAs($advisor)
        ->delete(route('operations.communications.conversations.collaborators.destroy', [$withTask, $technician]))
        ->assertRedirect();
    expect($access->isInvolved($technician, $withTask->refresh()))->toBeTrue();
    $followUp->markCompleted($technician);
    expect($access->isInvolved($technician, $withTask->refresh()))->toBeFalse();

    $withRo = b3Conversation($advisor, '7195558312');
    $customer = Customer::query()->create(['first_name' => 'Casey', 'last_name' => 'Customer', 'phone' => '719-555-8312']);
    $vehicle = Vehicle::query()->create(['customer_id' => $customer->id, 'year' => 2012, 'make' => 'Ford', 'model' => 'F-150']);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'assigned_technician_id' => $technician->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Noise',
        'drop_off' => true,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $withRo->id,
        'linkable_type' => $repairOrder->getMorphClass(),
        'linkable_id' => $repairOrder->id,
    ]);
    app(ConversationRecorder::class)->recordInternalNote($withRo, $advisor, 'Tom?', [$technician->id]);
    $this->actingAs($advisor)
        ->delete(route('operations.communications.conversations.collaborators.destroy', [$withRo, $technician]))
        ->assertRedirect();
    expect($access->isInvolved($technician, $withRo->refresh()))->toBeTrue();
});

test('follow-up create, reassign, complete, and cancel audit and notify without duplicates', function (): void {
    $advisor = b3Advisor();
    $first = b3Technician('Tom Tech');
    $second = b3Technician('Tess Tech');
    $conversation = b3Conversation($advisor);

    $this->actingAs($advisor)
        ->post(route('operations.communications.follow-ups.store'), [
            'conversation_id' => $conversation->id,
            'notes' => 'Photograph the leak',
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'assigned_to_user_id' => $first->id,
            'redirect' => url('/app/communications/inbox'),
        ])
        ->assertRedirect(url('/app/communications/inbox'));

    $followUp = AdvisorFollowUp::query()->where('conversation_id', $conversation->id)->firstOrFail();
    expect(b3Events($conversation, 'follow_up_created'))->toBe(1)
        ->and(StaffNotification::query()->where('user_id', $first->id)->where('kind', 'follow_up_assigned')->count())->toBe(1);

    $update = fn (array $payload) => $this->actingAs($advisor)
        ->patch(route('operations.communications.follow-ups.update', $followUp), $payload)
        ->assertRedirect();

    $update(['notes' => 'Photograph the leak and the hose', 'assigned_to_user_id' => $second->id]);
    $update(['assigned_to_user_id' => $second->id]);

    expect($followUp->refresh()->assigned_to_user_id)->toBe($second->id)
        ->and($followUp->notes)->toBe('Photograph the leak and the hose')
        ->and(b3Events($conversation, 'follow_up_reassigned'))->toBe(1)
        ->and(StaffNotification::query()->where('user_id', $second->id)->where('kind', 'follow_up_reassigned')->count())->toBe(1);

    $access = app(ConversationCollaborationAccess::class);
    expect($access->isInvolved($first, $conversation->refresh()))->toBeFalse()
        ->and($access->isInvolved($second, $conversation))->toBeTrue();

    $this->actingAs($second)
        ->patch(route('operations.communications.follow-ups.complete', $followUp))
        ->assertRedirect(route('operations.communications.involved'));
    expect($followUp->refresh()->status)->toBe('completed')
        ->and($followUp->completed_by_user_id)->toBe($second->id)
        ->and(b3Events($conversation, 'follow_up_completed'))->toBe(1);

    $other = b3FollowUp($conversation, $advisor, $first, 'Order the part');
    $this->actingAs($advisor)
        ->patch(route('operations.communications.follow-ups.cancel', $other))
        ->assertRedirect();
    expect($other->refresh()->status)->toBe('cancelled')
        ->and($other->cancelled_by_user_id)->toBe($advisor->id)
        ->and(b3Events($conversation, 'follow_up_cancelled'))->toBe(1)
        ->and(StaffNotification::query()->where('user_id', $first->id)->where('kind', 'follow_up_cancelled')->count())->toBe(1);
});

test('a technician can complete or cancel only follow-ups assigned to them and cannot reassign', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician('Tom Tech');
    $peer = b3Technician('Tess Tech');
    $conversation = b3Conversation($advisor);
    $mine = b3FollowUp($conversation, $advisor, $technician, 'Mine');
    $theirs = b3FollowUp($conversation, $advisor, $peer, 'Theirs');
    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Both of you', [$technician->id, $peer->id]);

    $this->actingAs($technician)
        ->patch(route('operations.communications.follow-ups.complete', $theirs))->assertForbidden();
    $this->actingAs($technician)
        ->patch(route('operations.communications.follow-ups.cancel', $theirs))->assertForbidden();
    $this->actingAs($technician)
        ->patch(route('operations.communications.follow-ups.update', $mine), ['assigned_to_user_id' => $peer->id])->assertForbidden();
    expect($mine->refresh()->assigned_to_user_id)->toBe($technician->id);

    $this->actingAs($technician)
        ->patch(route('operations.communications.follow-ups.update', $mine), ['notes' => 'Mine, reworded', 'due_at' => now()->addDays(2)->format('Y-m-d\TH:i')])
        ->assertRedirect();
    expect($mine->refresh()->notes)->toBe('Mine, reworded');

    $this->actingAs($technician)
        ->patch(route('operations.communications.follow-ups.cancel', $mine))->assertRedirect();
    expect($mine->refresh()->status)->toBe('cancelled');
});

test('resolving a conversation leaves its pending follow-up pending', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $conversation = b3Conversation($advisor);
    $followUp = b3FollowUp($conversation, $advisor, $technician);

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), ['action' => 'resolve', 'posture_changed_at' => $conversation->posture_changed_at->toIso8601String()])
        ->assertRedirect();

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Resolved)
        ->and($followUp->refresh()->status)->toBe('pending')
        ->and($followUp->completed_at)->toBeNull();
});

test('collaborator include and remove are limited to managers', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician('Tom Tech');
    $peer = b3Technician('Tess Tech');
    $conversation = b3Conversation($advisor);
    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Both of you', [$technician->id, $peer->id]);

    $this->actingAs($technician)
        ->delete(route('operations.communications.conversations.collaborators.destroy', [$conversation, $peer]))
        ->assertForbidden();
    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.collaborators.store', $conversation), ['user_id' => $advisor->id])
        ->assertForbidden();
    expect(ConversationCollaborator::query()->where('user_id', $peer->id)->whereNull('revoked_at')->exists())->toBeTrue();

    // A technician who owns the conversation may manage collaborators.
    $owned = b3Conversation($technician, '7195558321');
    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.collaborators.store', $owned), ['user_id' => $peer->id])
        ->assertRedirect();
    expect(app(ConversationCollaborationAccess::class)->isInvolved($peer, $owned))->toBeTrue()
        ->and(b3Events($owned, 'staff_included'))->toBe(1);

    $this->actingAs($technician)
        ->delete(route('operations.communications.conversations.collaborators.destroy', [$owned, $peer]))
        ->assertRedirect();
    expect(app(ConversationCollaborationAccess::class)->isInvolved($peer, $owned->refresh()))->toBeFalse();
});

test('unrelated conversations stay forbidden for follow-ups and collaborators', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $unrelated = b3Conversation($advisor);
    $followUp = b3FollowUp($unrelated, $advisor, $advisor);

    $this->actingAs($technician)
        ->post(route('operations.communications.follow-ups.store'), [
            'conversation_id' => $unrelated->id,
            'notes' => 'Sneaky',
            'due_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertForbidden();
    $this->actingAs($technician)
        ->patch(route('operations.communications.follow-ups.complete', $followUp))->assertForbidden();
    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.collaborators.store', $unrelated), ['user_id' => $technician->id])
        ->assertForbidden();
    expect(AdvisorFollowUp::query()->where('notes', 'Sneaky')->exists())->toBeFalse();
});

test('involved context shows actionable follow-up cards, history, and manager-only staff controls', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $conversation = b3Conversation($advisor);
    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Tom?', [$technician->id]);
    b3FollowUp($conversation, $advisor, $technician, 'Pending thing');
    $done = b3FollowUp($conversation, $advisor, $technician, 'Finished thing');
    $done->markCompleted($technician);

    $url = route('operations.communications.involved', ['conversation' => $conversation->id]);

    $this->actingAs($technician)->get($url)->assertOk()
        ->assertSee('data-comms-follow-up-complete', false)
        ->assertSee('data-comms-follow-up-history', false)
        ->assertSee('Finished thing')
        ->assertSee('data-comms-follow-up-new', false)
        ->assertDontSee('data-comms-collaborator-remove', false)
        ->assertDontSee('data-comms-collaborator-add', false);

    $this->actingAs($advisor)->get($url)->assertOk()
        ->assertSee('data-comms-collaborator-remove', false);
});

test('unread count endpoint returns the viewer count and rejects staff without collaboration', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $conversation = b3Conversation($advisor);
    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Tom?', [$technician->id]);

    $this->actingAs($technician)
        ->getJson(route('operations.staff-notifications.unread-count'))
        ->assertOk()
        ->assertExactJson(['count' => 1]);

    $this->actingAs($advisor)
        ->getJson(route('operations.staff-notifications.unread-count'))
        ->assertOk()
        ->assertExactJson(['count' => 0]);
});

test('due reminder command notifies once per follow-up per day', function (): void {
    $advisor = b3Advisor();
    $technician = b3Technician();
    $conversation = b3Conversation($advisor);

    $soon = b3FollowUp($conversation, $advisor, $technician, 'Due soon');
    $soon->forceFill(['due_at' => now()->addMinutes(30)])->save();
    $overdue = b3FollowUp($conversation, $advisor, $technician, 'Overdue');
    $overdue->forceFill(['due_at' => now()->subDay()])->save();
    $later = b3FollowUp($conversation, $advisor, $technician, 'Later');
    $later->forceFill(['due_at' => now()->addDays(2)])->save();
    $unassigned = b3FollowUp($conversation, $advisor, null, 'Nobody');
    $unassigned->forceFill(['due_at' => now()->subHour()])->save();

    $this->artisan('follow-ups:notify-due')->assertSuccessful();
    $this->artisan('follow-ups:notify-due')->assertSuccessful();

    expect(StaffNotification::query()->where('kind', 'follow_up_due')->where('user_id', $technician->id)->count())->toBe(2)
        ->and(StaffNotification::query()->where('kind', 'follow_up_due')->count())->toBe(2);

    $this->travel(1)->day();
    $this->artisan('follow-ups:notify-due')->assertSuccessful();
    $this->artisan('follow-ups:notify-due')->assertSuccessful();

    expect(StaffNotification::query()->where('kind', 'follow_up_due')->count())->toBe(4);
});
