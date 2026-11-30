<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationNoteMention;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\StaffNotification;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderCommunicationsDeepLink;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function teamCommsFixture(): array
{
    $advisor = User::factory()->create(['name' => 'Ada Advisor'])->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create(['name' => 'Ty Tech'])->assignRole(ArkRole::Technician->value);
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Customer',
        'phone' => '7195550188',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Noise',
        'opened_at' => now()->subHour(),
    ]);
    $sibling = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Other visit',
        'opened_at' => now()->subDay(),
    ]);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195550188',
        'status' => ConversationStatus::Open,
    ]);
    ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
        'display_name' => 'Pat Customer',
    ]);
    app(ConversationLinker::class)->linkRepairOrderContext($conversation, $repairOrder);

    return compact('advisor', 'technician', 'customer', 'repairOrder', 'sibling', 'conversation');
}

test('first RO team note can mention staff before any conversation exists', function (): void {
    $advisor = User::factory()->create(['name' => 'Ada Advisor'])->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create(['name' => 'Ty Tech'])->assignRole(ArkRole::Technician->value);
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Customer',
        'phone' => '7195550199',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2020,
        'make' => 'Toyota',
        'model' => 'Corolla',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Rattle',
        'opened_at' => now()->subHour(),
        'assigned_technician_id' => $technician->id,
    ]);

    expect(Conversation::query()->count())->toBe(0);

    $picker = $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.communications.mentionable-staff', $repairOrder))
        ->assertOk()
        ->json('staff');

    expect(collect($picker)->pluck('id'))->toContain($technician->id);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.communications.internal-note', $repairOrder), [
            'body' => 'Ty, first note on a brand-new RO.',
            'mentioned_user_ids' => [$technician->id],
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->latest('id')->first();
    expect(Conversation::query()->count())->toBe(1)
        ->and($message)->not->toBeNull()
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Internal)
        ->and((int) ($message->metadata['repair_order_id'] ?? 0))->toBe($repairOrder->id)
        ->and(ConversationNoteMention::query()->where('mentioned_user_id', $technician->id)->exists())->toBeTrue()
        ->and(StaffNotification::query()->where('user_id', $technician->id)->where('kind', 'mention')->exists())->toBeTrue();
});

test('advisor posts RO team note with mention without sending SMS', function (): void {
    extract(teamCommsFixture());

    $beforeMessages = ConversationMessage::query()->count();

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.communications.internal-note', $repairOrder), [
            'body' => 'Ty, please look at the brake pads on this visit.',
            'mentioned_user_ids' => [$technician->id],
            'conversation_id' => $conversation->id,
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->latest('id')->first();

    expect(ConversationMessage::query()->count())->toBe($beforeMessages + 1)
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Internal)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Internal)
        ->and($message->body)->toContain('brake pads')
        ->and((int) ($message->metadata['repair_order_id'] ?? 0))->toBe($repairOrder->id)
        ->and(ConversationNoteMention::query()->where('mentioned_user_id', $technician->id)->exists())->toBeTrue()
        ->and(StaffNotification::query()->where('user_id', $technician->id)->where('kind', 'mention')->exists())->toBeTrue();
});

test('RO-tagged team note appears on the intended RO timeline only', function (): void {
    extract(teamCommsFixture());

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.communications.internal-note', $repairOrder), [
            'body' => 'Only for this RO.',
            'conversation_id' => $conversation->id,
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->latest('id')->first();
    $timeline = app(\App\Ark\Operations\Conversations\ConversationTimeline::class);

    expect($timeline->forRepairOrder($repairOrder, 20)->pluck('id'))->toContain($message->id)
        ->and($timeline->forRepairOrder($sibling, 20)->pluck('id'))->not->toContain($message->id);
});

test('mention notification deep link prefers the repair order communications tab', function (): void {
    extract(teamCommsFixture());

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.communications.internal-note', $repairOrder), [
            'body' => '@Ty need eyes',
            'mentioned_user_ids' => [$technician->id],
            'conversation_id' => $conversation->id,
        ])
        ->assertRedirect();

    $notification = StaffNotification::query()->where('user_id', $technician->id)->latest('id')->first();
    expect($notification)->not->toBeNull();

    $url = app(RepairOrderCommunicationsDeepLink::class)->forNotification($notification);
    expect($url)->toContain('/app/repair-orders/'.$repairOrder->id)
        ->and($url)->toContain('comms_mode=team')
        ->and($url)->toContain('message=')
        ->and($url)->toContain('#comms');

    $response = $this->actingAs($technician)
        ->from(route('operations.staff-notifications.index'))
        ->post(route('operations.staff-notifications.read', $notification));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/app/repair-orders/'.$repairOrder->id)
        ->and($response->headers->get('Location'))->toContain('comms_mode=team')
        ->and($response->headers->get('Location'))->toContain('#comms');
});

test('assigned technician can post the first RO team note without a pre-existing conversation', function (): void {
    $technician = User::factory()->create(['name' => 'Ty Tech'])->assignRole(ArkRole::Technician->value);
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Customer',
        'phone' => '7195550177',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Ford',
        'model' => 'Focus',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Whine',
        'opened_at' => now()->subHour(),
        'assigned_technician_id' => $technician->id,
    ]);

    expect(Conversation::query()->count())->toBe(0)
        ->and($technician->can(\App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value))->toBeFalse();

    $this->actingAs($technician)
        ->post(route('operations.repair-orders.communications.internal-note', $repairOrder), [
            'body' => 'Starting the team thread from the bay.',
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->latest('id')->first();
    expect($message)->not->toBeNull()
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Internal)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Internal)
        ->and((int) ($message->metadata['repair_order_id'] ?? 0))->toBe($repairOrder->id);
});

test('technician RO team note stays internal and does not grant customer SMS powers', function (): void {
    extract(teamCommsFixture());
    $repairOrder->update(['assigned_technician_id' => $technician->id]);

    $this->actingAs($technician)
        ->post(route('operations.repair-orders.communications.internal-note', $repairOrder), [
            'body' => 'Internal only',
            'conversation_id' => $conversation->id,
        ])
        ->assertRedirect();

    $message = ConversationMessage::query()->latest('id')->first();
    expect($message)->not->toBeNull()
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Internal)
        ->and($message->direction)->toBe(OperationalCommunicationDirection::Internal);

    $this->actingAs($technician)
        ->post(route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder))
        ->assertForbidden();
});

test('RO communications tab exposes customer team and all modes', function (): void {
    extract(teamCommsFixture());

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.workspace-tabs.show', [
            'repairOrder' => $repairOrder,
            'tab' => 'comms',
            'comms_mode' => 'team',
        ]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-ro-comms-mode-tab="customer"')
        ->and($html)->toContain('data-ro-comms-mode-tab="team"')
        ->and($html)->toContain('data-ro-comms-mode-tab="all"')
        ->and($html)->toContain('Post Internal Note')
        ->and($html)->toContain('Staff only');
});
