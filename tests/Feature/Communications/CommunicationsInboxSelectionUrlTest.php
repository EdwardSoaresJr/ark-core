<?php

use App\Ark\Operations\Communications\CommunicationsInbox;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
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
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Process;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function selectionUrlConversation(string $phone, ConversationWaitingOn $waiting, ConversationStatus $status = ConversationStatus::Open): Conversation
{
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => $status,
        'waiting_on' => $waiting,
        'posture_changed_at' => now(),
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
    ]);

    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'Selection URL fixture '.$phone,
        'occurred_at' => now()->subMinutes(5),
    ]);

    return $conversation->fresh();
}

test('primary communications navigation opens All Inbox', function (): void {
    expect(CommunicationsInbox::params())->toBe(['filter' => 'all'])
        ->and(CommunicationsInbox::url())->toContain('filter=all');

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.index'))
        ->assertRedirect(CommunicationsInbox::url());
});

test('selecting a conversation from All preserves filter=all and never invents needs', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $needs = selectionUrlConversation('7195559301', ConversationWaitingOn::Shop);
    $waiting = selectionUrlConversation('7195559302', ConversationWaitingOn::Customer);
    $resolved = selectionUrlConversation('7195559303', ConversationWaitingOn::Shop, ConversationStatus::Resolved);
    app(ConversationWork::class)->resolve($resolved, $advisor);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'owner' => 'mine',
            'channel' => 'sms',
        ]))
        ->assertOk();

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        listFilter: 'all',
        ownerFilter: 'everyone',
        channel: 'sms',
    );

    $urls = collect($workspace['list_items'])->pluck('select_url');

    expect($urls->first(fn (string $url) => str_contains($url, 'conversation='.$needs->id)))
        ->toContain('filter=all')
        ->not->toContain('filter=needs');

    expect($urls->first(fn (string $url) => str_contains($url, 'conversation='.$waiting->id)))
        ->toContain('filter=all')
        ->not->toContain('filter=needs');

    expect($urls->first(fn (string $url) => str_contains($url, 'conversation='.$resolved->id)))
        ->toContain('filter=all')
        ->not->toContain('filter=needs');

    $html = (string) $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('conversation='.$needs->id)
        ->and($html)->toMatch('/conversation='.$needs->id.'[^"]*filter=all/')
        ->and($html)->not->toMatch('/conversation='.$needs->id.'[^"]*filter=needs/');
});

test('explicit filtered deep links keep their filter when selecting a conversation', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $waiting = selectionUrlConversation('7195559310', ConversationWaitingOn::Customer);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'waiting']))
        ->assertOk();

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        listFilter: 'waiting',
    );

    $url = collect($workspace['list_items'])
        ->firstWhere('key', 'conversation:'.$waiting->id)['select_url'] ?? '';

    expect($url)->toContain('filter=waiting')
        ->and($url)->not->toContain('filter=needs')
        ->and($url)->not->toContain('filter=all');
});

test('workspace fragment defaults an empty filter to All not Needs', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    selectionUrlConversation('7195559320', ConversationWaitingOn::Shop);

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
        ]))
        ->assertOk()
        ->json();

    expect($payload['list'] ?? '')->toContain('filter=all')
        ->and($payload['nav'] ?? '')->toContain('data-comms-filters-menu');
});

test('interrupt draft-safety unit coverage is green', function (): void {
    $result = Process::run([
        'node',
        '--test',
        base_path('resources/js/ark-comms-interrupt-draft-safety.test.js'),
    ]);

    if (! $result->successful()) {
        $this->fail($result->errorOutput()."\n".$result->output());
    }

    expect($result->exitCode())->toBe(0);
});
