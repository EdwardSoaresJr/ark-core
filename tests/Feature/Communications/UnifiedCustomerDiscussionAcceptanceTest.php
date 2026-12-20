<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceListDedupe;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\UnifiedCustomerConversationProjection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create(['name' => 'Slice1 Advisor']);
    $this->advisor->assignRole(ArkRole::Advisor->value);
});

/**
 * Authenticated Conti-style workspace fixture for Slice 1 smoke acceptance.
 *
 * @return array{customer: Customer, phone: Conversation, email: Conversation, repairOrder: RepairOrder}
 */
function slice1AcceptanceFixture(User $advisor): array
{
    $customer = Customer::query()->create([
        'first_name' => 'Richard',
        'last_name' => 'Conti',
        'phone' => '7195554524',
        'email' => 'rconti.slice1@example.test',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Slice 1 acceptance visit',
        'opened_at' => now()->subDay(),
    ]);

    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195554524',
        'status' => ConversationStatus::Open,
        'waiting_on' => \App\Ark\Operations\Conversations\ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(5),
    ]);
    $email = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'rconti.slice1@example.test',
        'status' => ConversationStatus::Open,
        'waiting_on' => \App\Ark\Operations\Conversations\ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(4),
    ]);

    foreach ([$phone, $email] as $conversation) {
        ConversationLink::query()->create([
            'conversation_id' => $conversation->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
        ConversationLink::query()->create([
            'conversation_id' => $conversation->id,
            'linkable_type' => $repairOrder->getMorphClass(),
            'linkable_id' => $repairOrder->id,
        ]);
        ConversationParticipant::query()->create([
            'conversation_id' => $conversation->id,
            'participant_type' => ConversationParticipantType::Customer,
            'customer_id' => $customer->id,
            'display_name' => 'Richard Conti',
        ]);
    }

    $recorder = app(ConversationRecorder::class);
    $advisorParticipant = ConversationParticipant::query()->create([
        'conversation_id' => $phone->id,
        'participant_type' => ConversationParticipantType::Advisor,
        'user_id' => $advisor->id,
        'display_name' => $advisor->name,
    ]);

    $recorder->record(
        $phone,
        ConversationParticipant::query()->where('conversation_id', $phone->id)
            ->where('participant_type', ConversationParticipantType::Customer)->first(),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Is the Civic ready?',
        occurredAt: Carbon::parse('2026-11-30 16:00:00'),
    );
    $recorder->record(
        $phone,
        $advisorParticipant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Outbound,
        'Please leave a review',
        metadata: [
            'kind' => 'review_request',
            'repair_order_id' => $repairOrder->id,
            'twilio_message_sid' => 'SMslice1-review-sms',
        ],
        occurredAt: Carbon::parse('2026-11-30 23:20:59'),
    );
    $recorder->record(
        $email,
        ConversationParticipant::query()->create([
            'conversation_id' => $email->id,
            'participant_type' => ConversationParticipantType::System,
            'display_name' => 'Shop',
        ]),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Outbound,
        'Please leave a review (email)',
        metadata: [
            'kind' => 'review_request',
            'repair_order_id' => $repairOrder->id,
            'recipient_email' => 'rconti.slice1@example.test',
        ],
        occurredAt: Carbon::parse('2026-11-30 23:20:59'),
    );

    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAslice1-conti',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195554524',
        'to_number' => '+17195556227',
        'normalized_from' => '7195554524',
        'normalized_to' => '7195556227',
        'status' => CallSessionStatus::Completed,
        'customer_id' => $customer->id,
        'repair_order_id' => $repairOrder->id,
        'started_at' => Carbon::parse('2026-11-30 17:03:46'),
        'ended_at' => Carbon::parse('2026-11-30 17:08:00'),
    ]);

    app(\App\Ark\Operations\Conversations\ConversationWork::class)->markNeedsAttention($phone);
    app(\App\Ark\Operations\Conversations\ConversationWork::class)->markNeedsAttention($email);

    return compact('customer', 'phone', 'email', 'repairOrder');
}

test('authenticated Conti acceptance: one Inbox discussion with SMS and Email badges', function (): void {
    $fixture = slice1AcceptanceFixture($this->advisor);

    // Ensure customer hub adoption so phone/email are redirected storage (authorities() = one Conti row).
    app(\App\Ark\Operations\Conversations\ConversationResolver::class)->forCustomer($fixture['customer']);

    $html = $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('Richard Conti', false)
        ->getContent();

    $hubId = Conversation::query()
        ->where('customer_id', $fixture['customer']->id)
        ->where('contact_surface', ConversationContactSurface::Customer)
        ->value('id');
    expect($hubId)->not->toBeNull()
        ->and($html)->toContain('data-comms-row-key="conversation:'.$hubId.'"')
        // Multi-channel badges come from authority endpoint surfaces (not legacy ListDedupe).
        ->and($html)->toContain('data-comms-row-channel-badge')
        ->and($html)->toContain('>SMS</span>')
        ->and($html)->toContain('>Email</span>');

    // Redirected endpoint keys must not appear as additional Inbox rows.
    expect($html)->not->toContain('data-comms-row-key="conversation:'.$fixture['phone']->fresh()->id.'"')
        ->and($html)->not->toContain('data-comms-row-key="conversation:'.$fixture['email']->fresh()->id.'"');

    // ListDedupe under canonical authority is intentionally a pass-through; uniqueness is
    // authorities()-owned. Prior expectation that dedupe() collapses raw endpoint items is retired.
    $passthrough = app(CommunicationsWorkspaceListDedupe::class)->dedupe([
        [
            'key' => 'conversation:'.$fixture['phone']->id,
            'kind' => 'conversation',
            'customer_id' => $fixture['customer']->id,
            'channel' => 'sms',
            'channel_text' => 'SMS',
            'sort_at' => '2026-11-30T23:20:59+00:00',
        ],
        [
            'key' => 'conversation:'.$fixture['email']->id,
            'kind' => 'conversation',
            'customer_id' => $fixture['customer']->id,
            'channel' => 'email',
            'channel_text' => 'Email',
            'sort_at' => '2026-11-30T23:20:59+00:00',
        ],
    ]);
    expect($passthrough)->toHaveCount(2);
});

test('authenticated Conti acceptance: opening either endpoint shows unified destinations and history', function (): void {
    $fixture = slice1AcceptanceFixture($this->advisor);

    $phonePage = $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $fixture['phone']->id,
        ]))
        ->assertOk()
        ->assertSee('Is the Civic ready?', false)
        ->assertSee('Please leave a review', false)
        ->assertSee('Please leave a review (email)', false)
        ->assertSee('data-comms-compose-destination="sms"', false)
        ->assertSee('SMS to', false)
        ->getContent();

    expect($phonePage)->toContain('555-4524')
        ->and($phonePage)->not->toContain('data-comms-compose-destination-choice="sms"');

    $emailPage = $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $fixture['email']->id,
        ]))
        ->assertOk()
        ->assertSee('Is the Civic ready?', false)
        ->assertSee('Please leave a review (email)', false)
        ->assertSee('data-comms-compose-destination="sms"', false)
        ->assertSee('SMS to', false)
        ->getContent();

    expect($emailPage)
        ->not->toContain('data-comms-composer-unavailable="This conversation is by email. Text the customer from the Customer panel."');

    // Endpoint deep links remain conversation-scoped URLs.
    expect(route('operations.communications.inbox', ['conversation' => $fixture['phone']->id]))
        ->toContain('conversation='.$fixture['phone']->id)
        ->and(route('operations.communications.inbox', ['conversation' => $fixture['email']->id]))
        ->toContain('conversation='.$fixture['email']->id);
});

test('authenticated Conti acceptance: forged SMS endpoint is rejected server-side', function (): void {
    $fixture = slice1AcceptanceFixture($this->advisor);
    $foreign = Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'Person',
        'phone' => '7195559999',
    ]);
    $foreignPhone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195559999',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $foreignPhone->id,
        'linkable_type' => $foreign->getMorphClass(),
        'linkable_id' => $foreign->id,
    ]);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.customers.conversation-messages.store', $fixture['customer']), [
            'idempotency_key' => 'test-send-32',
            'channel' => 'sms',
            'body' => 'Should not send',
            'conversation_id' => $foreignPhone->id,
        ])
        ->assertStatus(422);

    expect(fn () => app(UnifiedCustomerConversationProjection::class)
        ->assertSendableEndpoint($fixture['customer'], $foreignPhone, 'sms'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('unused email endpoint without timeline activity stays reachable via customer workflow', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Unused',
        'last_name' => 'Email',
        'phone' => '7195558800',
        'email' => 'unused.email@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558800',
        'status' => ConversationStatus::Open,
    ]);
    $email = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'unused.email@example.test',
        'status' => ConversationStatus::Open,
    ]);
    foreach ([$phone, $email] as $conversation) {
        ConversationLink::query()->create([
            'conversation_id' => $conversation->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
    }
    ConversationParticipant::query()->create([
        'conversation_id' => $phone->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
        'display_name' => 'Unused Email',
    ]);
    app(ConversationRecorder::class)->record(
        $phone,
        ConversationParticipant::query()->where('conversation_id', $phone->id)->first(),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Only SMS so far',
        occurredAt: now()->subMinute(),
    );

    $thread = (new ReflectionClass(CommunicationsWorkspaceProjection::class))->getMethod('conversationThread');
    $thread->setAccessible(true);
    $payload = $thread->invoke(app(CommunicationsWorkspaceProjection::class), (int) $phone->id, 'inbox');

    // Phone-first threads still expose Email compose when a linked email endpoint matches the
    // customer's current address (hub-aware eligibility). Opening that endpoint remains reachable.
    $emailTargets = collect($payload['composer']['compose_targets'] ?? [])->where('channel', 'email');
    expect($emailTargets)->toHaveCount(1)
        ->and($emailTargets->first()['conversation_id'] ?? null)->toBe($email->id)
        ->and($emailTargets->first()['destination'] ?? null)->toBe('unused.email@example.test');

    // Customer record still exposes the authoritative email, and opening the email endpoint works.
    $this->actingAs($this->advisor)
        ->get(route('operations.customers.show', $customer))
        ->assertOk()
        ->assertSee('unused.email@example.test', false);

    $emailThread = $thread->invoke(app(CommunicationsWorkspaceProjection::class), (int) $email->id, 'inbox');
    expect($emailThread)->not->toBeNull()
        ->and(collect($emailThread['composer']['compose_targets'])->firstWhere('channel', 'email')['conversation_id'] ?? null)
        ->toBe($email->id);
});
