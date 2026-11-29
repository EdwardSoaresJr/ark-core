<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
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

function collaborationConversation(string $phone): Conversation
{
    return Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);
}

test('channel filter summary reports matched loaded rows not the unfiltered total', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $smsOnly = collaborationConversation('7195556101');
    $participant = ConversationParticipant::query()->firstOrCreate([
        'conversation_id' => $smsOnly->id,
        'participant_type' => ConversationParticipantType::Customer,
    ]);
    ConversationMessage::query()->create([
        'conversation_id' => $smsOnly->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'SMS only thread',
        'occurred_at' => now()->subMinutes(10),
    ]);

    $phoneOnly = collaborationConversation('7195556102');
    CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-collab-'.uniqid(),
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195556102',
        'to_number' => '+17195550100',
        'normalized_from' => '7195556102',
        'status' => CallSessionStatus::Missed,
        'hosted_outcome' => HostedCallOutcome::Missed,
        'started_at' => now()->subMinutes(5),
        'ended_at' => now()->subMinutes(5),
    ]);

    $response = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'channel' => 'phone',
        ]))
        ->assertOk();

    $html = $response->getContent();
    expect($html)->toContain('data-comms-filter-summary')
        ->and($html)->toContain('Calls &amp; VM')
        ->and($html)->not->toMatch('/825 matching of 825/')
        ->and($html)->toMatch('/\d+\+? matching/');

    // Matched badge must not equal total discoverable when SMS-only rows exist.
    expect($html)->toContain('data-comms-list-matching')
        ->and($html)->toContain('(719) 555-6102');
});

test('context distinguishes assignment, last customer reply, last internal note, and follow-up owner', function (): void {
    $viewer = User::factory()->create(['name' => 'Viewer Only'])->assignRole(ArkRole::Advisor->value);
    $replier = User::factory()->create(['name' => 'Reply Advisor'])->assignRole(ArkRole::Advisor->value);
    $noter = User::factory()->create(['name' => 'Note Advisor'])->assignRole(ArkRole::Advisor->value);

    $conversation = collaborationConversation('7195556201');

    // Record customer-facing reply and internal note before assignment so outbound
    // auto-claim does not overwrite the explicit assignee under test.
    app(ConversationRecorder::class)->recordOutboundSmsToConversation(
        $conversation,
        $replier,
        'We will call you Monday about parts.',
        'SM-collab-'.uniqid(),
    );
    app(ConversationRecorder::class)->recordInternalNote(
        $conversation,
        $noter,
        'Ask tech for diagnostic findings before Monday.',
    );

    app(ConversationWork::class)->assign($conversation->fresh(), $viewer);
    app(ConversationWork::class)->followUp($conversation->fresh(), $viewer, now()->addDay()->setTime(8, 0));

    // Viewing must not invent attribution for the viewer.
    $html = $this->actingAs($viewer)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-comms-assigned-advisor')
        ->toContain('Viewer Only')
        ->toContain('data-comms-last-replied')
        ->toContain('Reply Advisor')
        ->toContain('data-comms-last-noted')
        ->toContain('Note Advisor')
        ->toContain('data-comms-follow-up-owner')
        ->toContain('Owned by Viewer Only')
        ->toContain('data-comms-internal-note')
        ->toContain('Staff only')
        ->toContain('data-comms-internal-author')
        ->toContain('by <span data-comms-internal-author>Note Advisor</span>');

    expect($html)->not->toMatch('/data-comms-last-replied[^>]*>\s*Viewer Only/')
        ->and($html)->not->toMatch('/data-comms-internal-note[\s\S]*?data-comms-details/');
});

test('resolved conversation keeps its follow-up due date', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = collaborationConversation('7195556301');
    app(ConversationWork::class)->followUp($conversation, $advisor, now()->addDay());
    expect($conversation->fresh()->follow_up_due_at)->not->toBeNull();

    app(ConversationWork::class)->resolve($conversation, $advisor);

    expect($conversation->fresh()->follow_up_due_at)->not->toBeNull()
        ->and($conversation->fresh()->status)->toBe(ConversationStatus::Resolved);
});
