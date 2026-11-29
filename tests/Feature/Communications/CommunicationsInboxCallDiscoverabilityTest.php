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
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionMediaCaptureStatus;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\HostedCallOutcome;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

function callDiscoverabilityConversation(string $phone, ConversationWaitingOn $waiting = ConversationWaitingOn::Shop): Conversation
{
    return Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => $waiting,
        'posture_changed_at' => now(),
    ]);
}

function callDiscoverabilityMessage(Conversation $conversation, string $body, string $occurredAt, OperationalCommunicationChannel $channel = OperationalCommunicationChannel::Sms): ConversationMessage
{
    $participant = ConversationParticipant::query()->firstOrCreate([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
    ]);

    return ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => $channel,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => $body,
        'occurred_at' => $occurredAt,
    ]);
}

function callDiscoverabilitySession(array $overrides = []): CallSession
{
    return CallSession::query()->create(array_merge([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-discover-'.uniqid(),
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195554001',
        'to_number' => '+17195550100',
        'normalized_from' => '7195554001',
        'status' => CallSessionStatus::Missed,
        'hosted_outcome' => HostedCallOutcome::Missed,
        'started_at' => now()->subHours(2),
        'ended_at' => now()->subHours(2),
    ], $overrides));
}

test('call-only conversations without SMS appear in All and Calls & VM', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554001';
    callDiscoverabilityConversation($phone);
    callDiscoverabilitySession([
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'started_at' => now()->subMinutes(30),
        'ended_at' => now()->subMinutes(30),
    ]);

    $all = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk();
    expect($all->getContent())
        ->toContain('Missed call')
        ->toContain('Phone')
        ->toContain('(719) 555-4001');

    $calls = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'channel' => 'phone']))
        ->assertOk();
    expect($calls->getContent())
        ->toContain('Missed call')
        ->toContain('(719) 555-4001')
        ->not->toContain('New activity');
});

test('voicemail-only activity is discoverable under Calls & VM', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554002';
    callDiscoverabilityConversation($phone);
    callDiscoverabilitySession([
        'provider_call_sid' => 'CA-discover-vm',
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'status' => CallSessionStatus::Missed,
        'hosted_outcome' => HostedCallOutcome::VoicemailLeft,
        'voicemail_url' => 'https://api.twilio.com/2010-04-01/Accounts/ACtest/Recordings/RE0123456789abcdef0123456789abcdef',
        'voicemail_capture_status' => CallSessionMediaCaptureStatus::Available,
        'started_at' => now()->subDay(),
        'ended_at' => now()->subDay(),
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'channel' => 'phone']))
        ->assertOk()
        ->assertSee('Voicemail', false)
        ->assertSee('(719) 555-4002', false);
});

test('mixed SMS and call history uses the newer call as All activity and Calls & VM channel', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554003';
    $conversation = callDiscoverabilityConversation($phone);
    callDiscoverabilityMessage($conversation, 'Older SMS body', now()->subDays(3)->toDateTimeString());
    callDiscoverabilitySession([
        'provider_call_sid' => 'CA-discover-mixed',
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subHour(),
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'channel' => 'phone']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Missed call')
        ->toContain('(719) 555-4003')
        ->not->toContain('Older SMS body');
});

test('unknown missed caller without prior SMS remains discoverable', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554099';

    callDiscoverabilitySession([
        'provider_call_sid' => 'CA-discover-unknown',
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'started_at' => now()->subMinutes(10),
        'ended_at' => now()->subMinutes(10),
    ]);

    // SyncConversationTurn creates the phone conversation for missed inbound.
    expect(Conversation::query()->where('contact_address', $phone)->exists())->toBeTrue();

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'channel' => 'phone']))
        ->assertOk()
        ->assertSee('(719) 555-4099', false)
        ->assertSee('Missed call', false);
});

test('historical call older than fourteen days still sorts into All via Show more window', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554014';
    $conversation = callDiscoverabilityConversation($phone, ConversationWaitingOn::Customer);
    callDiscoverabilitySession([
        'provider_call_sid' => 'CA-discover-old',
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'started_at' => now()->subDays(40),
        'ended_at' => now()->subDays(40),
    ]);
    // No messages — activity is the 40-day-old call only.
    expect($conversation->messages()->count())->toBe(0);

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'shown' => 50]))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('(719) 555-4014')
        ->toContain('Missed call');
});

test('assignment change does not invent newer communication activity than the last call', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554020';
    $conversation = callDiscoverabilityConversation($phone);
    $callAt = now()->subDays(2);
    callDiscoverabilitySession([
        'provider_call_sid' => 'CA-discover-assign',
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'started_at' => $callAt,
        'ended_at' => $callAt,
    ]);

    app(ConversationWork::class)->assign($conversation, $advisor);

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'channel' => 'phone']))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Missed call');
    // Age should still reflect the call (~2d), not "just now" from assignment.
    expect($html)->toMatch('/2d ago|1d ago|47h ago|48h ago|2 days?/i');
});

test('opening a call-associated conversation keeps filter=all select urls', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = '7195554030';
    $conversation = callDiscoverabilityConversation($phone);
    callDiscoverabilitySession([
        'provider_call_sid' => 'CA-discover-select',
        'from_number' => '+1'.$phone,
        'normalized_from' => $phone,
        'started_at' => now()->subMinutes(5),
        'ended_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'channel' => 'phone',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Missed call', false);

    $allHtml = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->getContent();

    expect($allHtml)->toMatch('/conversation='.$conversation->id.'[^"]*filter=all/');
});
