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
use App\Ark\Operations\Timeline\Mappers\ConversationMessageEventMapper;
use App\Ark\Operations\Timeline\OperationalEventEntry;
use App\Ark\Operations\Timeline\OperationalEventKind;
use App\Ark\Operations\Timeline\OperationalEventSource;
use App\Ark\Operations\Timeline\OperationalEventTone;
use App\Ark\Operations\Timeline\UnifiedOperationalTimeline;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function internalNoteBubbleFromConversation(Conversation $conversation, array $notes = []): string
{
    $entry = app(UnifiedOperationalTimeline::class)
        ->forConversation($conversation)
        ->first(fn (OperationalEventEntry $event): bool => $event->kind === OperationalEventKind::InternalNote);

    expect($entry)->not->toBeNull();

    return view('operations.timeline.partials.event-bubble', [
        'event' => $entry,
        'notes' => $notes,
    ])->render();
}

test('internal note bubble presents staff-only identity without details or composer mention chips', function (): void {
    $author = User::factory()->create([
        'name' => 'Very Long Advisor Name For Timeline Wrapping',
    ])->assignRole(ArkRole::Advisor->value);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558401',
        'status' => ConversationStatus::Open,
    ]);

    app(ConversationRecorder::class)->recordInternalNote(
        $conversation,
        $author,
        'Parts ETA is Tuesday. Do not share with customer.',
    );

    $html = internalNoteBubbleFromConversation($conversation, notes: [
        ['label' => '@Tom Tech', 'tone' => 'azure', 'title' => 'Mentioned'],
    ]);

    expect($html)
        ->toContain('data-comms-internal-note')
        ->toContain('data-comms-internal-badge')
        ->toContain('Staff only')
        ->toContain('data-comms-internal-author')
        ->toContain('Very Long Advisor Name For Timeline Wrapping')
        ->toContain('text-wrap')
        ->not->toContain('data-comms-details')
        ->not->toContain('data-comms-mention-chips')
        ->not->toContain('data-comms-note-mentions');

    expect(substr_count($html, 'data-comms-internal-author'))->toBe(1);
    expect($html)->not->toMatch('/<article[^>]*data-comms-internal-note[\s\S]*data-comms-mention-chips/');
});

test('internal note bubble uses the former staff fallback when the actor is missing', function (): void {
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558402',
        'status' => ConversationStatus::Open,
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Advisor,
        'user_id' => null,
    ]);

    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'direction' => OperationalCommunicationDirection::Internal,
        'channel' => OperationalCommunicationChannel::Internal,
        'body' => 'Recorded without a staff actor.',
        'occurred_at' => Carbon::now(),
    ]);

    $entry = app(ConversationMessageEventMapper::class)->map(
        $conversation->messages()->firstOrFail(),
    );

    $html = view('operations.timeline.partials.event-bubble', ['event' => $entry])->render();

    expect($html)
        ->toContain('data-comms-internal-author')
        ->toContain('Former staff')
        ->not->toContain('data-comms-details');
});

test('ordinary customer-facing sms bubble has one metadata line and no redundant details', function (): void {
    $event = new OperationalEventEntry(
        source: OperationalEventSource::ConversationMessage,
        kind: OperationalEventKind::Sms,
        occurredAt: now(),
        headline: 'Incoming',
        body: 'Customer-visible message',
        actor: 'Alex Customer',
        tone: OperationalEventTone::Customer,
        metadata: ['channel_label' => 'SMS'],
    );

    $html = view('operations.timeline.partials.event-bubble', ['event' => $event])->render();

    expect($html)->toContain('data-comms-meta')
        ->and($html)->toContain('SMS · Incoming')
        ->and($html)->not->toContain('data-comms-details')
        ->and($html)->not->toContain('data-comms-internal-note');
});