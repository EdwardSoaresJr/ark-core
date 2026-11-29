<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationPosture;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function b1Conversation(): Conversation
{
    return Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195556201',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);
}

test('collaborate capability is granted to admin advisor and technician without operations access', function (): void {
    foreach ([ArkRole::Admin, ArkRole::Advisor, ArkRole::Technician] as $role) {
        $user = User::factory()->create()->assignRole($role->value);
        expect($user->can(ArkCapability::CommunicationsCollaborate->value))->toBeTrue();
    }

    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    expect($technician->can(ArkCapability::OperationsAccess->value))->toBeFalse()
        ->and($technician->can(ArkCapability::CommunicationsInternalManage->value))->toBeFalse();
});

test('resolve and reopen keep follow_up_due_at', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = b1Conversation();
    $posture = app(ConversationPosture::class);

    $due = now()->addDays(2)->startOfMinute();
    $posture->waitOnCustomer($conversation, $advisor, $due);

    $resolved = $posture->resolve($conversation->refresh(), $advisor);
    expect($resolved->follow_up_due_at?->equalTo($due))->toBeTrue();

    $reopened = $posture->reopen($resolved, $advisor);
    expect($reopened->follow_up_due_at?->equalTo($due))->toBeTrue()
        ->and(AdvisorFollowUp::query()->where('conversation_id', $conversation->id)->where('status', 'pending')->count())->toBe(1);
});

test('wait on customer creates one pending follow-up per conversation', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = b1Conversation();
    $posture = app(ConversationPosture::class);

    $posture->waitOnCustomer($conversation, $advisor, now()->addDay());
    $posture->waitOnCustomer($conversation->refresh(), $advisor, now()->addDay());

    $followUp = AdvisorFollowUp::query()->where('conversation_id', $conversation->id)->sole();

    expect($followUp->status)->toBe('pending')
        ->and($followUp->assigned_to_user_id)->toBe($advisor->id)
        ->and($followUp->created_by_user_id)->toBe($advisor->id)
        ->and($followUp->notes)->toBe('Follow-up scheduled from conversation');
    expect(ConversationCollaborationEvent::query()->where('event_type', 'follow_up_created')->count())->toBe(1);
});

test('advisor follow-up status transitions', function (): void {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $make = fn (): AdvisorFollowUp => AdvisorFollowUp::query()->create([
        'created_by_user_id' => $actor->id,
        'notes' => 'Call back',
        'due_at' => now()->addDay(),
    ])->refresh();

    $done = $make();
    expect($done->isPending())->toBeTrue();
    $done->markCompleted($actor);
    expect($done->isPending())->toBeFalse()
        ->and($done->status)->toBe('completed')
        ->and($done->completed_by_user_id)->toBe($actor->id);

    $cancelled = $make();
    $cancelled->markCancelled($actor);
    expect($cancelled->isCancelled())->toBeTrue()
        ->and($cancelled->isPending())->toBeFalse()
        ->and($cancelled->cancelled_by_user_id)->toBe($actor->id)
        ->and($cancelled->cancelled_at)->not->toBeNull();

    $cancelled->markCompleted($actor);
    expect($cancelled->status)->toBe('cancelled');
});

test('collaboration audit records assign resolve reopen and internal notes', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = b1Conversation();
    $posture = app(ConversationPosture::class);

    $posture->assign($conversation, $advisor, $advisor);
    $posture->resolve($conversation->refresh(), $advisor);
    $posture->reopen($conversation->refresh(), $advisor);
    $posture->assign($conversation->refresh(), null, $advisor);
    app(ConversationRecorder::class)->recordInternalNote($conversation->refresh(), $advisor, 'Check the part');

    $events = ConversationCollaborationEvent::query()->where('conversation_id', $conversation->id)->orderBy('id')->get();

    expect($events->pluck('event_type')->all())->toBe(['assigned', 'resolved', 'reopened', 'unassigned', 'internal_note'])
        ->and($events->every(fn ($e) => $e->actor_user_id === $advisor->id))->toBeTrue()
        ->and($events->first()->payload['to_user_id'])->toBe($advisor->id)
        ->and($events->last()->subject_type)->not->toBeNull();
});
