<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceListDedupe;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\CommunicationsWorkspaceRedirect;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    Http::fake();
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('call_sessions', 'conversation_id')) {
        test()->markTestSkipped('Stage 1 schema required for Stage 2 Inbox tests.');
    }
});

it('does not emit standalone call list rows when calls associate to a conversation', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = PhoneNumber::normalize('7195553001');
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $conversation = $resolver->forPhone($phone);
    $recorder->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, null, 'Caller'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'hi',
    );

    CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-stage2-1',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinute(),
        'ended_at' => now(),
    ]);

    $inbox = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
    );

    $rows = collect($inbox['list'] ?? $inbox['list_items'] ?? []);
    $callKinds = $rows->where('kind', 'call')->values();

    expect($callKinds)->toHaveCount(0)
        ->and($rows->contains(
            fn (array $row): bool => ($row['key'] ?? '') === 'conversation:'.$conversation->id
        ))->toBeTrue();
});

it('passes list items through without presentation dedupe under canonical authority', function (): void {
    $items = [
        ['key' => 'conversation:1', 'customer_id' => 9, 'kind' => 'conversation', 'sort_at' => now()->toIso8601String()],
        ['key' => 'conversation:2', 'customer_id' => 9, 'kind' => 'conversation', 'sort_at' => now()->subMinute()->toIso8601String()],
    ];

    expect(app(CommunicationsWorkspaceListDedupe::class)->dedupe($items))->toHaveCount(2);
});

it('deep-links call sessions to their canonical conversation', function (): void {
    $phone = PhoneNumber::normalize('7195553002');
    $conversation = app(ConversationResolver::class)->forPhone($phone);
    $session = CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-stage2-2',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now(),
        'conversation_id' => $conversation->id,
    ]);

    $redirect = CommunicationsWorkspaceRedirect::forCallSession($session);

    expect($redirect->getTargetUrl())->toContain('conversation='.$conversation->id)
        ->and($redirect->getTargetUrl())->not->toContain('call='.$session->id);
});
