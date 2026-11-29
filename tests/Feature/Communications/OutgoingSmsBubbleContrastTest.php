<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Timeline\Mappers\ConversationMessageEventMapper;
use App\Ark\Operations\Timeline\OperationalEventKind;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('outgoing sms bubble keeps primary blue and forces light foreground classes for contrast', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558410',
        'status' => ConversationStatus::Open,
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Advisor,
        'user_id' => $advisor->id,
    ]);

    $message = ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'direction' => OperationalCommunicationDirection::Outbound,
        'channel' => OperationalCommunicationChannel::Sms,
        'body' => 'Your estimate is ready for review.',
        'occurred_at' => Carbon::now()->subMinute(),
    ]);

    $entry = app(ConversationMessageEventMapper::class)->map($message);
    expect($entry->kind)->toBe(OperationalEventKind::Sms);

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => $entry,
        'notes' => [],
    ])->render();

    expect($html)
        ->toContain('chat-bubble-me')
        ->toContain('data-comms-bubble="outbound"')
        ->not->toContain('data-comms-internal-note')
        ->not->toContain('bg-yellow-lt');

    $css = file_get_contents(resource_path('css/tabler.css'));
    expect($css)
        ->toContain('.ark-comms-thread .chat-bubble-me')
        ->toContain('--ark-comms-outbound-fg')
        ->toContain('var(--tblr-primary-fg, #fff)')
        ->toContain('.ark-comms-thread .chat-bubble-me .chat-bubble-body')
        ->toContain('.ark-comms-thread .chat-bubble-me .text-secondary');

    // Internal-note amber rules must remain distinct from outbound primary.
    expect($css)->toContain('.ark-comms-thread .chat-bubble:not(.chat-bubble-me):not(.bg-yellow-lt)');
});
