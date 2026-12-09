<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\ShopTurnAttentionQueue;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationAdoption;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create();
    $this->advisor->assignRole(ArkRole::Advisor->value);
});

/**
 * @return list<string>
 */
function inboxListKeys(User $viewer, string $filter = 'all'): array
{
    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $viewer,
        null,
        null,
        null,
        turnFilter: null,
        listFilter: $filter,
    );

    return collect($workspace['list_items'] ?? [])
        ->pluck('key')
        ->map(fn ($key): string => (string) $key)
        ->values()
        ->all();
}

test('identity-only customer hub does not appear in All or Needs', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Empty',
        'last_name' => 'Hub',
        'phone' => '7195551001',
        'email' => 'empty.hub@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    expect($hub->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and($hub->messages()->count())->toBe(0);

    $this->actingAs($this->advisor);
    $allKeys = inboxListKeys($this->advisor, 'all');
    $needsKeys = inboxListKeys($this->advisor, 'needs');

    expect($allKeys)->not->toContain('conversation:'.$hub->id)
        ->and($needsKeys)->not->toContain('conversation:'.$hub->id);

    $counts = app(ConversationWork::class)->counts();
    expect(app(ConversationWork::class)->applyLane(Conversation::query(), 'all')->whereKey($hub->id)->exists())->toBeFalse()
        ->and(app(ConversationWork::class)->applyLane(Conversation::query(), 'needs')->whereKey($hub->id)->exists())->toBeFalse()
        ->and($counts['needs'])->toBe(app(ConversationWork::class)->applyLane(Conversation::query(), 'needs')->count());
});

test('historical endpoint claim does not change communication ordering', function (): void {
    $older = Customer::query()->create([
        'first_name' => 'Older',
        'last_name' => 'Msg',
        'phone' => '7195552001',
        'email' => 'older@example.test',
    ]);
    $newer = Customer::query()->create([
        'first_name' => 'Newer',
        'last_name' => 'Msg',
        'phone' => '7195552002',
        'email' => 'newer@example.test',
    ]);

    $oldPhone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195552001',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);
    $newPhone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195552002',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);

    $participants = app(ConversationParticipantResolver::class);
    $recorder = app(ConversationRecorder::class);
    $recorder->record(
        $oldPhone,
        $participants->customer($oldPhone, $older),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Older message',
        occurredAt: Carbon::parse('2026-11-01 10:00:00'),
    );
    $recorder->record(
        $newPhone,
        $participants->customer($newPhone, $newer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Newer message',
        occurredAt: Carbon::parse('2026-11-10 10:00:00'),
    );

    $this->actingAs($this->advisor);
    $before = inboxListKeys($this->advisor, 'all');
    $beforePos = array_values(array_filter(
        $before,
        fn (string $key): bool => in_array($key, ['conversation:'.$oldPhone->id, 'conversation:'.$newPhone->id], true),
    ));
    expect($beforePos)->toBe([
        'conversation:'.$newPhone->id,
        'conversation:'.$oldPhone->id,
    ]);

    // Claim stamps customer_id and may redirect the endpoint to a customer hub —
    // that must not reorder by updated_at (newer message stays first).
    app(ConversationAdoption::class)->adopt($oldPhone->fresh(), $older);
    $oldPhone->refresh();
    expect($oldPhone->customer_id)->toBe($older->id)
        ->and($oldPhone->updated_at->greaterThan(Carbon::parse('2026-11-10 10:00:00')))->toBeTrue();

    $olderHub = Conversation::query()
        ->where('customer_id', $older->id)
        ->where('contact_surface', ConversationContactSurface::Customer)
        ->orderBy('id')
        ->first();
    expect($olderHub)->not->toBeNull();
    if ($oldPhone->canonical_conversation_id !== null) {
        expect((int) $oldPhone->canonical_conversation_id)->toBe((int) $olderHub->id);
    }

    $after = inboxListKeys($this->advisor, 'all');
    $olderAuthorityKey = 'conversation:'.(int) ($oldPhone->canonical_conversation_id ?? $oldPhone->id);
    $afterPos = array_values(array_filter(
        $after,
        fn (string $key): bool => in_array($key, [$olderAuthorityKey, 'conversation:'.$newPhone->id], true),
    ));

    expect($afterPos)->toBe([
        'conversation:'.$newPhone->id,
        $olderAuthorityKey,
    ]);
});

test('resolved conversation stays resolved and does not resurface from identity claim', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Resolved',
        'last_name' => 'Keep',
        'phone' => '7195553001',
        'email' => 'resolved.keep@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553001',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);
    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $phone,
        $participants->customer($phone, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Historical',
        occurredAt: Carbon::parse('2026-09-01 12:00:00'),
    );
    $phone = app(ConversationWork::class)->resolve($phone->fresh(), $this->advisor);
    expect($phone->status)->toBe(ConversationStatus::Resolved);

    app(ConversationAdoption::class)->adopt($phone->fresh(), $customer);
    $phone->refresh();

    expect($phone->status)->toBe(ConversationStatus::Resolved)
        ->and($phone->customer_id)->toBe($customer->id);

    $this->actingAs($this->advisor);
    $needsKeys = inboxListKeys($this->advisor, 'needs');
    expect($needsKeys)->not->toContain('conversation:'.$phone->id);
});

test('actual inbound message surfaces the conversation in Needs without manual markNeedsAttention', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Inbound',
        'last_name' => 'Now',
        'phone' => '7195554001',
        'email' => 'inbound.now@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    expect(inboxListKeys($this->advisor, 'needs'))->not->toContain('conversation:'.$hub->id);

    $participants = app(ConversationParticipantResolver::class);
    // ConversationRecorder inbound path calls posture->recordInbound automatically.
    app(ConversationRecorder::class)->record(
        $hub,
        $participants->customer($hub, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Need help',
        occurredAt: now(),
    );

    $hub->refresh();
    expect($hub->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($hub->status)->toBe(ConversationStatus::Open);

    $this->actingAs($this->advisor);
    expect(inboxListKeys($this->advisor, 'needs'))->toContain('conversation:'.$hub->id)
        ->and(inboxListKeys($this->advisor, 'all'))->toContain('conversation:'.$hub->id);
});

test('call-only customer hubs remain discoverable for missed and answered calls', function (): void {
    foreach ([
        ['sid' => 'CAmissed-hub', 'status' => CallSessionStatus::Missed, 'phone' => '7195558101'],
        ['sid' => 'CAanswered-hub', 'status' => CallSessionStatus::Answered, 'phone' => '7195558102'],
    ] as $case) {
        $customer = Customer::query()->create([
            'first_name' => 'Call',
            'last_name' => $case['sid'],
            'phone' => $case['phone'],
            'email' => strtolower($case['sid']).'@example.test',
        ]);
        $hub = app(ConversationResolver::class)->forCustomer($customer);
        expect($hub->messages()->count())->toBe(0);

        CallSession::query()->create([
            'provider' => 'twilio',
            'provider_call_sid' => $case['sid'],
            'direction' => CallSessionDirection::Inbound,
            'from_number' => '+1'.$case['phone'],
            'to_number' => '+17195559999',
            'normalized_from' => $case['phone'],
            'normalized_to' => '7195559999',
            'status' => $case['status'],
            'customer_id' => $customer->id,
            'started_at' => now()->subMinutes(5),
            'ended_at' => now()->subMinutes(4),
        ]);

        $this->actingAs($this->advisor);
        expect(inboxListKeys($this->advisor, 'all'))->toContain('conversation:'.$hub->id);
    }
});

test('phone fallback does not attach a call explicitly owned by another customer', function (): void {
    $owner = Customer::query()->create([
        'first_name' => 'Owner',
        'last_name' => 'OfCall',
        'phone' => '7195558701',
        'email' => 'owner.ofcall@example.test',
    ]);
    $other = Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'SharedPhone',
        'phone' => '7195558701', // shared / reassigned number
        'email' => 'other.shared@example.test',
    ]);
    $ownerHub = app(ConversationResolver::class)->forCustomer($owner);
    $otherHub = app(ConversationResolver::class)->forCustomer($other);
    expect($ownerHub->messages()->count())->toBe(0)
        ->and($otherHub->messages()->count())->toBe(0);

    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAowned-other-customer',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195558701',
        'to_number' => '+17195559999',
        'normalized_from' => '7195558701',
        'normalized_to' => '7195559999',
        'status' => CallSessionStatus::Missed,
        'customer_id' => $owner->id, // explicit owner — must not surface the other hub
        'started_at' => now()->subMinutes(3),
        'ended_at' => now()->subMinutes(2),
    ]);

    $this->actingAs($this->advisor);
    $all = inboxListKeys($this->advisor, 'all');
    expect($all)->toContain('conversation:'.$ownerHub->id)
        ->and($all)->not->toContain('conversation:'.$otherHub->id);
});

test('unowned call by phone still surfaces the matching customer hub', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Unowned',
        'last_name' => 'CallMatch',
        'phone' => '7195558702',
        'email' => 'unowned.call@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAunowned-phone-match',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195558702',
        'to_number' => '+17195559999',
        'normalized_from' => '7195558702',
        'normalized_to' => '7195559999',
        'status' => CallSessionStatus::Missed,
        'customer_id' => null,
        'started_at' => now()->subMinutes(3),
        'ended_at' => now()->subMinutes(2),
    ]);

    $this->actingAs($this->advisor);
    expect(inboxListKeys($this->advisor, 'all'))->toContain('conversation:'.$hub->id);
});

test('SMS-only and email-only hubs with messages remain discoverable', function (): void {
    $smsCustomer = Customer::query()->create([
        'first_name' => 'Sms',
        'last_name' => 'Only',
        'phone' => '7195558201',
        'email' => null,
    ]);
    $smsHub = app(ConversationResolver::class)->forCustomer($smsCustomer);
    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $smsHub,
        $participants->customer($smsHub, $smsCustomer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'SMS only',
        occurredAt: now()->subMinute(),
    );

    $emailCustomer = Customer::query()->create([
        'first_name' => 'Email',
        'last_name' => 'Only',
        'phone' => null,
        'email' => 'email.only@example.test',
    ]);
    $emailHub = app(ConversationResolver::class)->forCustomer($emailCustomer);
    app(ConversationRecorder::class)->record(
        $emailHub,
        $participants->customer($emailHub, $emailCustomer),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'Email only',
        occurredAt: now()->subMinute(),
    );

    $this->actingAs($this->advisor);
    $all = inboxListKeys($this->advisor, 'all');
    expect($all)->toContain('conversation:'.$smsHub->id)
        ->and($all)->toContain('conversation:'.$emailHub->id);
});

test('hub plus historical phone endpoint does not duplicate and keeps the phone history row', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Both',
        'last_name' => 'Ends',
        'phone' => '7195558301',
        'email' => 'both.ends@example.test',
    ]);
    $phone = Conversation::query()->create([
        'customer_id' => $customer->id,
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558301',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $phone,
        $participants->customer($phone, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'On phone endpoint',
        occurredAt: now(),
    );

    $this->actingAs($this->advisor);
    $phone->refresh();
    expect($phone->canonical_conversation_id)->not->toBeNull()
        ->and((int) $phone->canonical_conversation_id)->toBe((int) $hub->id);

    $keys = collect(inboxListKeys($this->advisor, 'all'))
        ->filter(fn (string $key): bool => in_array($key, ['conversation:'.$phone->id, 'conversation:'.$hub->id], true))
        ->values()
        ->all();

    // Canonical authority: redirected phone is storage; the customer hub is the Inbox row.
    expect($keys)->toHaveCount(1)
        ->and($keys[0])->toBe('conversation:'.$hub->id);
});

test('explicit staff follow-up keeps an otherwise empty hub in Waiting', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Follow',
        'last_name' => 'Up',
        'phone' => '7195558401',
        'email' => 'follow.up@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    app(ConversationWork::class)->followUp($hub->fresh(), $this->advisor, now()->addDay());

    $this->actingAs($this->advisor);
    expect(inboxListKeys($this->advisor, 'waiting'))->toContain('conversation:'.$hub->id)
        ->and(inboxListKeys($this->advisor, 'all'))->toContain('conversation:'.$hub->id);
});

test('pagination after an activity cursor includes later null-activity rows without duplicates', function (): void {
    $this->actingAs($this->advisor);
    $workspace = app(CommunicationsWorkspaceProjection::class);
    $pageSize = CommunicationsWorkspaceProjection::LIST_PAGE_SIZE;
    $participants = app(ConversationParticipantResolver::class);

    $activeKeys = [];
    for ($i = 0; $i < $pageSize + 5; $i++) {
        $phoneDigits = '719555'.str_pad((string) (8600 + $i), 4, '0', STR_PAD_LEFT);
        $customer = Customer::query()->create([
            'first_name' => 'Page',
            'last_name' => 'Active'.$i,
            'phone' => $phoneDigits,
            'email' => 'page.active'.$i.'@example.test',
        ]);
        $phone = Conversation::query()->create([
            'customer_id' => $customer->id,
            'contact_surface' => ConversationContactSurface::Phone,
            'contact_address' => $phoneDigits,
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
        ]);
        app(ConversationRecorder::class)->record(
            $phone,
            $participants->customer($phone, $customer),
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            'Active page row '.$i,
            occurredAt: now()->subSeconds($i + 1),
        );
        $activeKeys[] = 'conversation:'.$phone->id;
    }

    // Phone rows with no messages sort as null activity (still eligible; not customer hubs).
    $nullActivity = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195558999',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);
    $nullKey = 'conversation:'.$nullActivity->id;

    $seen = [];
    $page = $workspace->inbox($this->advisor, null, null, null, null, null, 'all', 'everyone');
    $items = $page['list_items'] ?? [];
    expect($items)->not->toBeEmpty();
    expect(collect($items)->pluck('key')->all())->not->toContain($nullKey);

    $more = (bool) ($page['list_truncated'] ?? false);
    for ($guard = 0; $guard < 8; $guard++) {
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            expect($seen)->not->toContain($key);
            $seen[] = $key;
        }

        if (! $more) {
            break;
        }

        $last = $items[array_key_last($items)] ?? null;
        if ($last === null) {
            break;
        }

        $page = $workspace->inboxAppendPage(
            $this->advisor,
            'all',
            'everyone',
            null,
            (string) ($last['key'] ?? ''),
            (string) ($last['sort_at'] ?? ''),
        );
        $items = $page['list_items'] ?? [];
        $more = (bool) ($page['has_more'] ?? false);
        if ($items === []) {
            break;
        }
    }

    expect($seen)->toContain($nullKey);
    foreach ($activeKeys as $activeKey) {
        expect($seen)->toContain($activeKey);
    }
    expect(array_values(array_unique($seen)))->toBe($seen);
});

test('equal-activity pagination uses numeric conversation ids across digit lengths', function (): void {
    $this->actingAs($this->advisor);
    $workspace = app(CommunicationsWorkspaceProjection::class);
    $participants = app(ConversationParticipantResolver::class);
    $occurredAt = now()->subMinutes(30);
    $created = [];

    // Enough rows to include both 1-digit and 2-digit ids in a fresh test database.
    for ($i = 0; $i < 12; $i++) {
        $phoneDigits = '719555'.str_pad((string) (8900 + $i), 4, '0', STR_PAD_LEFT);
        $customer = Customer::query()->create([
            'first_name' => 'Digit',
            'last_name' => 'Len'.$i,
            'phone' => $phoneDigits,
            'email' => 'digit.len'.$i.'@example.test',
        ]);
        $phone = Conversation::query()->create([
            'customer_id' => $customer->id,
            'contact_surface' => ConversationContactSurface::Phone,
            'contact_address' => $phoneDigits,
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
        ]);
        app(ConversationRecorder::class)->record(
            $phone,
            $participants->customer($phone, $customer),
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            'Same activity clock',
            occurredAt: $occurredAt,
        );
        $created[] = $phone->id;
    }

    sort($created);
    expect(min($created))->toBeLessThan(10)
        ->and(max($created))->toBeGreaterThanOrEqual(10);

    $page = $workspace->inbox($this->advisor, null, null, null, null, null, 'all', 'everyone');
    $equalKeys = collect($page['list_items'] ?? [])
        ->filter(fn (array $item): bool => str_starts_with((string) ($item['key'] ?? ''), 'conversation:')
            && in_array((int) substr((string) $item['key'], strlen('conversation:')), $created, true))
        ->values();

    $idsInListOrder = $equalKeys
        ->map(fn (array $item): int => (int) substr((string) $item['key'], strlen('conversation:')))
        ->all();
    $expectedDesc = $created;
    rsort($expectedDesc);
    expect($idsInListOrder)->toBe($expectedDesc);

    // Cursor after the highest equal-activity id (2 digits) must still deliver lower 1-digit ids.
    $highId = max($created);
    $lowId = min($created);
    $cursorKey = 'conversation:'.$highId;
    $cursorSort = (string) ($equalKeys->firstWhere('key', $cursorKey)['sort_at']
        ?? $equalKeys->first()['sort_at']
        ?? '');

    $append = $workspace->inboxAppendPage(
        $this->advisor,
        'all',
        'everyone',
        null,
        $cursorKey,
        $cursorSort,
    );
    $appendIds = collect($append['list_items'] ?? [])
        ->pluck('key')
        ->map(function (string $key): ?int {
            return str_starts_with($key, 'conversation:')
                ? (int) substr($key, strlen('conversation:'))
                : null;
        })
        ->filter()
        ->values()
        ->all();

    expect($appendIds)->toContain($lowId)
        ->and($appendIds)->not->toContain($highId)
        ->and(array_values(array_unique($appendIds)))->toBe(array_values($appendIds));
});

test('explicit resolve and reopen preserve staff decisions', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Staff',
        'last_name' => 'Decision',
        'phone' => '7195555001',
        'email' => 'staff.decision@example.test',
    ]);
    $phone = Conversation::query()->create([
        'customer_id' => $customer->id,
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195555001',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);
    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $phone,
        $participants->customer($phone, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Ping',
        occurredAt: now()->subHour(),
    );

    $work = app(ConversationWork::class);
    $resolved = $work->resolve($phone->fresh(), $this->advisor);
    expect($resolved->status)->toBe(ConversationStatus::Resolved)
        ->and($work->lane($resolved))->toBe('resolved');

    $reopened = $work->markNeedsAttention($resolved->fresh());
    expect($reopened->status)->toBe(ConversationStatus::Open)
        ->and($work->lane($reopened))->toBe('needs');
});

test('Advisor shop-turn queue uses the same Needs membership as the Inbox lane', function (): void {
    $empty = Customer::query()->create([
        'first_name' => 'Badge',
        'last_name' => 'Empty',
        'phone' => '7195556001',
        'email' => 'badge.empty@example.test',
    ]);
    $emptyHub = app(ConversationResolver::class)->forCustomer($empty);

    $active = Customer::query()->create([
        'first_name' => 'Badge',
        'last_name' => 'Active',
        'phone' => '7195556002',
        'email' => 'badge.active@example.test',
    ]);
    $phone = Conversation::query()->create([
        'customer_id' => $active->id,
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195556002',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => null,
    ]);
    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $phone,
        $participants->customer($phone, $active),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Help',
        occurredAt: now(),
    );

    $laneIds = app(ConversationWork::class)->applyLane(Conversation::query(), 'needs')->pluck('id')->all();
    $queueIds = collect(app(ShopTurnAttentionQueue::class)->rowsFor($this->advisor))
        ->pluck('conversation_id')
        ->filter()
        ->map(fn ($id): int => (int) $id)
        ->all();

    expect($laneIds)->not->toContain($emptyHub->id)
        ->and($laneIds)->toContain($phone->id)
        ->and($queueIds)->not->toContain($emptyHub->id)
        ->and($queueIds)->toContain($phone->id);
});

test('Advisor shop-turn queue preserves oldest posture_changed_at first', function (): void {
    $participants = app(ConversationParticipantResolver::class);

    $olderCustomer = Customer::query()->create([
        'first_name' => 'Older',
        'last_name' => 'Posture',
        'phone' => '7195556101',
        'email' => 'older.posture@example.test',
    ]);
    $older = Conversation::query()->create([
        'customer_id' => $olderCustomer->id,
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195556101',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subHours(3),
    ]);
    app(ConversationRecorder::class)->record(
        $older,
        $participants->customer($older, $olderCustomer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Older',
        occurredAt: now()->subHours(3),
    );
    $older->forceFill(['posture_changed_at' => now()->subHours(3)])->save();

    $newerCustomer = Customer::query()->create([
        'first_name' => 'Newer',
        'last_name' => 'Posture',
        'phone' => '7195556102',
        'email' => 'newer.posture@example.test',
    ]);
    $newer = Conversation::query()->create([
        'customer_id' => $newerCustomer->id,
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195556102',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subHour(),
    ]);
    app(ConversationRecorder::class)->record(
        $newer,
        $participants->customer($newer, $newerCustomer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Newer',
        occurredAt: now()->subHour(),
    );
    $newer->forceFill(['posture_changed_at' => now()->subHour()])->save();

    $queueIds = collect(app(ShopTurnAttentionQueue::class)->rowsFor($this->advisor))
        ->pluck('conversation_id')
        ->filter()
        ->map(fn ($id): int => (int) $id)
        ->values()
        ->all();

    $olderPos = array_search($older->id, $queueIds, true);
    $newerPos = array_search($newer->id, $queueIds, true);

    expect($olderPos)->not->toBeFalse()
        ->and($newerPos)->not->toBeFalse()
        ->and($olderPos)->toBeLessThan($newerPos);
});

test('unified customer discussion does not duplicate Inbox rows for hub plus phone', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Unified',
        'last_name' => 'One',
        'phone' => '7195557001',
        'email' => 'unified.one@example.test',
    ]);
    $phone = Conversation::query()->create([
        'customer_id' => $customer->id,
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557001',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $phone,
        $participants->customer($phone, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Hello',
        occurredAt: now(),
    );

    $this->actingAs($this->advisor);
    $phone->refresh();
    expect($phone->canonical_conversation_id)->not->toBeNull()
        ->and((int) $phone->canonical_conversation_id)->toBe((int) $hub->id);

    $keys = inboxListKeys($this->advisor, 'all');
    $customerRows = collect($keys)->filter(function (string $key) use ($phone, $hub): bool {
        return in_array($key, ['conversation:'.$phone->id, 'conversation:'.$hub->id], true);
    })->values()->all();

    // One canonical Inbox row for the customer discussion (hub), not hub+phone duplicates.
    expect($customerRows)->toHaveCount(1)
        ->and($customerRows[0])->toBe('conversation:'.$hub->id);
});

test('pre-migration null last_communication_at pages by real message history without duplicates', function (): void {
    // Representative upgrade rows: messages/calls exist, Stage 1 clock column is null.
    $pageSize = CommunicationsWorkspaceProjection::LIST_PAGE_SIZE;

    // Empty identity-only hub stays excluded even when sibling historical phones exist.
    $emptyCustomer = Customer::query()->create([
        'first_name' => 'Empty',
        'last_name' => 'Upgrade',
        'phone' => '7195569999',
        'email' => 'empty.upgrade@example.test',
    ]);
    $emptyHub = app(ConversationResolver::class)->forCustomer($emptyCustomer);

    // Owned historical call (null conversation_id, customer stamped) remains on that customer
    // after hub adoption — not on a foreign phone authority.
    $ownedCustomer = Customer::query()->create([
        'first_name' => 'Owned',
        'last_name' => 'Call',
        'phone' => '7195568888',
        'email' => 'owned.call@example.test',
    ]);
    $ownedPhone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195568888',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'last_communication_at' => null,
    ]);
    app(ConversationRecorder::class)->record(
        $ownedPhone,
        app(ConversationParticipantResolver::class)->customer($ownedPhone, $ownedCustomer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Owned sms',
        occurredAt: Carbon::parse('2026-09-15 09:00:00'),
    );
    $ownedPhone->forceFill(['last_communication_at' => null])->saveQuietly();
    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CA-pre-mig-owned',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195568888',
        'to_number' => '+17195550000',
        'normalized_from' => '7195568888',
        'normalized_to' => '7195550000',
        'customer_id' => $ownedCustomer->id,
        'conversation_id' => null,
        'status' => CallSessionStatus::Completed,
        'started_at' => Carbon::parse('2026-09-15 08:30:00'),
        'ended_at' => Carbon::parse('2026-09-15 08:35:00'),
    ]);
    $ownedHub = app(ConversationResolver::class)->forCustomer($ownedCustomer);

    $conversations = [];
    for ($i = 0; $i < $pageSize + 12; $i++) {
        $phone = '719556'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        $conversation = Conversation::query()->create([
            'contact_surface' => ConversationContactSurface::Phone,
            'contact_address' => $phone,
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
            'last_communication_at' => null,
        ]);
        $participant = app(ConversationParticipantResolver::class)->customer($conversation, null, 'Hist'.$i);
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'Pre-migration '.$i,
            // Newer than the owned fixture so list ordering is driven by these rows.
            'occurred_at' => Carbon::parse('2026-10-01 12:00:00')->addMinutes($i),
        ]);
        expect($conversation->fresh()->last_communication_at)->toBeNull();
        $conversations[] = $conversation;
    }

    $this->actingAs($this->advisor);
    $first = app(CommunicationsWorkspaceProjection::class)->inbox(
        $this->advisor,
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
    expect(count($firstKeys))->toBe($pageSize)
        ->and(count(array_unique($firstKeys)))->toBe($pageSize)
        ->and($firstKeys)->not->toContain('conversation:'.$emptyHub->id);

    $newest = $conversations[$pageSize + 11];
    $oldest = $conversations[0];
    expect($firstKeys[0])->toBe('conversation:'.$newest->id);

    $last = $first['list_items'][array_key_last($first['list_items'])];
    $append = app(CommunicationsWorkspaceProjection::class)->inboxAppendPage(
        $this->advisor,
        'all',
        'everyone',
        null,
        (string) $last['key'],
        (string) ($last['sort_at'] ?? ''),
    );
    $appendKeys = array_map(fn (array $item): string => (string) $item['key'], $append['list_items']);
    expect(count($appendKeys))->toBeGreaterThan(0)
        ->and(array_intersect($firstKeys, $appendKeys))->toBe([])
        ->and(count(array_unique([...$firstKeys, ...$appendKeys])))->toBe(count($firstKeys) + count($appendKeys))
        ->and($appendKeys)->toContain('conversation:'.$oldest->id);

    // Administrative resolve must not promote an old conversation above newer history.
    app(ConversationWork::class)->resolve($oldest->fresh(), $this->advisor);
    $oldest->forceFill([
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'last_communication_at' => null,
        'updated_at' => now(),
    ])->saveQuietly();
    $afterAdmin = app(CommunicationsWorkspaceProjection::class)->inbox(
        $this->advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
        'everyone',
        $pageSize + 20,
    );
    $afterKeys = array_map(fn (array $item): string => (string) $item['key'], $afterAdmin['list_items']);
    $newestPos = array_search('conversation:'.$newest->id, $afterKeys, true);
    $oldestPos = array_search('conversation:'.$oldest->id, $afterKeys, true);
    expect($newestPos)->toBeInt()
        ->and($oldestPos)->toBeInt()
        ->and($newestPos)->toBeLessThan($oldestPos);

    // Owned historical call remains visible under this customer's ownership after hub claim.
    $ownedPhone->refresh();
    $ownedCalls = app(\App\Ark\Operations\Telephony\CallSessionTimeline::class)
        ->forCustomer($ownedCustomer, 20);
    expect($ownedCalls->pluck('provider_call_sid')->all())->toContain('CA-pre-mig-owned')
        ->and($ownedHub->fresh()->id)->toBeInt()
        ->and($ownedPhone->canonical_conversation_id)->not->toBeNull();
});
