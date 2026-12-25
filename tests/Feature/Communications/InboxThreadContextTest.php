<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\HostedCallOutcome;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    config()->set('broadcasting.default', 'null');
    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_inbox', true);
    config()->set('services.ark_platform.communications_core_mirror', false);

    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'test-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);

    Http::fake([
        'https://cloud.test/api/v1/services/voice/recordings/availability' => Http::response([
            'ok' => true,
            'available' => [],
        ], 200),
    ]);
});

test('the inbox row shows Core unread state without changing the lane', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $work = app(ConversationWork::class);
    $needsCustomer = inboxContextCustomer('Unread Needs', '7195550501');
    $waitingCustomer = inboxContextCustomer('Unread Waiting', '7195550502');
    $needs = $work->markNeedsAttention($work->ensureForPhone('7195550501', $needsCustomer));
    $waiting = $work->assign($work->wait($work->ensureForPhone('7195550502', $waitingCustomer)), $advisor);
    recordInboxSms('7195550501', 'Need a tow', 'SM-unread-needs', customer: $needsCustomer);
    recordInboxSms('7195550502', 'I will wait', 'SM-unread-waiting', customer: $waitingCustomer);
    $work->assign($work->wait($waiting->fresh()), $advisor);

    $needsPage = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertOk()
        ->assertSee('Unread Needs')
        ->assertSee('Needs attention')
        ->assertDontSee('data-comms-row-key="conversation:'.$waiting->id.'"', false);

    expect(substr_count($needsPage->getContent(), 'data-comms-unread'))->toBe(1)
        ->and($needs->fresh()->status)->toBe(ConversationStatus::Open)
        ->and($needs->fresh()->waiting_on)->toBe(ConversationWaitingOn::Shop);

    $before = inboxPosture($waiting->fresh());

    $waitingPage = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'waiting',
            'conversation' => $waiting->id,
        ]))
        ->assertOk()
        ->assertSee('Unread Waiting')
        ->assertSee('Waiting')
        ->assertSee('data-comms-unread', false);

    expect(inboxPosture($waiting->fresh()))->toBe($before)
        ->and($waiting->fresh()->status)->toBe(ConversationStatus::Open)
        ->and($waiting->fresh()->waiting_on)->toBe(ConversationWaitingOn::Customer)
        ->and($waiting->fresh()->owned_by_user_id)->toBe($advisor->id)
        ->and($waiting->fresh()->resolved_at)->toBeNull()
        ->and(substr_count($waitingPage->getContent(), 'data-comms-unread'))->toBe(1);
});

test('a missed call appears once in the thread ahead of a later text', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $before = now()->subDays(2)->utc()->setTime(15, 0);
    $callAt = $before->copy()->addMinutes(5);
    $after = $before->copy()->addMinutes(10);
    $conversation = app(ConversationWork::class)->ensureForPhone('7195550510');
    $call = inboxCall('7195550510', 'CA-context-missed', HostedCallOutcome::Missed, CallSessionStatus::Missed, $callAt);
    recordInboxSms('7195550510', 'Before the call', 'SM-before-call', $before);
    recordInboxSms('7195550510', 'After the call', 'SM-after-call', $after);

    $response = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Before the call')
        ->assertSee('Incoming call · missed')
        ->assertSee('After the call');

    $html = $response->getContent();
    $thread = substr($html, (int) strpos($html, 'id="comms-workspace-thread-messages"'));
    $callPos = strpos($thread, 'data-call-session="'.$call->id.'"');
    expect($callPos)->not->toBeFalse()
        ->and(substr_count($html, 'data-call-session="'.$call->id.'"'))->toBe(1)
        ->and(strpos($thread, 'Before the call'))->toBeLessThan($callPos)
        ->and($callPos)->toBeLessThan(strpos($thread, 'After the call'))
        ->and(ConversationMessage::query()->where('body', 'After the call')->exists())->toBeTrue()
        ->and(ConversationMessage::query()->where('body', 'Before the call')->exists())->toBeTrue();
});

test('the latest missed call is explained in the thread it labels', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $earlier = now()->subDays(2)->utc()->setTime(15, 0);
    $conversation = app(ConversationWork::class)->ensureForPhone('7195550511');
    $call = inboxCall('7195550511', 'CA-context-latest', HostedCallOutcome::Missed, CallSessionStatus::Missed, $earlier->copy()->addMinutes(10));
    recordInboxSms('7195550511', 'Earlier text', 'SM-earlier-text', $earlier);

    $response = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Incoming call · missed')
        ->assertSee('Earlier text');

    $html = $response->getContent();
    $thread = substr($html, (int) strpos($html, 'id="comms-workspace-thread-messages"'));
    $callPos = strpos($thread, 'data-call-session="'.$call->id.'"');
    expect(substr_count($html, 'data-call-session="'.$call->id.'"'))->toBe(1)
        ->and(strpos($thread, 'Earlier text'))->toBeLessThan($callPos);
});

test('voicemail in the thread uses the existing playback route', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $sid = 'RE00000000000000000000000000000012';
    $conversation = app(ConversationWork::class)->ensureForPhone('7195550512');
    $call = inboxCall('7195550512', 'CA-context-vm', HostedCallOutcome::VoicemailLeft, CallSessionStatus::Missed, now()->subMinutes(8), [
        'voicemail_url' => 'https://api.twilio.com/2010-04-01/Accounts/ACtestaccount/Recordings/'.$sid,
        'voicemail_sid' => $sid,
    ]);

    $playback = route('operations.telephony.call-sessions.recording', [
        'callSession' => $call,
        'kind' => 'voicemail',
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Voicemail')
        ->assertSee('Voicemail on file')
        ->assertDontSee($playback, false)
        ->assertDontSee('Answered call')
        ->assertDontSee('api.twilio.com', false);
});

test('an answered call shows authoritative talk time and its recording is not voicemail', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $sid = 'RE00000000000000000000000000000013';
    $started = now()->subDays(2)->utc()->setTime(16, 0);
    $conversation = app(ConversationWork::class)->ensureForPhone('7195550513');
    $call = inboxCall('7195550513', 'CA-context-answered', HostedCallOutcome::Completed, CallSessionStatus::Completed, $started, [
        'answered_at' => $started->copy()->addSeconds(5),
        'ended_at' => $started->copy()->addSeconds(35),
        'dial_duration_seconds' => 125,
        'recording_duration_seconds' => 999,
        'recording_url' => 'https://api.twilio.com/2010-04-01/Accounts/ACtestaccount/Recordings/'.$sid,
        'recording_sid' => $sid,
    ]);

    $playback = route('operations.telephony.call-sessions.recording', [
        'callSession' => $call,
        'kind' => 'recording',
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Incoming call · Completed')
        ->assertSee('30s')
        ->assertSee('Recording on file')
        ->assertDontSee($playback, false)
        ->assertDontSee('999')
        ->assertDontSee('api.twilio.com', false);
});

test('an unknown call stays unknown in the thread', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = app(ConversationWork::class)->ensureForPhone('7195550514');
    inboxCall('7195550514', 'CA-context-unknown', HostedCallOutcome::Unknown, CallSessionStatus::Unknown, now()->subMinutes(6));

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Incoming call · Unknown')
        ->assertDontSee('Incoming call · missed')
        ->assertDontSee('Incoming call · Completed')
        ->assertDontSee('Voicemail ·')
        ->assertDontSee('Voicemail on file');
});

test('mark handled changes only that call', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $handledAt = now()->subDays(2)->utc()->setTime(17, 0);
    $ended = $handledAt->copy()->addMinutes(4);
    $other = inboxCall('7195550515', 'CA-context-other', HostedCallOutcome::Missed, CallSessionStatus::Missed, $handledAt->copy()->subMinutes(20));
    $call = inboxCall('7195550515', 'CA-context-handled', HostedCallOutcome::Missed, CallSessionStatus::Missed, $handledAt, [
        'ended_at' => $ended,
    ]);
    $conversation = Conversation::query()->where('contact_address', '7195550515')->first()
        ?? app(ConversationWork::class)->ensureForPhone('7195550515');
    $work = app(ConversationWork::class);
    $due = now()->addDay()->startOfMinute();
    $work->assign($conversation, $advisor);
    $work->followUp($conversation, $advisor, $due);
    $conversation->refresh();
    recordInboxSms('7195550515', 'Please call me back', 'SM-handled', $handledAt->copy()->subHour());
    $work->assign($conversation->fresh(), $advisor);
    $work->followUp($conversation->fresh(), $advisor, $due);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'waiting',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Incoming call · missed');

    $this->actingAs($advisor)
        ->post(route('operations.communications.inbox.calls.mark-handled', $call), [
            'filter' => 'waiting',
            'owner' => 'everyone',
            'conversation' => $conversation->id,
        ])
        ->assertRedirect(route('operations.communications.inbox', [
            'filter' => 'waiting',
            'conversation' => $conversation->id,
        ]));

    $call->refresh();
    $other->refresh();
    $conversation->refresh();

    expect($call->worked_at)->not->toBeNull()
        ->and($other->worked_at)->toBeNull()
        ->and($call->status)->toBe(CallSessionStatus::Missed)
        ->and($call->hosted_outcome)->toBe(HostedCallOutcome::Missed)
        ->and($call->ended_at?->equalTo($ended))->toBeTrue()
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->waiting_on)->toBe(ConversationWaitingOn::Customer)
        ->and($conversation->owned_by_user_id)->toBe($advisor->id)
        ->and($conversation->resolved_at)->toBeNull()
        ->and($conversation->follow_up_due_at?->equalTo($due))->toBeTrue()
        ->and(ConversationMessage::query()->where('body', 'Please call me back')->exists())->toBeTrue();
});

test('the rail lists every open repair order', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = inboxContextCustomer('Multi Visit', '7195550516');
    $civic = inboxRepairOrder($customer, RepairOrderStatus::InProgress, 2019, 'Toyota', 'Camry');
    $truck = inboxRepairOrder($customer, RepairOrderStatus::Estimate, 2016, 'Ford', 'F-150');
    $closed = inboxRepairOrder($customer, RepairOrderStatus::Closed, 2012, 'Honda', 'Civic');
    $conversation = app(ConversationWork::class)->ensureForPhone('7195550516', $customer);
    recordInboxSms('7195550516', 'Which car is ready?', 'SM-ros', customer: $customer);

    $response = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('2019 Toyota Camry')
        ->assertSee('2016 Ford F-150')
        ->assertSee('RO '.$civic->repair_order_id)
        ->assertSee('RO '.$truck->repair_order_id);

    $html = $response->getContent();
    expect(substr_count($html, 'data-open-ro='))->toBe(2)
        ->and($html)->toContain('data-open-ro="RO '.$civic->repair_order_id.'"')
        ->and($html)->toContain('data-open-ro="RO '.$truck->repair_order_id.'"')
        ->and($html)->not->toContain('data-open-ro="RO '.$closed->repair_order_id.'"');
});

function recordInboxSms(
    string $phone,
    string $body,
    string $sid,
    ?Carbon $occurredAt = null,
    ?Customer $customer = null,
): ConversationMessage {
    $conversation = app(ConversationWork::class)->ensureForPhone($phone, $customer);
    $participant = app(ConversationParticipantResolver::class)->customer(
        $conversation,
        $customer,
        $customer?->name,
    );

    return app(ConversationRecorder::class)->record(
        $conversation,
        $participant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        $body,
        $occurredAt,
        [
            'provider_message_id' => $sid,
            'twilio_message_sid' => $sid,
        ],
    );
}

function inboxContextCustomer(string $name, string $phone): Customer
{
    [$first, $last] = array_pad(explode(' ', $name, 2), 2, 'Customer');

    return Customer::query()->create([
        'first_name' => $first,
        'last_name' => $last,
        'phone' => $phone,
        'email' => $phone.'@example.test',
    ]);
}

/**
 * @param  array<string, mixed>  $extra
 */
function inboxCall(
    string $phone,
    string $sid,
    HostedCallOutcome $outcome,
    CallSessionStatus $status,
    Carbon $started,
    array $extra = [],
): CallSession {
    $conversation = app(ConversationWork::class)->ensureForPhone($phone);

    return CallSession::query()->create(array_merge([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => $sid,
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+1'.$phone,
        'to_number' => '+17195550100',
        'normalized_from' => $phone,
        'conversation_id' => $conversation->id,
        'status' => $status,
        'hosted_outcome' => $outcome,
        'started_at' => $started,
        'ended_at' => $extra['ended_at'] ?? $started->copy()->addMinute(),
    ], $extra));
}

function inboxRepairOrder(Customer $customer, RepairOrderStatus $status, int $year, string $make, string $model): RepairOrder
{
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => $year,
        'make' => $make,
        'model' => $model,
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => $status,
        'concern_summary' => $year.' '.$make.' '.$model,
        'opened_at' => now(),
    ]);
}

/**
 * @return array<string, mixed>
 */
function inboxPosture(Conversation $conversation): array
{
    return [
        'status' => $conversation->status?->value,
        'waiting_on' => $conversation->waiting_on?->value,
        'owned_by_user_id' => $conversation->owned_by_user_id,
        'resolved_at' => $conversation->resolved_at?->toIso8601String(),
        'follow_up_due_at' => $conversation->follow_up_due_at?->toIso8601String(),
    ];
}
