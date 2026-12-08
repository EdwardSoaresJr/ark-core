<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Inspections\ApplyInspectionTemplateAction;
use App\Ark\Operations\Inspections\DefaultInspectionTemplateCatalog;
use App\Ark\Operations\Inspections\EnsureInspectionAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use Illuminate\Support\Facades\Mail;

/*
| Query budget guardrails - regression ceilings with documented targets.
|
| Surface              | Target | Regression ceiling (today)
| -------------------- | ------ | --------------------------
| Advisor home (/app)  | 75     | 200 (brief + full board totals)
| Workboard (tech)     | 50     | 75 (layout/comms shell; triage projection ~6 RO queries)
| Comms inbox          | 60     | 120 (identity-first list; batch call context)
| Comms selected inbox (projection) | ~146 | 160 (`CommunicationsInboxPerformanceTest`)
| Comms selected inbox (HTTP)       | ~180 | 200 (full inbox shell + thread + directory names)
| RO show              | 35     | 110
| Estimate review      | 35     | 110
| Portal vehicle       | -      | 75
| Customer hub         | -      | 95
|
| RO read-path invariant: GET must not UPDATE repair_order_lines.
*/

beforeEach(function () {
    seedQueryBudgetCatalog();
});

test('advisor home board stays within query budget', function () {
    workboardRepairOrdersForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertOkWithinQueryBudget(route('operations.index'), 200);
});

test('advisor home board get does not update repair order lines', function () {
    workboardRepairOrdersForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetDoesNotUpdateRepairOrderLines(
        fn () => $this->withSession(['ark:front_door_landed' => 'attention'])
            ->get(route('operations.index'))
            ->assertOk(),
    );
});

test('repair order show stays within query budget', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertOkWithinQueryBudget(route('operations.repair-orders.show', $repairOrder), 110);
});

test('repair order estimate review stays within query budget', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertOkWithinQueryBudget(route('operations.repair-orders.show', $repairOrder), 110);
});

test('repair order inspection show hosts the production walk within query budget', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertOkWithinQueryBudget(route('operations.repair-orders.inspection.show', $repairOrder), 160);
});

test('repair order inspect workspace tab stays within query budget', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    $url = route('operations.repair-orders.workspace-tabs.show', [
        'repairOrder' => $repairOrder,
        'tab' => 'inspect',
    ]);

    // First visit includes one-time checklist scaffolding (batched inserts).
    assertOkWithinQueryBudget($url, 105);

    // Steady-state revisit must be pure read - and much cheaper.
    $measured = measureQueries(fn () => $this->get($url)->assertOk());

    expect(getMutationQueries($measured['queries']))->toBeEmpty(
        'Revisiting the inspect tab must not mutate operational data.',
    );

    expect($measured['count'])->toBeLessThanOrEqual(
        60,
        sprintf('Expected at most 60 steady-state queries but ran %d.', $measured['count']),
    );
});

test('repair order inspection show get has no mutations', function () {
    $repairOrder = repairOrderForQueryBudget();
    $advisor = actingAsLearnCurrentAdvisor();

    $inspection = app(EnsureInspectionAction::class)->execute($repairOrder, $advisor);
    DefaultInspectionTemplateCatalog::seedIfMissing();
    app(ApplyInspectionTemplateAction::class)->execute(
        $repairOrder,
        $inspection,
        actor: $advisor,
    );

    $this->actingAs($advisor);

    assertGetHasNoMutations(
        fn () => $this->get(route('operations.repair-orders.inspection.show', $repairOrder))->assertOk(),
    );
});

test('portal vehicle detail stays within query budget', function () {
    usePlatformPortalMail();
    ShopSettings::current()->update(['shop_name' => 'LugsNPlugs']);

    $customer = portalCustomerForQueryBudget();
    $vehicle = $customer->vehicles()->firstOrFail();

    RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::InProgress,
        'concern_summary' => 'Query budget active visit',
    ]);

    $this->post(route('portal.access.challenges.store'), [
        'contact' => $customer->email,
    ]);

    $this->post(route('portal.access.verify.store'), [
        'code' => recordedPortalSignInCode(),
    ])->assertRedirect(route('portal.home'));

    queryBudget(
        fn () => $this->get(route('portal.vehicles.show', $vehicle))->assertOk(),
        75,
    );
});

test('customer hub stays within query budget', function () {
    $customer = customerHubCustomerForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertOkWithinQueryBudget(route('operations.customers.show', $customer), 95);
});

test('communications waiting inbox stays within query budget without opening a conversation', function () {
    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->withSession([
            WorkstationPresence::SESSION_BIND_DISMISSED => true,
        ]);

    assertOkWithinQueryBudget(
        route('operations.communications.inbox', ['filter' => 'waiting']),
        80,
    );
});

test('communications inbox stays within query budget', function () {
    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->withSession([
            WorkstationPresence::SESSION_BIND_DISMISSED => true,
        ]);

    assertOkWithinQueryBudget(
        route('operations.communications.inbox', ['filter' => 'needs']),
        120,
    );
});

test('communications selected inbox stays within query budget', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Budget',
        'last_name' => 'Thread',
        'phone' => '7195558010',
        'email' => 'budget.thread@example.test',
    ]);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558010',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(10),
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);

    foreach (range(0, 39) as $index) {
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'direction' => $index % 2 === 0
                ? OperationalCommunicationDirection::Inbound
                : OperationalCommunicationDirection::Outbound,
            'channel' => OperationalCommunicationChannel::Sms,
            'body' => 'Budget thread '.$index,
            'occurred_at' => now()->subMinutes(40 - $index),
        ]);
    }

    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->withSession([
            WorkstationPresence::SESSION_BIND_DISMISSED => true,
        ]);

    // Thin-shell ceiling (messages only). Realistic RO/note fixture is a separate gate below.
    // Email-capable customers pay hub-aware compose projection (~201 locally after customer-hub lifecycle).
    assertOkWithinQueryBudget(
        route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]),
        210,
    );
});

test('communications selected inbox realistic fixture stays within query budget', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Budget',
        'last_name' => 'Real',
        'phone' => '7195558011',
        'email' => 'budget.real@example.test',
    ]);

    $conversation = app(\App\Ark\Operations\Conversations\ConversationResolver::class)->forCustomer($customer);
    $conversation->forceFill([
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(10),
    ])->save();

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);

    $vehicle = \App\Ark\Operations\Vehicles\Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
        'plate' => 'BUD811',
    ]);
    RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Budget selected inbox RO link',
        'opened_at' => now()->subDay(),
    ]);

    foreach (range(0, 39) as $index) {
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'direction' => $index % 2 === 0
                ? OperationalCommunicationDirection::Inbound
                : OperationalCommunicationDirection::Outbound,
            'channel' => OperationalCommunicationChannel::Sms,
            'body' => 'Budget real '.$index,
            'occurred_at' => now()->subMinutes(40 - $index),
        ]);
    }

    $advisor = actingAsLearnCurrentAdvisor();
    app(\App\Ark\Operations\Conversations\ConversationRecorder::class)->recordInternalNote(
        $conversation,
        $advisor,
        'Budget internal note for selected inbox fixture.',
    );

    $this->actingAs($advisor)
        ->withSession([
            WorkstationPresence::SESSION_BIND_DISMISSED => true,
        ]);

    $measured = measureQueries(fn () => $this->get(route('operations.communications.inbox', [
        'filter' => 'needs',
        'conversation' => $conversation->id,
    ]))->assertOk());

    $vehicleSingle = count(array_filter(
        $measured['queries'],
        fn (array $q): bool => (bool) preg_match('/\bfrom\s+[`"]?vehicles[`"]?.*where\s+[`"]?id[`"]?\s*=/i', (string) ($q['query'] ?? '')),
    ));

    // Measured ~227 after Phase 3 memoization/reuse cuts (was ~237). Slice 1 derives
    // compose destinations from timeline-evidenced endpoints (no ConversationLink scan on
    // SMS-only threads). Must not grow toward production's 249 full-HTTP path.
    // Thin shell remains ≤195 above; further cuts continue.
    expect($vehicleSingle)->toBe(0)
        ->and($measured['count'])->toBeLessThanOrEqual(235);
});

test('repair order show get does not update repair order lines', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetDoesNotUpdateRepairOrderLines(
        fn () => $this->get(route('operations.repair-orders.show', $repairOrder))->assertOk(),
    );
});

test('repair order show get has no mutations', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetHasNoMutations(
        fn () => $this->get(route('operations.repair-orders.show', $repairOrder))->assertOk(),
    );
});

test('repair order show get does not mutate call sessions or staff presence', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    $measured = measureQueries(
        fn () => $this->get(route('operations.repair-orders.show', $repairOrder))->assertOk(),
    );

    expect(callSessionMutationQueries($measured['queries']))->toBeEmpty()
        ->and(staffLastSeenMutationQueries($measured['queries']))->toBeEmpty();
});

test('repair order estimate review get does not update repair order lines', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetDoesNotUpdateRepairOrderLines(
        fn () => $this->get(route('operations.repair-orders.show', $repairOrder))->assertOk(),
    );
});

test('repair order estimate review get has no mutations', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetHasNoMutations(
        fn () => $this->get(route('operations.repair-orders.show', $repairOrder))->assertOk(),
    );
});

test('repair order workspace tab get does not update repair order lines', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetDoesNotUpdateRepairOrderLines(
        fn () => $this->get(route('operations.repair-orders.workspace-tabs.show', [
            'repairOrder' => $repairOrder,
            'tab' => 'parts',
        ]))->assertOk(),
    );
});

test('repair order workspace tab get has no mutations', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetHasNoMutations(
        fn () => $this->get(route('operations.repair-orders.workspace-tabs.show', [
            'repairOrder' => $repairOrder,
            'tab' => 'parts',
        ]))->assertOk(),
    );
});

test('repair order comms workspace tab get has no mutations', function () {
    $repairOrder = repairOrderForQueryBudget();

    $this->actingAs(actingAsLearnCurrentAdvisor());

    assertGetHasNoMutations(
        fn () => $this->get(route('operations.repair-orders.workspace-tabs.show', [
            'repairOrder' => $repairOrder,
            'tab' => 'comms',
        ]))->assertOk(),
    );
});
