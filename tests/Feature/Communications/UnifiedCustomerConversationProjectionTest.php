<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceListDedupe;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\UnifiedCustomerConversationProjection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMessage;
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
    $this->advisor = User::factory()->create();
    $this->advisor->assignRole(ArkRole::Advisor->value);
});

/**
 * Conti-style fixture: one customer, phone + email endpoints, shared RO, paired review send, a call.
 *
 * @return array{customer: Customer, phone: Conversation, email: Conversation, repairOrder: RepairOrder, call: CallSession}
 */
function contiStyleFixture(User $advisor): array
{
    $customer = Customer::query()->create([
        'first_name' => 'Richard',
        'last_name' => 'Conti',
        'phone' => '7195554524',
        'email' => 'rconti.fixture@example.com',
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
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Conti fixture visit',
    ]);

    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195554524',
        'status' => ConversationStatus::Open,
    ]);
    $email = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'rconti.fixture@example.com',
        'status' => ConversationStatus::Open,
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
    }

    ConversationParticipant::query()->create([
        'conversation_id' => $phone->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
        'display_name' => 'Richard Conti',
    ]);

    $recorder = app(ConversationRecorder::class);
    $advisorParticipant = ConversationParticipant::query()->create([
        'conversation_id' => $phone->id,
        'participant_type' => ConversationParticipantType::Advisor,
        'user_id' => $advisor->id,
        'display_name' => $advisor->name,
    ]);

    $recorder->record(
        $phone,
        $advisorParticipant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Outbound,
        'SMS check-in',
        metadata: ['repair_order_id' => $repairOrder->id, 'twilio_message_sid' => 'SMfixture1'],
        occurredAt: Carbon::parse('2026-11-20 18:00:00'),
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
        'Email estimate',
        metadata: ['repair_order_id' => $repairOrder->id],
        occurredAt: Carbon::parse('2026-11-20 18:05:00'),
    );

    $pairedAt = Carbon::parse('2026-11-30 23:20:59');
    $recorder->record(
        $phone,
        $advisorParticipant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Outbound,
        'Please leave a review',
        metadata: [
            'kind' => 'review_request',
            'review_url' => 'https://example.test/review',
            'repair_order_id' => $repairOrder->id,
            'twilio_message_sid' => 'SMfixture-review',
        ],
        occurredAt: $pairedAt,
    );
    $recorder->record(
        $email,
        ConversationParticipant::query()->where('conversation_id', $email->id)->first(),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Outbound,
        'Please leave a review (email)',
        metadata: [
            'kind' => 'review_request',
            'review_url' => 'https://example.test/review',
            'repair_order_id' => $repairOrder->id,
            'recipient_email' => 'rconti.fixture@example.com',
        ],
        occurredAt: $pairedAt,
    );

    $call = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAfixture-conti',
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

    return compact('customer', 'phone', 'email', 'repairOrder', 'call');
}

test('Conti-style endpoints stay distinct while the unified timeline includes SMS email and call once', function (): void {
    $fixture = contiStyleFixture($this->advisor);
    $projection = app(UnifiedCustomerConversationProjection::class);

    $endpoints = $projection->endpointsForCustomer($fixture['customer']);
    // Continuity: historical phone/email rows remain; customer hub is preferred primary without promoting them.
    expect($endpoints)->toHaveCount(3)
        ->and($endpoints->pluck('contact_surface')->map(fn ($s) => $s->value)->all())
        ->toContain(ConversationContactSurface::Customer->value, ConversationContactSurface::Phone->value, ConversationContactSurface::Email->value)
        ->and($endpoints->pluck('id')->all())
        ->toContain($fixture['phone']->id, $fixture['email']->id)
        ->and($endpoints->first(fn ($c) => $c->contact_surface === ConversationContactSurface::Customer)?->customer_id)
        ->toBe($fixture['customer']->id);

    expect(Conversation::query()->find($fixture['phone']->id)?->contact_surface)->toBe(ConversationContactSurface::Phone)
        ->and(Conversation::query()->find($fixture['email']->id)?->contact_surface)->toBe(ConversationContactSurface::Email);

    $events = $projection->forCustomer($fixture['customer'], 50);
    $keys = $events->map(fn ($e) => $e->key ?? ($e->sourceId ?? null))->filter()->values();

    $smsBodies = ConversationMessage::query()->where('conversation_id', $fixture['phone']->id)->pluck('body');
    $emailBodies = ConversationMessage::query()->where('conversation_id', $fixture['email']->id)->pluck('body');

    expect($smsBodies)->toContain('Please leave a review')
        ->and($emailBodies)->toContain('Please leave a review (email)')
        ->and($events->count())->toBeGreaterThanOrEqual(5);

    // Paired review messages remain on their own endpoint conversations.
    expect(ConversationMessage::query()->where('conversation_id', $fixture['phone']->id)->count())->toBe(2)
        ->and(ConversationMessage::query()->where('conversation_id', $fixture['email']->id)->count())->toBe(2);

    $roEvents = $projection->forRepairOrder($fixture['repairOrder'], 50);
    expect($roEvents->count())->toBeGreaterThanOrEqual(4);

    $targets = $projection->composeTargets($fixture['customer'], $fixture['phone']);
    expect(collect($targets)->pluck('channel')->all())->toBe(['sms', 'email'])
        ->and(collect($targets)->firstWhere('channel', 'sms')['conversation_id'])->toBe($fixture['phone']->id)
        ->and(collect($targets)->firstWhere('channel', 'sms')['selected'])->toBeTrue()
        ->and(collect($targets)->firstWhere('channel', 'email')['conversation_id'])->toBe($fixture['email']->id)
        ->and(collect($targets)->firstWhere('channel', 'email')['selected'])->toBeTrue();
});

test('Inbox list dedupe groups Conti SMS and email into one row with channel badges', function (): void {
    $fixture = contiStyleFixture($this->advisor);

    // Alternative A Stage 2: CommunicationsWorkspaceListDedupe is a pass-through under
    // canonical authority — collapsing sibling endpoint keys is no longer its job.
    // Prior expectation (ListDedupe collapses phone+email into one row with channel_badges)
    // is retired. One Conti discussion comes from authorities() after hub adoption; SMS/Email
    // badges attach on the authority list row from redirected endpoint surfaces.
    app(\App\Ark\Operations\Conversations\ConversationResolver::class)->forCustomer($fixture['customer']);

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

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $this->advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
    );
    $contiRows = collect($workspace['list_items'] ?? [])
        ->filter(fn (array $item): bool => str_contains((string) ($item['headline'] ?? ''), 'Conti'))
        ->values();

    expect($contiRows)->toHaveCount(1)
        ->and($contiRows->first()['channel_badges'] ?? [])->toEqualCanonicalizing(['SMS', 'Email'])
        ->and($contiRows->first()['grouped'] ?? false)->toBeTrue();
});

test('shared phone between two customers does not collapse into one discussion', function (): void {
    $a = Customer::query()->create(['first_name' => 'Ada', 'last_name' => 'One', 'phone' => '7195551001']);
    $b = Customer::query()->create(['first_name' => 'Bea', 'last_name' => 'Two', 'phone' => '7195551001']);

    $items = [
        [
            'key' => 'conversation:1',
            'kind' => 'conversation',
            'customer_id' => $a->id,
            'normalized_phone' => '7195551001',
            'channel' => 'sms',
            'channel_text' => 'SMS',
            'sort_at' => '2026-11-01T00:00:00+00:00',
        ],
        [
            'key' => 'conversation:2',
            'kind' => 'conversation',
            'customer_id' => $b->id,
            'normalized_phone' => '7195551001',
            'channel' => 'sms',
            'channel_text' => 'SMS',
            'sort_at' => '2026-11-02T00:00:00+00:00',
        ],
    ];

    $grouped = app(CommunicationsWorkspaceListDedupe::class)->dedupe($items);

    expect($grouped)->toHaveCount(2);
});

test('opening either Conti endpoint exposes compose targets for SMS and email destinations', function (): void {
    $fixture = contiStyleFixture($this->advisor);
    $this->actingAs($this->advisor);

    $thread = (new \ReflectionClass(CommunicationsWorkspaceProjection::class))
        ->getMethod('conversationThread');
    $thread->setAccessible(true);
    $payload = $thread->invoke(
        app(CommunicationsWorkspaceProjection::class),
        (int) $fixture['email']->id,
        'inbox',
    );

    expect($payload)->not->toBeNull()
        ->and($payload['composer']['sms_conversation']->id)->toBe($fixture['phone']->id)
        ->and($payload['composer']['sms_unavailable'] ?? null)
        ->not->toBe('This conversation is by email. Text the customer from the Customer panel.')
        ->and(collect($payload['composer']['compose_targets'])->pluck('channel')->all())->toBe(['sms', 'email'])
        ->and($payload['channel_badges'])->toEqualCanonicalizing(['SMS', 'Email']);
});

test('opened secondary phone stays selected when the customer has two phone endpoints', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Multi',
        'last_name' => 'Phone',
        'phone' => '7195552001',
        'email' => 'multi.phone@example.test',
    ]);
    $primary = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195552001',
        'status' => ConversationStatus::Open,
    ]);
    $secondary = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195552002',
        'status' => ConversationStatus::Open,
    ]);
    foreach ([$primary, $secondary] as $endpoint) {
        ConversationLink::query()->create([
            'conversation_id' => $endpoint->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
    }

    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($customer, $secondary);

    $sms = collect($targets)->where('channel', 'sms');
    expect($sms)->toHaveCount(2)
        ->and($sms->firstWhere('conversation_id', $secondary->id)['selected'])->toBeTrue()
        ->and($sms->firstWhere('conversation_id', $primary->id)['selected'])->toBeFalse()
        ->and($sms->every(fn (array $t): bool => empty($t['requires_selection'])))->toBeTrue();
});

test('ambiguous same-channel endpoints without an opened match require explicit selection', function (): void {
    // Customer primary phone does not match either linked phone endpoint — opening email
    // leaves SMS destination ambiguous until the advisor chooses.
    $customer = Customer::query()->create([
        'first_name' => 'Ambiguous',
        'last_name' => 'Phones',
        'phone' => '7195553099',
        'email' => 'keep@example.test',
    ]);
    $email = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'keep@example.test',
        'status' => ConversationStatus::Open,
    ]);
    $phoneA = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553001',
        'status' => ConversationStatus::Open,
    ]);
    $phoneB = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553002',
        'status' => ConversationStatus::Open,
    ]);
    foreach ([$email, $phoneA, $phoneB] as $endpoint) {
        ConversationLink::query()->create([
            'conversation_id' => $endpoint->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
    }

    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($customer, $email);
    $sms = collect($targets)->where('channel', 'sms');

    expect($sms)->toHaveCount(2)
        ->and($sms->every(fn (array $t): bool => empty($t['selected'])))->toBeTrue()
        ->and($sms->every(fn (array $t): bool => ! empty($t['requires_selection'])))->toBeTrue()
        ->and(collect($targets)->firstWhere('channel', 'email')['selected'])->toBeTrue();
});

test('forged conversation id is rejected for outbound SMS', function (): void {
    $owner = Customer::query()->create(['first_name' => 'Own', 'last_name' => 'Er', 'phone' => '7195554001']);
    $other = Customer::query()->create(['first_name' => 'Oth', 'last_name' => 'Er', 'phone' => '7195554002']);
    $foreign = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195554002',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $foreign->id,
        'linkable_type' => $other->getMorphClass(),
        'linkable_id' => $other->id,
    ]);

    expect(fn () => app(UnifiedCustomerConversationProjection::class)
        ->assertSendableEndpoint($owner, $foreign, 'sms'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('SMS-only and email-only customers are not forced into multi-channel grouping', function (): void {
    $smsOnly = [
        [
            'key' => 'conversation:10',
            'kind' => 'conversation',
            'customer_id' => 99,
            'normalized_phone' => '7195559999',
            'channel' => 'sms',
            'channel_text' => 'SMS',
            'sort_at' => '2026-11-01T00:00:00+00:00',
        ],
    ];
    $emailOnly = [
        [
            'key' => 'conversation:11',
            'kind' => 'conversation',
            'customer_id' => 100,
            'channel' => 'email',
            'channel_text' => 'Email',
            'sort_at' => '2026-11-01T00:00:00+00:00',
        ],
    ];

    $dedupe = app(CommunicationsWorkspaceListDedupe::class);

    expect($dedupe->dedupe($smsOnly))->toHaveCount(1)
        ->and($dedupe->dedupe($smsOnly)[0]['grouped'] ?? false)->toBeFalse()
        ->and($dedupe->dedupe($emailOnly))->toHaveCount(1)
        ->and($dedupe->dedupe($emailOnly)[0]['grouped'] ?? false)->toBeFalse();
});
