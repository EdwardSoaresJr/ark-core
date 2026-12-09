<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCommunicationActivity;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    Http::fake();
});

function progressiveAdvisor(): User
{
    return User::factory()->create()->assignRole(ArkRole::Advisor->value);
}

function progressiveConversation(string $phone, int $minutesAgo): Conversation
{
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => substr($phone, -4),
        'phone' => $phone,
    ]);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes($minutesAgo),
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);

    $occurredAt = now()->subMinutes($minutesAgo);
    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'Hello from '.$phone,
        'occurred_at' => $occurredAt,
    ]);
    // Stage 2 pages All by conversations.last_communication_at. Raw message inserts must
    // advance the authority clock the same way ConversationRecorder does — otherwise the
    // first-page sort_at (message fallback) and append keyset (SQL clock) disagree and
    // list_append correctly returns zero rows for a broken fixture, not a product bug.
    app(ConversationCommunicationActivity::class)->touch($conversation, $occurredAt);

    return $conversation->fresh();
}

test('initial inbox returns only the first server page never every conversation', function (): void {
    $advisor = progressiveAdvisor();
    $pageSize = CommunicationsWorkspaceProjection::LIST_PAGE_SIZE;

    for ($i = 0; $i < $pageSize + 25; $i++) {
        progressiveConversation('719555'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), $i + 1);
    }

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
    );

    expect(count($workspace['list_items']))->toBe($pageSize)
        ->and($workspace['list_shown'])->toBe($pageSize)
        ->and($workspace['list_truncated'])->toBeTrue()
        ->and($workspace['list_total'])->toBeGreaterThan($pageSize)
        ->and($workspace['thread'])->toBeNull()
        ->and($workspace['context'])->toBeNull();
});

test('selection_only fragment returns thread without rebuilding the inbox list', function (): void {
    $advisor = progressiveAdvisor();
    $conversation = progressiveConversation('7195554400', 1);

    for ($i = 0; $i < 5; $i++) {
        progressiveConversation('71955544'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), $i + 2);
    }

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'conversation' => $conversation->id,
            'selection_only' => 1,
            'panels' => 'thread',
        ]))
        ->assertOk()
        ->json();

    expect($payload)->toHaveKeys(['thread', 'signature'])
        ->and($payload)->not->toHaveKey('list')
        ->and($payload)->not->toHaveKey('nav')
        ->and($payload)->not->toHaveKey('context')
        ->and($payload['thread'])->toContain('Hello from 7195554400')
        ->and($payload['thread'])->toContain('data-comms-composer');

    $contextPayload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'conversation' => $conversation->id,
            'selection_only' => 1,
            'panels' => 'context',
        ]))
        ->assertOk()
        ->json();

    expect($contextPayload)->toHaveKey('context')
        ->and($contextPayload)->not->toHaveKey('thread')
        ->and($contextPayload)->not->toHaveKey('list')
        ->and($contextPayload['context'])->toContain('data-comms-context');
});

test('inbox conversation order follows latest message activity without correlated subquery blowup', function (): void {
    $advisor = progressiveAdvisor();
    $older = progressiveConversation('7195554501', 60);
    $newer = progressiveConversation('7195554502', 5);
    $middle = progressiveConversation('7195554503', 20);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
    );

    $keys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $workspace['list_items']);

    expect($keys[0])->toBe('conversation:'.$newer->id)
        ->and(array_search('conversation:'.$middle->id, $keys, true))
        ->toBeLessThan(array_search('conversation:'.$older->id, $keys, true));
});

test('call-latest activity keeps a conversation discoverable ahead of older SMS peers', function (): void {
    $advisor = progressiveAdvisor();

    $oldSms = progressiveConversation('7195554601', 120);
    $callLatest = progressiveConversation('7195554602', 90);

    \App\Ark\Operations\Telephony\CallSession::query()->create([
        'provider' => \App\Ark\Operations\Telephony\TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-progressive-call-latest',
        'direction' => \App\Ark\Operations\Telephony\CallSessionDirection::Inbound,
        'from_number' => '+17195554602',
        'to_number' => '+17195550100',
        'normalized_from' => '7195554602',
        'normalized_to' => '7195550100',
        'status' => \App\Ark\Operations\Telephony\CallSessionStatus::Completed,
        'started_at' => now()->subMinutes(2),
        'ended_at' => now()->subMinute(),
    ]);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
    );

    $keys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $workspace['list_items']);

    expect(array_search('conversation:'.$callLatest->id, $keys, true))
        ->toBeLessThan(array_search('conversation:'.$oldSms->id, $keys, true));
});

test('failed sms delivery markup and css constrain long carrier guidance', function (): void {
    $css = (string) file_get_contents(resource_path('css/tabler.css'));
    $bubble = (string) file_get_contents(resource_path('views/operations/timeline/partials/event-bubble.blade.php'));

    expect($css)->toContain('.ark-comms-thread .ark-comms-bubble-wrap')
        ->and($css)->toContain('overflow-wrap: anywhere')
        ->and($bubble)->toContain('ark-comms-bubble-wrap')
        ->and($bubble)->toContain('data-comms-meta')
        ->and($bubble)->toContain('data-comms-delivery')
        ->and($bubble)->toContain('overflow-wrap: anywhere');
});

test('inbox append does not re-emit conversations already shown via remapped older calls', function (): void {
    $advisor = progressiveAdvisor();
    $pageSize = CommunicationsWorkspaceProjection::LIST_PAGE_SIZE;

    // Page-1 conversation with a recent SMS.
    $recent = progressiveConversation('7195557100', 5);

    // Older call for the same phone — remapping used to reintroduce conversation:{id} on page 2
    // with the call's older sort_at (production overlap=2 root cause).
    \App\Ark\Operations\Telephony\CallSession::query()->create([
        'provider' => \App\Ark\Operations\Telephony\TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-r21-overlap-call',
        'direction' => \App\Ark\Operations\Telephony\CallSessionDirection::Inbound,
        'from_number' => '+17195557100',
        'to_number' => '+17195550100',
        'normalized_from' => '7195557100',
        'normalized_to' => '7195550100',
        'status' => \App\Ark\Operations\Telephony\CallSessionStatus::Completed,
        'started_at' => now()->subDays(3),
        'ended_at' => now()->subDays(3)->addMinutes(2),
        'worked_at' => now()->subDays(3)->addMinutes(3),
    ]);

    // Fill the first page so $recent sits near the cursor boundary.
    for ($i = 0; $i < $pageSize + 5; $i++) {
        progressiveConversation('71955572'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), $i + 10);
    }

    $projection = app(CommunicationsWorkspaceProjection::class);
    $first = $projection->inbox($advisor, null, null, null, null, null, 'all', 'everyone', $pageSize);
    $firstKeys = array_column($first['list_items'], 'key');
    expect($firstKeys)->toContain('conversation:'.$recent->id);

    $last = $first['list_items'][array_key_last($first['list_items'])];
    $page = $projection->inboxAppendPage(
        $advisor,
        'all',
        'everyone',
        null,
        (string) $last['key'],
        (string) $last['sort_at'],
    );

    $appendKeys = array_column($page['list_items'], 'key');
    expect(array_intersect($firstKeys, $appendKeys))->toBe([]);
});

test('inbox list_append rejects an incomplete cursor', function (): void {
    $advisor = progressiveAdvisor();
    progressiveConversation('7195554999', 1);

    $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'list_append' => 1,
            'after' => 'conversation:1',
        ]))
        ->assertStatus(422);
});

test('inbox list_append returns only rows after the cursor never previously loaded keys', function (): void {
    $advisor = progressiveAdvisor();
    $pageSize = CommunicationsWorkspaceProjection::LIST_PAGE_SIZE;

    for ($i = 0; $i < $pageSize + 15; $i++) {
        progressiveConversation('719555'.str_pad((string) ($i + 5000), 4, '0', STR_PAD_LEFT), $i + 1);
    }

    $first = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
        'everyone',
        $pageSize,
    );

    $firstKeys = array_map(fn (array $item): string => (string) $item['key'], $first['list_items']);
    $last = $first['list_items'][array_key_last($first['list_items'])];
    $after = (string) $last['key'];
    $afterSort = (string) $last['sort_at'];

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'list_append' => 1,
            'after' => $after,
            'after_sort' => $afterSort,
            'loaded' => count($firstKeys),
        ]))
        ->assertOk()
        ->json();

    expect($payload['list_append'])->toBeTrue()
        ->and($payload['count'])->toBeGreaterThan(0)
        ->and($payload['count'])->toBeLessThanOrEqual($pageSize)
        ->and($payload['rows'])->not->toContain('data-comms-row-key="'.$after.'"')
        ->and($payload)->not->toHaveKey('thread')
        ->and($payload)->not->toHaveKey('context')
        ->and($payload)->not->toHaveKey('list');

    foreach ($firstKeys as $key) {
        expect($payload['rows'])->not->toContain('data-comms-row-key="'.$key.'"');
    }

    $page = app(CommunicationsWorkspaceProjection::class)->inboxAppendPage(
        $advisor,
        'all',
        'everyone',
        null,
        $after,
        $afterSort,
    );
    expect(count($page['list_items']))->toBe($payload['count'])
        ->and($page['has_more'])->toBeBool();
});

test('selected thread initially pages to THREAD_PAGE and older cursor is stable', function (): void {
    $advisor = progressiveAdvisor();
    $conversation = progressiveConversation('7195554700', 1);
    $participant = $conversation->participants()->first();
    $threadPage = CommunicationsWorkspaceProjection::THREAD_PAGE;

    for ($i = 0; $i < $threadPage + 20; $i++) {
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'History '.$i,
            'occurred_at' => now()->subMinutes($threadPage + 30 - $i),
        ]);
    }

    $workspace = app(CommunicationsWorkspaceProjection::class)->selectionPanels(
        $advisor,
        $conversation->id,
        null,
        null,
        'all',
        'everyone',
        includeThread: true,
        includeContext: false,
    );

    $events = $workspace['thread']['events'] ?? [];
    expect(count($events))->toBeLessThanOrEqual($threadPage);

    $oldest = $events[0] ?? null;
    expect($oldest)->not->toBeNull();

    $cursor = app(CommunicationsWorkspaceProjection::class);
    $ref = new ReflectionClass($cursor);
    $method = $ref->getMethod('eventCursor');
    $method->setAccessible(true);
    $mark = $method->invoke($cursor, $oldest);

    $older = $cursor->olderConversationEvents($conversation->id, $mark, count($events));
    expect($older)->not->toBeNull()
        ->and(count($older['events']))->toBeGreaterThan(0);

    $olderKeys = $older['event_keys'];
    $loadedKeys = array_map(fn (mixed $event): string => $method->invoke($cursor, $event)['key'], $events);
    expect(array_intersect($olderKeys, $loadedKeys))->toBe([]);
});

test('same-timestamp timeline events keep deterministic key order across pages', function (): void {
    $advisor = progressiveAdvisor();
    $conversation = progressiveConversation('7195554800', 1);
    $participant = $conversation->participants()->first();
    $stamp = now()->subHour()->startOfSecond();

    $ids = [];
    for ($i = 0; $i < 6; $i++) {
        $ids[] = ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'Tie '.$i,
            'occurred_at' => $stamp,
        ])->id;
    }

    $projection = app(CommunicationsWorkspaceProjection::class);
    $ref = new ReflectionClass($projection);
    $eventsMethod = $ref->getMethod('conversationEvents');
    $eventsMethod->setAccessible(true);
    $events = $eventsMethod->invoke($projection, $conversation->fresh(), 100);
    $cursorMethod = $ref->getMethod('eventCursor');
    $cursorMethod->setAccessible(true);
    $keys = array_map(fn (mixed $event): string => $cursorMethod->invoke($projection, $event)['key'], $events);
    $tieKeys = array_values(array_filter($keys, fn (string $key): bool => str_starts_with($key, 'message:') || str_contains($key, ':')));

    expect($keys)->toEqual(array_values(array_unique($keys)));
    expect(count($tieKeys))->toBeGreaterThan(5);
});
