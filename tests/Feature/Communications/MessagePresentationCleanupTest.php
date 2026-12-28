<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceSignalPresenter;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Events\OperationalEvent;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Timeline\Mappers\ConversationMessageEventMapper;
use App\Ark\Operations\Timeline\Mappers\OperationalEventEntryMapper;
use App\Ark\Operations\Timeline\OperationalEventEntry;
use App\Ark\Operations\Timeline\OperationalEventKind;
use App\Ark\Operations\Timeline\OperationalEventSource;
use App\Ark\Operations\Timeline\OperationalEventTone;
use App\Ark\Platform\Http\FabricIngressController;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function presentationAdvisor(): User
{
    return User::factory()->create(['name' => 'Edward Soares'])->assignRole(ArkRole::Advisor->value);
}

function presentationConversation(User $advisor, string $body, string $direction = 'outbound', array $metadata = []): ConversationMessage
{
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195559100',
        'status' => ConversationStatus::Open,
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => $direction === 'inbound'
            ? ConversationParticipantType::Customer
            : ConversationParticipantType::Advisor,
        'user_id' => $direction === 'inbound' ? null : $advisor->id,
    ]);

    return ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'direction' => $direction === 'inbound'
            ? OperationalCommunicationDirection::Inbound
            : OperationalCommunicationDirection::Outbound,
        'channel' => OperationalCommunicationChannel::Sms,
        'body' => $body,
        'occurred_at' => Carbon::parse('2026-11-30 16:05:00', 'UTC'),
        'metadata' => $metadata,
    ]);
}

test('outgoing delivered sms with a provider sid has one metadata line and no details accordion', function (): void {
    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, "Good morning!\nThank you for reaching out.", metadata: [
        'delivery_status' => 'delivered',
        'twilio_message_sid' => 'SMdelivered001',
    ]);

    $entry = app(ConversationMessageEventMapper::class)->map($message);
    $delivery = CommunicationsWorkspaceSignalPresenter::delivery(['status' => 'delivered']);

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => $entry,
        'delivery' => $delivery,
        'notes' => [],
    ])->render();

    expect($entry->kind)->toBe(OperationalEventKind::Sms);
    expect($message->providerMessageSid())->toBe('SMdelivered001');
    expect($html)
        ->toContain('data-comms-meta')
        ->toContain('SMS · Outgoing')
        ->toContain('Edward Soares')
        ->toContain('Delivered')
        ->toContain('Good morning!')
        ->toContain('Thank you for reaching out.')
        ->toContain('data-comms-delivery="delivered"')
        ->not->toContain('data-comms-details')
        ->not->toContain('Technical details')
        ->not->toContain('Delivery details')
        ->not->toContain('Provider SID')
        ->not->toContain('Text message')
        ->not->toContain('Sent Nov')
        ->not->toContain('ark-comms-delivery');

    expect(substr_count($html, 'data-comms-meta'))->toBe(1);
});

test('outgoing sent sms with a provider sid omits the details accordion', function (): void {
    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, 'Short update.', metadata: [
        'delivery_status' => 'sent',
        'twilio_message_sid' => 'SMsent00000001',
    ]);

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => app(ConversationMessageEventMapper::class)->map($message),
        'delivery' => CommunicationsWorkspaceSignalPresenter::delivery(['status' => 'sent']),
        'notes' => [],
    ])->render();

    expect($message->providerMessageSid())->toBe('SMsent00000001');
    expect($html)
        ->toContain('SMS · Outgoing')
        ->toContain('Sent')
        ->not->toContain('data-comms-details')
        ->not->toContain('Technical details')
        ->not->toContain('Provider SID')
        ->not->toContain('Delivered');
});

test('timeline activity without channel metadata shows kind and headline instead of direction only', function (): void {
    $entry = new OperationalEventEntry(
        source: OperationalEventSource::Approval,
        kind: OperationalEventKind::Approval,
        occurredAt: Carbon::parse('2026-11-30 14:00:00', 'UTC'),
        headline: 'Customer authorized repair',
        body: null,
        actor: 'Customer',
        tone: OperationalEventTone::Success,
        metadata: [
            'hub_filter' => 'portal',
            'visit_label' => 'RO #1851',
            'visit_vehicle_label' => '2016 Subaru Outback',
            'context_label' => 'RO 1851 · 2016 Subaru Outback',
        ],
    );

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => $entry,
        'delivery' => null,
        'notes' => [],
    ])->render();

    expect($html)
        ->toContain('data-comms-workflow-activity')
        ->toContain('data-comms-bubble="workflow"')
        ->toContain('Customer authorized repair')
        ->toContain('About RO #1851 · 2016 Subaru Outback')
        ->toContain('data-comms-visit-about')
        ->not->toContain('Portal ·')
        ->not->toContain('data-comms-activity-headline')
        ->not->toContain('data-comms-details')
        ->not->toContain('Technical details')
        ->not->toContain('Incoming ·')
        ->not->toContain('Incoming</h')
        ->not->toMatch('/Incoming · Nov/');
});

test('production status changes render as workflow activity with transition body', function (): void {
    $event = OperationalEvent::query()->create([
        'event_name' => OperationalEventName::ConcernProductionStatusChanged->value,
        'aggregate_type' => RepairOrder::class,
        'aggregate_id' => 725,
        'actor_user_id' => null,
        'occurred_at' => Carbon::parse('2026-11-30 19:26:44', 'UTC'),
        'payload_json' => [
            'concern_id' => 1551,
            'automated_from' => 'parts_procurement',
            'prior_production_status' => 'pending',
            'new_production_status' => 'waiting_parts',
        ],
    ]);

    $entry = app(OperationalEventEntryMapper::class)->map($event);
    expect($entry)->not->toBeNull()
        ->and($entry->headline)->toBe('Production status updated')
        ->and($entry->body)->toBe('Pending → Waiting parts');

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => $entry->withMetadata([
            'visit_label' => 'RO #1851',
            'visit_vehicle_label' => '2013 Ford Fusion',
        ]),
        'delivery' => null,
        'notes' => [],
    ])->render();

    expect($html)
        ->toContain('data-comms-workflow-activity')
        ->toContain('Production status updated')
        ->toContain('Pending → Waiting parts')
        ->toContain('About RO #1851 · 2013 Ford Fusion')
        ->not->toContain('Incoming')
        ->not->toContain('Portal ·')
        ->not->toContain('Technical details')
        ->not->toContain('data-comms-details');
});

test('inbound sms does not invent a staff sender or delivery status', function (): void {
    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, 'Are you open?', direction: 'inbound', metadata: [
        'twilio_message_sid' => 'SMinbound000001',
    ]);

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => app(ConversationMessageEventMapper::class)->map($message),
        'delivery' => null,
        'notes' => [],
    ])->render();

    expect($html)
        ->toContain('SMS · Incoming')
        ->not->toContain('Edward Soares')
        ->not->toContain('Delivered')
        ->not->toContain('Sent')
        ->not->toContain('data-comms-details')
        ->not->toContain('Provider SID');
});

test('failed delivery is distinguishable and keeps diagnostics in details', function (): void {
    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, 'Retry later.', metadata: [
        'delivery_status' => 'undelivered',
        'delivery_error_code' => '30007',
        'twilio_message_sid' => 'SMundelivered1',
    ]);

    $delivery = CommunicationsWorkspaceSignalPresenter::delivery([
        'status' => 'undelivered',
        'error_code' => '30007',
    ]);

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => app(ConversationMessageEventMapper::class)->map($message),
        'delivery' => $delivery,
        'notes' => [],
    ])->render();

    expect($delivery['label'])->toBe('Undelivered');
    expect($html)
        ->toContain('Undelivered')
        ->toContain('text-danger')
        ->toContain('data-comms-details')
        ->toContain('Delivery Details')
        ->toContain('30007')
        ->toContain('Provider SID SMundelivered1')
        ->not->toContain('Technical details');

    expect(substr_count($html, 'data-comms-meta'))->toBe(1);
});

test('document context remains available under technical details without repeating the metadata line', function (): void {
    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, 'Estimate link sent.', metadata: [
        'delivery_status' => 'delivered',
        'twilio_message_sid' => 'SMdocument00001',
    ]);

    $mapped = app(ConversationMessageEventMapper::class)->map($message);
    $entry = new \App\Ark\Operations\Timeline\OperationalEventEntry(
        source: $mapped->source,
        kind: $mapped->kind,
        occurredAt: $mapped->occurredAt,
        headline: $mapped->headline,
        body: $mapped->body,
        actor: $mapped->actor,
        tone: $mapped->tone,
        links: ['Open estimate' => 'https://example.test/estimate'],
        metadata: array_merge($mapped->metadata, [
            'document_label' => 'Estimate PDF',
            'channel_label' => 'SMS',
        ]),
        subject: $mapped->subject,
    );

    $html = view('operations.timeline.partials.event-bubble', [
        'event' => $entry,
        'delivery' => CommunicationsWorkspaceSignalPresenter::delivery(['status' => 'delivered']),
        'notes' => [],
    ])->render();

    expect($html)
        ->toContain('data-comms-details')
        ->toContain('Technical Details')
        ->toContain('Document: Estimate PDF')
        ->toContain('Open estimate')
        ->toContain('Provider SID SMdocument00001')
        ->not->toContain('Delivery details');

    expect(substr_count($html, 'data-comms-meta'))->toBe(1);
});

test('delivery presenter never labels ordinary sms as Read', function (): void {
    $presented = CommunicationsWorkspaceSignalPresenter::delivery(['status' => 'read']);

    expect($presented['label'])->toBe('Delivered')
        ->and($presented['status'])->toBe('read');
});

test('decision synopsis is omitted from ordinary needs threads', function (): void {
    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, 'Customer waiting.', direction: 'inbound');

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $message->conversation_id,
        ]))
        ->assertOk()
        ->assertDontSee('What to do next', false)
        ->assertDontSee('Customer wrote last', false)
        ->assertDontSee('Shop wrote last', false)
        ->assertDontSee('reply if needed, mark waiting', false);
});

test('fabric delivery mirror advances statuses and rejects stale or unknown values', function (): void {
    $installation = '11111111-1111-1111-1111-111111111111';
    \App\Ark\Install\InstallationIdentity::write($installation);
    config(['services.ark_platform.communications_core_mirror' => true]);

    $advisor = presentationAdvisor();
    $message = presentationConversation($advisor, 'Status probe.', metadata: [
        'twilio_message_sid' => 'SMstatusprobe01',
        'delivery_status' => 'queued',
    ]);

    $controller = app(FabricIngressController::class);
    $send = function (string $status, ?string $error = null) use ($controller, $installation): array {
        $payload = [
            'operation' => 'sms.delivery.updated',
            'installation_id' => $installation,
            'payload' => array_filter([
                'provider_message_id' => 'SMstatusprobe01',
                'delivery_status' => $status,
                'error_code' => $error,
            ], fn ($v) => $v !== null),
        ];
        $response = $controller(Request::create('/fabric', 'POST', $payload));

        return $response->getData(true);
    };

    expect($send('sent')['applied'])->toBeTrue();
    expect($message->fresh()->metadata['delivery_status'])->toBe('sent');

    expect($send('queued')['applied'])->toBeFalse()
        ->and($send('queued')['reason'])->toBe('stale_status');
    expect($message->fresh()->metadata['delivery_status'])->toBe('sent');

    expect($send('delivered')['applied'])->toBeTrue();
    expect($message->fresh()->metadata['delivery_status'])->toBe('delivered');

    expect($send('undelivered', '30007')['applied'])->toBeFalse()
        ->and($send('undelivered', '30007')['reason'])->toBe('stale_status');
    expect($message->fresh()->metadata['delivery_status'])->toBe('delivered');

    expect($send('delivered')['applied'])->toBeFalse()
        ->and($send('delivered')['reason'])->toBe('duplicate');

    $unknown = $send('carrier_magic');
    expect($unknown['ok'] ?? true)->toBeFalse();
});

test('call timeline uses Title Case for the voicemail transcript label', function (): void {
    $source = file_get_contents(resource_path('views/operations/timeline/partials/call-event-bubble.blade.php'));

    expect($source)->toContain('Voicemail Transcript')
        ->not->toContain('Voicemail transcript');
});
