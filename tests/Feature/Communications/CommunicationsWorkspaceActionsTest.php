<?php

use App\Ark\Operations\Communications\CommunicationsInbox;
use App\Ark\Operations\Communications\CommunicationsNeedsYou;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationRead;
use App\Ark\Operations\Conversations\ConversationReadTracker;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    Http::fake();
        });

test('advisor can add internal note from communications inbox', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558080');

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.internal-note', $conversation), [
            'body' => 'Customer asked about brake noise - follow up tomorrow.',
            'section' => 'inbox',
        ])
        ->assertRedirect(CommunicationsInbox::url(['conversation' => $conversation->id]))
        ->assertSessionHas('status', 'Internal note added.');

    $message = ConversationMessage::query()->sole();

    expect($message->conversation_id)->toBe($conversation->id)
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Internal)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Internal)
        ->and($message->body)->toBe('Customer asked about brake noise - follow up tomorrow.');

    Http::assertNothingSent();
});

test('advisor can assign conversation to self from workspace', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558081');

    expect($conversation->owned_by_user_id)->toBeNull();

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.assign', $conversation), [
            'assign_to' => 'me',
            'section' => 'inbox',
        ])
        ->assertRedirect(CommunicationsInbox::url(['conversation' => $conversation->id]))
        ->assertSessionHas('status');

    expect($conversation->refresh()->owned_by_user_id)->toBe($advisor->id);
});

test('advisor can reopen resolved conversation from workspace', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558082', ConversationStatus::Resolved);

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.reopen', $conversation), [
            'section' => 'attention',
        ])
        ->assertRedirect(CommunicationsNeedsYou::url(['conversation' => $conversation->id]))
        ->assertSessionHas('status', 'Conversation reopened.');

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Open);
});

test('advisor can log call note against phone conversation', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $session = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAworkspacenote01',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195558083',
        'to_number' => '+17195559999',
        'normalized_from' => '7195558083',
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinutes(5),
        'answered_at' => now()->subMinutes(4),
    ]);

    // Alternative A Stage 2: logging a call note associates the session to its canonical
    // conversation and redirects there. Prior expectation call={id} is retired.
    $this->actingAs($advisor)
        ->post(route('operations.communications.calls.note', $session), [
            'body' => 'Voicemail - wants oil change quote.',
        ])
        ->assertRedirect(CommunicationsInbox::url([
            'conversation' => $session->fresh()->conversation_id,
        ]))
        ->assertSessionHas('status', 'Call note logged.');

    $conversation = Conversation::query()->where('contact_address', '7195558083')->sole();
    $message = ConversationMessage::query()->where('conversation_id', $conversation->id)->sole();

    expect($session->fresh()->conversation_id)->toBe($conversation->id)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Internal)
        ->and($message->metadata['call_note'] ?? false)->toBeTrue()
        ->and($message->metadata['call_session_id'] ?? null)->toBe($session->id)
        ->and($message->body)->toBe('Voicemail - wants oil change quote.');

    Http::assertNothingSent();
});

test('communications inbox shows send estimate when customer is linked', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = \App\Ark\Operations\Customers\Customer::query()->create([
        'first_name' => 'Comms',
        'last_name' => 'Customer',
        'phone' => '7195558099',
        'email' => 'comms.customer@example.test',
    ]);
    $vehicle = \App\Ark\Operations\Vehicles\Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Subaru',
        'model' => 'Forester',
        'vin' => 'JF2SKAEC4KH123456',
        'normalized_vin' => 'JF2SKAEC4KH123456',
    ]);
    $repairOrder = \App\Ark\Operations\RepairOrders\RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => \App\Ark\Operations\RepairOrders\RepairOrderStatus::Estimate,
        'concern_summary' => 'Brake noise',
    ]);
    $concern = \App\Ark\Operations\RepairOrders\RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Brakes',
        'disposition' => \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);
    \App\Ark\Operations\RepairOrders\RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor,
        'description' => 'Brake inspection',
        'quantity' => '1.00',
        'unit_price_cents' => 12000,
    ]);
    $conversation = workspaceConversationFixture('7195558099');
    ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);
    app()->instance(\App\Ark\Operations\Messaging\OutboundSmsTransport::class, new class implements \App\Ark\Operations\Messaging\OutboundSmsTransport
    {
        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $toPhone, string $body, array $mediaUrls = [], array $context = []): \App\Ark\Operations\Messaging\OutboundSmsResult
        {
            return new \App\Ark\Operations\Messaging\OutboundSmsResult('SMestimate00000000000000000000001', 'queued');
        }
    });

    $this->actingAs($advisor)
        ->get(CommunicationsInbox::url(['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('Send Estimate', false);
});

test('resolving a conversation stays on the queue being worked', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558092');

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'waiting',
            'owner' => 'mine',
        ])
        ->assertRedirect(route('operations.communications.inbox', [
            'filter' => 'waiting',
            'conversation' => $conversation->id,
            'owner' => 'mine',
        ]))
        ->assertSessionHas('status', 'Conversation resolved.');

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Resolved);
});

test('marking a call handled returns to the list without re-selecting the cleared row', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $session = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAmarkhandled002',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195558091',
        'to_number' => '+17195559999',
        'normalized_from' => '7195558091',
        'status' => CallSessionStatus::Missed,
        'started_at' => now()->subMinutes(3),
    ]);

    $this->actingAs($advisor)
        ->post(route('operations.communications.calls.mark-handled', $session), [
            'section' => 'inbox',
        ])
        ->assertRedirect(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertSessionHas('status', 'Call marked handled.');

    expect($session->refresh()->worked_at)->not->toBeNull();
});

test('technician cannot use communications workspace action routes', function (): void {
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $conversation = workspaceConversationFixture('7195558084');

    $session = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAworkspacedeny01',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195558084',
        'to_number' => '+17195559999',
        'normalized_from' => '7195558084',
        'status' => CallSessionStatus::Missed,
        'started_at' => now(),
    ]);

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.internal-note', $conversation), ['body' => 'Nope'])
        ->assertForbidden();

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.assign', $conversation), ['assign_to' => 'me'])
        ->assertForbidden();

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.reopen', $conversation))
        ->assertForbidden();

    $this->actingAs($technician)
        ->post(route('operations.communications.conversations.mark-handled', $conversation))
        ->assertForbidden();

    $this->actingAs($technician)
        ->post(route('operations.communications.calls.note', $session), ['body' => 'Nope'])
        ->assertForbidden();
});

test('mark unread puts the customer\'s latest message back to unread for this advisor only, and returns to the list', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $colleague = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558111');
    $inboundAt = now()->subMinutes(5)->startOfSecond();
    $customer = Customer::query()->create(['first_name' => 'Una', 'last_name' => 'Read', 'phone' => '7195558111']);
    app(ConversationRecorder::class)->record($conversation, app(ConversationParticipantResolver::class)->customer($conversation, $customer),
        OperationalCommunicationChannel::Sms, OperationalCommunicationDirection::Inbound, 'Is it ready?', $inboundAt);
    $reads = app(ConversationReadTracker::class);
    $reads->markRead($conversation, $advisor);
    $reads->markRead($conversation, $colleague);

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), ['action' => 'unread', 'filter' => 'needs'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertSessionHas('status', 'Marked unread.');

    $marked = fn (User $viewer): bool => str_contains((string) $this->actingAs($viewer)->get(route('operations.communications.inbox', ['filter' => 'needs']))->getContent(), 'data-comms-unread');
    expect($marked($advisor))->toBeTrue()
        ->and($marked($colleague))->toBeFalse()
        ->and($reads->unreadInboundCount($conversation, $advisor))->toBe(1)
        ->and($reads->unreadInboundCount($conversation, $colleague))->toBe(0)
        ->and(ConversationRead::query()->where('user_id', $advisor->id)->value('read_through_at')->lt($inboundAt))->toBeTrue();
});

test('an owned conversation can be unassigned from the workspace', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558112');
    $conversation->forceFill(['owned_by_user_id' => $advisor->id])->save();

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs', 'conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('data-comms-work-unassign', false)
        ->assertSee('data-comms-work-unread', false);

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), ['action' => 'assign', 'assign_to' => 'unassign', 'filter' => 'needs'])
        ->assertSessionHas('status', 'Unassigned.');

    expect($conversation->refresh()->owned_by_user_id)->toBeNull();
});

test('only an active advisor can be assigned, whatever the request says', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $conversation = workspaceConversationFixture('7195558113');

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), ['action' => 'assign', 'assign_to' => 'user', 'user_id' => $technician->id])
        ->assertSessionHas('error', 'Choose an active advisor to assign.');

    expect($conversation->refresh()->owned_by_user_id)->toBeNull();
});

test('a resolved conversation keeps assign, follow-up and mark unread beside reopen, and assigning keeps it resolved', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558114', ConversationStatus::Resolved);

    $page = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'resolved', 'conversation' => $conversation->id]))
        ->assertOk()
        ->getContent();

    foreach (['menu', 'rail'] as $variant) {
        $start = strpos($page, 'data-comms-work-actions="'.$variant.'"');
        $controls = substr($page, (int) $start, 9000);

        expect($start)->not->toBeFalse()
            ->and($controls)->toContain('Reopen')
            ->toContain('Assign to me')
            ->toContain('Follow up on')
            ->toContain('data-comms-work-unread')
            ->not->toContain('name="action" value="resolve"');
    }

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), ['action' => 'assign', 'assign_to' => 'me', 'filter' => 'resolved'])
        ->assertSessionHas('status', 'Assigned.');

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Resolved)
        ->and($conversation->owned_by_user_id)->toBe($advisor->id);
});

test('the context lane shows both conversation and main phones without redundant labels', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $pair = function (string $mainPhone, string $conversationPhone): Conversation {
        $customer = Customer::query()->create(['first_name' => 'Two', 'last_name' => 'Numbers', 'phone' => $mainPhone]);
        $conversation = workspaceConversationFixture($conversationPhone);
        $participant = ConversationParticipant::query()->create([
            'conversation_id' => $conversation->id,
            'participant_type' => ConversationParticipantType::Customer,
            'customer_id' => $customer->id,
        ]);
        app(ConversationLinker::class)->link($conversation, $customer);
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'From my work phone',
            'occurred_at' => now(),
        ]);

        return $conversation;
    };

    $other = $pair('7195558201', '7195558202');
    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $other->id]))
        ->assertOk()
        ->assertSeeInOrder(['(719) 555-8202', '(719) 555-8201'], false)
        ->assertSee('data-comms-context-thread-phone', false)
        ->assertSee('data-comms-context-primary-phone', false)
        ->assertDontSee('>This conversation</', false)
        ->assertDontSee('>Main phone</', false)
        ->assertDontSee('>Phones</', false)
        ->assertDontSee('>Texting</', false)
        ->assertDontSee('Texting allowed', false);

    $same = $pair('7195558203', '7195558203');
    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $same->id]))
        ->assertOk()
        ->assertSee('(719) 555-8203', false)
        ->assertDontSee('data-comms-context-primary-phone', false)
        ->assertDontSee('data-comms-context-thread-phone', false)
        ->assertDontSee('Main phone', false);
});

test('a workspace action answered in place says whether the conversation stays in the lane being worked', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $work = fn (Conversation $conversation, array $data) => $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), $data + [
            'filter' => 'needs',
            'posture_changed_at' => $conversation->fresh()->posture_changed_at?->toIso8601String(),
        ]);

    $resolved = workspaceConversationFixture('7195558301');
    $work($resolved, ['action' => 'resolve'])
        ->assertOk()
        ->assertJson(['ok' => true, 'action' => 'resolve', 'lane' => 'resolved', 'in_list' => false, 'leave' => false]);
    expect($resolved->fresh()->status)->toBe(ConversationStatus::Resolved);

    $assigned = workspaceConversationFixture('7195558302');
    $work($assigned, ['action' => 'assign', 'assign_to' => 'me'])
        ->assertOk()
        ->assertJson(['ok' => true, 'lane' => 'needs', 'in_list' => true]);
    $work($assigned, ['action' => 'assign', 'assign_to' => 'unassign', 'owner' => 'mine'])
        ->assertOk()
        ->assertJson(['ok' => true, 'lane' => 'needs', 'in_list' => false]);

    $followed = workspaceConversationFixture('7195558303');
    $work($followed, ['action' => 'follow_up'])
        ->assertOk()
        ->assertJson(['lane' => 'waiting', 'in_list' => false]);
    $work($followed->fresh(), ['action' => 'resolve', 'filter' => 'waiting'])
        ->assertOk()
        ->assertJson(['lane' => 'resolved', 'in_list' => false]);

    $reopened = workspaceConversationFixture('7195558304', ConversationStatus::Resolved);
    $work($reopened, ['action' => 'reopen', 'filter' => 'resolved'])
        ->assertOk()
        ->assertJson(['lane' => 'needs', 'in_list' => false]);

    $unread = workspaceConversationFixture('7195558305');
    $work($unread, ['action' => 'unread'])
        ->assertOk()
        ->assertJson(['ok' => true, 'action' => 'unread', 'in_list' => true, 'leave' => true]);
});

test('a workspace action on a conversation someone else just changed is refused and changes nothing', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = workspaceConversationFixture('7195558306');
    $conversation->forceFill(['posture_changed_at' => now()])->save();

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'needs',
            'posture_changed_at' => now()->subHour()->toIso8601String(),
        ])
        ->assertStatus(409)
        ->assertJson(['ok' => false]);

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Open);
});

test('the workspace fragment carries the lane counts so they change without reloading the page', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    workspaceConversationFixture('7195558307');
    workspaceConversationFixture('7195558308', ConversationStatus::Resolved);

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', ['section' => 'inbox', 'filter' => 'needs']))
        ->assertOk()
        ->json();

    $text = preg_replace('/\s+/', ' ', strip_tags($payload['nav']));

    expect($payload['nav'])->toContain('data-comms-filters-menu')
        ->and($payload['nav'])->toContain('data-comms-channel-nav')
        ->and($text)->toContain('Needs attention')
        ->and($text)->toContain('Resolved');
});

function workspaceConversationFixture(string $phone, ConversationStatus $status = ConversationStatus::Open): Conversation
{
    return Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => $status,
    ]);
}
