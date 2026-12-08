<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\ShopTurnAttentionQueue;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationAdoption;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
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

    // Claim stamps customer_id and bumps updated_at — must not reorder by that stamp.
    app(ConversationAdoption::class)->adopt($oldPhone->fresh(), $older);
    $oldPhone->refresh();
    expect($oldPhone->customer_id)->toBe($older->id)
        ->and($oldPhone->updated_at->greaterThan(Carbon::parse('2026-11-10 10:00:00')))->toBeTrue();

    $after = inboxListKeys($this->advisor, 'all');
    $afterPos = array_values(array_filter(
        $after,
        fn (string $key): bool => in_array($key, ['conversation:'.$oldPhone->id, 'conversation:'.$newPhone->id], true),
    ));

    expect($afterPos)->toBe($beforePos)
        ->and($afterPos[0] ?? null)->toBe('conversation:'.$newPhone->id)
        ->and($afterPos[1] ?? null)->toBe('conversation:'.$oldPhone->id);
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

test('actual inbound message surfaces the conversation in Needs', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Inbound',
        'last_name' => 'Now',
        'phone' => '7195554001',
        'email' => 'inbound.now@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    expect(inboxListKeys($this->advisor, 'needs'))->not->toContain('conversation:'.$hub->id);

    $participants = app(ConversationParticipantResolver::class);
    app(ConversationRecorder::class)->record(
        $hub,
        $participants->customer($hub, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Need help',
        occurredAt: now(),
    );
    app(ConversationWork::class)->markNeedsAttention($hub->fresh());

    $this->actingAs($this->advisor);
    expect(inboxListKeys($this->advisor, 'needs'))->toContain('conversation:'.$hub->id)
        ->and(inboxListKeys($this->advisor, 'all'))->toContain('conversation:'.$hub->id);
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
    $keys = inboxListKeys($this->advisor, 'all');
    $customerRows = collect($keys)->filter(function (string $key) use ($phone, $hub): bool {
        return in_array($key, ['conversation:'.$phone->id, 'conversation:'.$hub->id], true);
    })->values()->all();

    // Empty hub excluded; phone with history remains — at most one row for this customer discussion.
    expect($customerRows)->toHaveCount(1)
        ->and($customerRows[0])->toBe('conversation:'.$phone->id);
});
