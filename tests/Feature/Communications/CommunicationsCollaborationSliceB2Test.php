<?php

use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMentionService;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationNoteMention;
use App\Ark\Operations\Conversations\ConversationPosture;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\StaffNotification;
use App\Ark\Operations\Conversations\StaffNotifier;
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

function b2Conversation(?User $owner = null, string $phone = '7195557301'): Conversation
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

function b2Advisor(string $name = 'Ada Advisor'): User
{
    return User::factory()->create(['name' => $name])->assignRole(ArkRole::Advisor->value);
}

function b2Technician(string $name = 'Tom Tech'): User
{
    return User::factory()->create(['name' => $name])->assignRole(ArkRole::Technician->value);
}

function b2LinkRepairOrder(Conversation $conversation, User $technician): RepairOrder
{
    $customer = Customer::query()->create(['first_name' => 'Casey', 'last_name' => 'Customer', 'phone' => '719-555-7301']);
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
        'conversation_id' => $conversation->id,
        'linkable_type' => $repairOrder->getMorphClass(),
        'linkable_id' => $repairOrder->id,
    ]);

    return $repairOrder;
}

test('technician sees RO-linked, mentioned, and follow-up-assigned conversations in the involved inbox', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();

    $roConversation = b2Conversation($advisor, '7195557311');
    b2LinkRepairOrder($roConversation, $technician);

    $mentionConversation = b2Conversation($advisor, '7195557312');
    app(ConversationRecorder::class)->recordInternalNote($mentionConversation, $advisor, 'Tom, can you check?', [$technician->id]);

    $followUpConversation = b2Conversation($advisor, '7195557313');
    AdvisorFollowUp::query()->create([
        'created_by_user_id' => $advisor->id,
        'assigned_to_user_id' => $technician->id,
        'conversation_id' => $followUpConversation->id,
        'notes' => 'Photo of the leak',
        'due_at' => now()->addDay(),
    ]);

    $unrelated = b2Conversation($advisor, '7195557314');

    $response = $this->actingAs($technician)->get(route('operations.communications.involved'));
    $response->assertOk();
    $response->assertSee('ops-comms-workspace', false);

    foreach ([$roConversation, $mentionConversation, $followUpConversation] as $conversation) {
        $response->assertSee('conversation='.$conversation->id, false);
        $this->actingAs($technician)
            ->get(route('operations.communications.involved', ['conversation' => $conversation->id]))
            ->assertOk()
            ->assertSee('data-comms-composer', false);
    }
    $response->assertDontSee('conversation='.$unrelated->id, false);

    expect(app(ConversationCollaborationAccess::class)->involvedConversationIds($technician)->sort()->values()->all())
        ->toBe(collect([$roConversation->id, $mentionConversation->id, $followUpConversation->id])->sort()->values()->all());
});

test('involved composer for a technician is internal-note only', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    b2LinkRepairOrder($conversation, $technician);

    $this->actingAs($technician)
        ->get(route('operations.communications.involved', ['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('comms-composer-panel-internal', false)
        ->assertDontSee('comms-composer-panel-reply', false)
        ->assertDontSee('comms-composer-panel-email', false);
});

test('technician is forbidden from unrelated conversations everywhere', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $unrelated = b2Conversation($advisor);
    $message = app(ConversationRecorder::class)->recordInternalNote($unrelated, $advisor, 'Private to advisors');

    $this->actingAs($technician)
        ->get(route('operations.communications.involved', ['conversation' => $unrelated->id]))
        ->assertForbidden();

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.internal-note', $unrelated), ['body' => 'Sneaky', 'section' => 'involved'])
        ->assertForbidden();

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.mark-read', $unrelated))
        ->assertForbidden();

    $this->actingAs($technician)
        ->getJson(route('operations.communications.conversations.mentionable-staff', $unrelated))
        ->assertForbidden();

    $this->actingAs($technician)
        ->getJson(route('operations.communications.involved.fragment', ['section' => 'involved', 'conversation' => $unrelated->id]))
        ->assertForbidden();

    expect(ConversationMessage::query()->where('conversation_id', $unrelated->id)->count())->toBe(1)
        ->and($message->conversation_id)->toBe($unrelated->id);
});

test('technician cannot reach the full inbox, history, or the generic fragment', function (): void {
    $technician = b2Technician();

    $this->actingAs($technician)->get(route('operations.communications.inbox', ['filter' => 'all']))->assertForbidden();
    $this->actingAs($technician)->get(route('operations.communications.history'))->assertForbidden();
    $this->actingAs($technician)->get(route('operations.communications.workspace.fragment', ['section' => 'inbox']))->assertForbidden();
    $this->actingAs($technician)
        ->getJson(route('operations.communications.involved.fragment', ['section' => 'inbox']))
        ->assertForbidden();
    expect($technician->can('operations.access'))->toBeFalse();
});

test('technician involved fragment polls only involved conversations', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    b2LinkRepairOrder($conversation, $technician);
    $other = b2Conversation($advisor, '7195557399');

    $payload = $this->actingAs($technician)
        ->getJson(route('operations.communications.involved.fragment', ['section' => 'involved']))
        ->assertOk()
        ->json();

    expect($payload['list'])->toContain('conversation='.$conversation->id)
        ->and($payload['list'])->not->toContain('conversation='.$other->id);
});

test('mention creates a mention row, notification, audit, and involvement', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.internal-note', $conversation), [
            'body' => 'Please look at the rear brakes',
            'section' => 'inbox',
            'mentioned_user_ids' => [$technician->id, $technician->id, $advisor->id],
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->where('conversation_id', $conversation->id)->sole();
    $mention = ConversationNoteMention::query()->sole();

    expect($mention->conversation_message_id)->toBe($message->id)
        ->and($mention->mentioned_user_id)->toBe($technician->id)
        ->and($mention->created_by_user_id)->toBe($advisor->id)
        ->and($message->metadata['mentions'][0]['name'])->toBe('Tom Tech');

    $notification = StaffNotification::query()->where('user_id', $technician->id)->where('kind', 'mention')->sole();
    expect($notification->conversation_id)->toBe($conversation->id)
        ->and($notification->read_at)->toBeNull();

    $events = ConversationCollaborationEvent::query()->where('conversation_id', $conversation->id)->pluck('event_type')->all();
    expect($events)->toContain('internal_note', 'mentioned', 'staff_included');

    expect(app(ConversationCollaborationAccess::class)->canViewConversation($technician, $conversation))->toBeTrue();
    $this->actingAs($technician)
        ->get(route('operations.communications.involved', ['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('data-comms-internal-note', false)
        ->assertSee('data-comms-internal-author', false)
        ->assertSee('Staff only', false)
        ->assertDontSee('data-comms-note-mentions', false)
        ->assertDontSee('data-comms-details', false);
});

test('mentions only reach active staff who can collaborate', function (): void {
    $advisor = b2Advisor();
    $stranger = User::factory()->create(['name' => 'No Role']);
    $conversation = b2Conversation($advisor);

    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Hello', [$stranger->id]);

    expect(ConversationNoteMention::query()->count())->toBe(0)
        ->and(StaffNotification::query()->count())->toBe(0);
});

test('technician internal note notifies the advisor owner once and never duplicates on retry', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    b2LinkRepairOrder($conversation, $technician);

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.internal-note', $conversation), [
            'body' => 'Found a seized caliper',
            'section' => 'involved',
        ])
        ->assertRedirect(route('operations.communications.involved', ['conversation' => $conversation->id]));

    $notices = StaffNotification::query()->where('user_id', $advisor->id)->get();
    expect($notices)->toHaveCount(1)
        ->and($notices->first()->kind)->toBe('internal_reply')
        ->and($notices->first()->body)->toBe('Found a seized caliper');

    // A second note while the first is unread does not spam the advisor.
    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.internal-note', $conversation), ['body' => 'Another note', 'section' => 'involved'])
        ->assertRedirect();
    expect(StaffNotification::query()->where('user_id', $advisor->id)->count())->toBe(1);

    // Direct notifier retries with the same key are idempotent.
    $notifier = app(StaffNotifier::class);
    $first = $notifier->notifyOnce($advisor, 'mention', 'Title', 'Body', $conversation, null, 'retry-key');
    $second = $notifier->notifyOnce($advisor, 'mention', 'Title', 'Body', $conversation, null, 'retry-key');
    expect($first)->not->toBeNull()->and($second)->toBeNull()
        ->and(StaffNotification::query()->where('dedupe_key', 'retry-key')->count())->toBe(1);
    expect(fn () => $notifier->notifyOnce($advisor, 'sms', 'x', null, null, null, 'k2'))->toThrow(InvalidArgumentException::class);
});

test('retrying the same mention does not duplicate mention rows or notifications', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    $recorder = app(ConversationRecorder::class);

    $message = $recorder->recordInternalNote($conversation, $advisor, 'Look', [$technician->id]);
    app(ConversationMentionService::class)
        ->recordForNote($conversation, $message, $advisor, collect([$technician]));

    expect(ConversationNoteMention::query()->count())->toBe(1)
        ->and(StaffNotification::query()->where('kind', 'mention')->count())->toBe(1)
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'mentioned')->count())->toBe(1);
});

test('notifications can be listed and marked read, and only by their owner', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Ping', [$technician->id]);
    $notification = StaffNotification::query()->where('user_id', $technician->id)->sole();

    $this->actingAs($technician)->get(route('operations.staff-notifications.index'))
        ->assertOk()->assertSee('Ada Advisor mentioned you');

    $this->actingAs($advisor)->post(route('operations.staff-notifications.read', $notification))->assertNotFound();

    $messageId = ConversationMessage::query()->where('conversation_id', $conversation->id)->value('id');
    $this->actingAs($technician)->post(route('operations.staff-notifications.read', $notification))
        ->assertRedirect(route('operations.communications.involved', array_filter([
            'conversation' => $conversation->id,
            'message' => $messageId,
        ])));
    expect($notification->refresh()->read_at)->not->toBeNull();

    $this->actingAs($technician)->post(route('operations.staff-notifications.read-all'))->assertRedirect();
});

test('follow-up assignment notifies the assignee once and audits the creation', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);

    $this->actingAs($advisor)->post(route('operations.work.follow-ups.store'), [
        'notes' => 'Send photos to customer',
        'due_at' => now()->addDay()->toDateTimeString(),
        'assigned_to_user_id' => $technician->id,
        'conversation_id' => $conversation->id,
    ])->assertRedirect();

    $followUp = AdvisorFollowUp::query()->sole();
    expect($followUp->assigned_to_user_id)->toBe($technician->id)
        ->and($followUp->conversation_id)->toBe($conversation->id);

    expect(StaffNotification::query()->where('user_id', $technician->id)->where('kind', 'follow_up_assigned')->count())->toBe(1)
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'follow_up_created')->count())->toBe(1);

    expect(app(ConversationCollaborationAccess::class)->canViewConversation($technician, $conversation))->toBeTrue();

    $this->actingAs($advisor)->post(route('operations.work.follow-ups.store'), [
        'notes' => 'Bad assignee',
        'due_at' => now()->addDay()->toDateTimeString(),
        'assigned_to_user_id' => User::factory()->create()->id,
    ])->assertStatus(422);
});

test('completing the follow-up removes involvement granted only by that follow-up', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    $followUp = AdvisorFollowUp::query()->create([
        'created_by_user_id' => $advisor->id,
        'assigned_to_user_id' => $technician->id,
        'conversation_id' => $conversation->id,
        'notes' => 'Look',
        'due_at' => now()->addDay(),
    ])->refresh();
    $access = app(ConversationCollaborationAccess::class);

    expect($access->isInvolved($technician, $conversation))->toBeTrue();
    $followUp->markCompleted($advisor);
    expect($access->isInvolved($technician, $conversation))->toBeFalse();
});

test('resolving a conversation leaves pending follow-ups in place', function (): void {
    $advisor = b2Advisor();
    $conversation = b2Conversation($advisor);
    $followUp = AdvisorFollowUp::query()->create([
        'created_by_user_id' => $advisor->id,
        'assigned_to_user_id' => $advisor->id,
        'conversation_id' => $conversation->id,
        'notes' => 'Call back',
        'due_at' => now()->addDay(),
    ]);

    app(ConversationPosture::class)->resolve($conversation, $advisor);

    expect($followUp->refresh()->status)->toBe('pending')
        ->and($followUp->completed_at)->toBeNull();
});

test('internal notes are staff-only and never become customer-facing messages', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);

    $message = app(ConversationRecorder::class)->recordInternalNote($conversation, $advisor, 'Do not tell customer', [$technician->id]);

    expect($message->direction)->toBe(OperationalCommunicationDirection::Internal)
        ->and(ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', OperationalCommunicationDirection::Outbound)
            ->count())->toBe(0);
    expect(StaffNotification::query()->first()->kind)->toBe('mention');
});

test('technician may not reply to the customer through the involved inbox', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $conversation = b2Conversation($advisor);
    b2LinkRepairOrder($conversation, $technician);

    $this->actingAs($technician)
        ->get(route('operations.communications.conversations.mentionable-staff', $conversation))
        ->assertOk()
        ->assertJsonPath('staff.0.name', 'Ada Advisor')
        ->assertJsonPath('staff.0.suggested', true);

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.send-payment', $conversation))
        ->assertForbidden();
});

test('repair order access helper offers collaborators their linked conversation only', function (): void {
    $advisor = b2Advisor();
    $technician = b2Technician();
    $otherTechnician = b2Technician('Other Tech');
    $conversation = b2Conversation($advisor);
    $repairOrder = b2LinkRepairOrder($conversation, $technician);
    $access = app(ConversationCollaborationAccess::class);

    expect($access->viewableConversationsForRepairOrder($technician, $repairOrder)->pluck('id')->all())->toBe([$conversation->id])
        ->and($access->viewableConversationsForRepairOrder($advisor, $repairOrder)->pluck('id')->all())->toBe([$conversation->id])
        ->and($access->viewableConversationsForRepairOrder($otherTechnician, $repairOrder))->toBeEmpty();
});
