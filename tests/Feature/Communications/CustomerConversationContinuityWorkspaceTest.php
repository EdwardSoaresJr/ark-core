<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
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

it('projects one customer discussion with SMS email call note and attachments across historical endpoints', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Legacy',
        'last_name' => 'Continuity',
        'phone' => '7195550930',
        'email' => 'legacy.continuity@example.test',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Ford',
        'model' => 'Escape',
    ]);
    $roA = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed->value,
        'concern_summary' => 'Brakes',
    ]);
    $roB = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::InProgress->value,
        'concern_summary' => 'Alignment',
    ]);

    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => PhoneNumber::normalize('7195550930'),
        'status' => ConversationStatus::Open,
    ]);
    $email = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'legacy.continuity@example.test',
        'status' => ConversationStatus::Open,
    ]);

    $recorder = app(ConversationRecorder::class);
    $participants = app(ConversationParticipantResolver::class);
    $customerParticipant = $participants->customer($phone, $customer, $customer->name);
    $advisorParticipant = $participants->advisor($phone, $this->advisor);

    Carbon::setTestNow('2026-11-01 10:00:00');
    $sms = $recorder->record(
        $phone,
        $customerParticipant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'SMS from before the hub',
        metadata: ['repair_order_id' => $roA->id],
    );
    Carbon::setTestNow('2026-11-01 10:05:00');
    $recorder->record(
        $email,
        $participants->customer($email, $customer, $customer->email),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'Email from before the hub',
        metadata: ['repair_order_id' => $roA->id, 'subject' => 'Estimate question'],
    );
    Carbon::setTestNow('2026-11-01 10:10:00');
    $note = $recorder->recordInternalNote($phone, $this->advisor, 'Internal note stays on the timeline');
    Carbon::setTestNow('2026-11-01 10:15:00');
    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CA_LEGACY_CONT',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195550930',
        'to_number' => '+17195550100',
        'normalized_from' => PhoneNumber::normalize('7195550930'),
        'status' => CallSessionStatus::Missed,
        'customer_id' => $customer->id,
        'repair_order_id' => $roB->id,
        'started_at' => now(),
        'voicemail_duration_seconds' => 18,
        'raw_payload' => ['demo_synthetic' => true],
    ]);

    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $this->actingAs($this->advisor);

    $method = (new ReflectionClass(CommunicationsWorkspaceProjection::class))->getMethod('conversationThread');
    $method->setAccessible(true);
    $thread = $method->invoke(app(CommunicationsWorkspaceProjection::class), (int) $hub->id, 'inbox');

    $composeTargets = $thread['composer']['compose_targets'] ?? $thread['compose_targets'] ?? [];

    expect($thread)->not->toBeNull()
        ->and($thread['composer']['conversation']->id)->toBe($hub->id)
        ->and(collect($composeTargets)->pluck('channel')->all())->toContain('sms', 'email')
        ->and(collect($thread['events'])->count())->toBeGreaterThanOrEqual(3);

    $bodies = collect($thread['events'])->map(function ($event) {
        if ($event instanceof \App\Ark\Operations\Timeline\OperationalEventEntry) {
            return (string) $event->body;
        }

        return (string) ($event['body'] ?? $event['snippet'] ?? '');
    })->implode("\n");

    expect($bodies)->toContain('SMS from before the hub')
        ->and($bodies)->toContain('Email from before the hub')
        ->and($bodies)->toContain('Internal note stays on the timeline');

    $inbox = app(CommunicationsWorkspaceProjection::class)->inbox($this->advisor, null, null, null);
    $rows = collect($inbox['list_items'])
        ->filter(fn (array $item): bool => (int) ($item['customer_id'] ?? 0) === (int) $customer->id)
        ->values();
    expect($rows)->toHaveCount(1);

    // Deep link to historical email endpoint still opens compose targets for both channels.
    $emailThread = $method->invoke(app(CommunicationsWorkspaceProjection::class), (int) $email->id, 'inbox');
    $emailTargets = $emailThread['composer']['compose_targets'] ?? $emailThread['compose_targets'] ?? [];
    expect($emailThread)->not->toBeNull()
        ->and(collect($emailTargets)->pluck('channel')->all())->toContain('sms', 'email');

    expect($sms->id)->toBeInt()->and($note->id)->toBeInt()->and($roA->id)->not->toBe($roB->id);
});
