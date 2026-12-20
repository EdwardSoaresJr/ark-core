<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceListDedupe;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\CommunicationsWorkspaceRedirect;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Platform\Communications\PlatformCommunicationsInboxProjection;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FakeStanclTenancy;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    Http::fake();
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('call_sessions', 'conversation_id')
        || ! Schema::hasColumn('conversations', 'last_communication_at')) {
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
        'conversation_id' => $conversation->id,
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

    $rows = collect($inbox['list_items'] ?? $inbox['list'] ?? []);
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

it('pages All by canonical identity without listing redirected endpoints or call kinds', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);

    $phones = [
        PhoneNumber::normalize('7195553101'),
        PhoneNumber::normalize('7195553102'),
        PhoneNumber::normalize('7195553103'),
    ];

    $hubs = [];
    foreach ($phones as $index => $phone) {
        $endpoint = $resolver->forPhone($phone);
        $recorder->record(
            $endpoint,
            app(ConversationParticipantResolver::class)->customer($endpoint, null, 'Page'.$index),
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            'msg '.$index,
        );
        $customer = Customer::query()->create([
            'first_name' => 'Page',
            'last_name' => (string) $index,
            'phone' => $phone,
            'email' => "page{$index}@example.test",
        ]);
        $hubs[] = $resolver->forCustomer($customer);
        $endpoint->refresh();
        expect($endpoint->canonical_conversation_id)->not->toBeNull();
    }

    $inbox = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'all',
    );

    $rows = collect($inbox['list_items'] ?? []);
    $keys = $rows->pluck('key')->all();
    $hubKeys = array_map(fn (Conversation $hub): string => 'conversation:'.$hub->id, $hubs);
    $redirectedKeys = Conversation::query()
        ->whereNotNull('canonical_conversation_id')
        ->pluck('id')
        ->map(fn ($id): string => 'conversation:'.$id)
        ->all();

    expect($rows->where('kind', 'call'))->toHaveCount(0)
        ->and(array_values(array_intersect($keys, $hubKeys)))->toHaveCount(3)
        ->and(array_values(array_intersect($keys, $redirectedKeys)))->toBeEmpty()
        ->and(array_values(array_unique($keys)))->toEqual(array_values($keys));

    $first = $rows->firstWhere('key', $hubKeys[0]);
    expect($first)->not->toBeNull();

    $append = app(CommunicationsWorkspaceProjection::class)->inboxAppendPage(
        $advisor,
        'all',
        'everyone',
        null,
        (string) $first['key'],
        (string) ($first['sort_at'] ?? ''),
    );
    $appendKeys = collect($append['list_items'] ?? [])->pluck('key')->all();

    expect($appendKeys)->not->toContain($hubKeys[0])
        ->and(array_values(array_intersect($appendKeys, $redirectedKeys)))->toBeEmpty()
        ->and(collect($append['list_items'] ?? [])->where('kind', 'call'))->toHaveCount(0);
});

it('opens completed call selection with the universal conversation composer and timeline events', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = PhoneNumber::normalize('7195553201');
    $conversation = app(ConversationResolver::class)->forPhone($phone);
    app(ConversationRecorder::class)->record(
        $conversation,
        app(ConversationParticipantResolver::class)->customer($conversation, null, 'Uni'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'sms body',
    );

    $session = CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-stage2-composer',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinutes(2),
        'ended_at' => now()->subMinute(),
        'conversation_id' => $conversation->id,
    ]);

    $inbox = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        (int) $session->id,
        null,
        null,
        'all',
    );

    $thread = $inbox['thread'] ?? null;
    $composer = is_array($thread) ? ($thread['composer'] ?? null) : null;
    $events = collect(is_array($thread) ? ($thread['events'] ?? []) : []);

    expect($inbox['selected']['key'] ?? null)->toBe('conversation:'.$conversation->id)
        ->and($composer)->toBeArray()
        ->and($composer['kind'] ?? null)->not->toBe('call')
        ->and($composer['conversation'] ?? null)->not->toBeNull()
        ->and($events->isNotEmpty())->toBeTrue();
});

it('keeps one Inbox identity under FakeStancl hosted lifecycle', function (): void {
    FakeStanclTenancy::enable();

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = PhoneNumber::normalize('7195553301');
    $resolver = app(ConversationResolver::class);
    $endpoint = $resolver->forPhone($phone);
    app(ConversationRecorder::class)->record(
        $endpoint,
        app(ConversationParticipantResolver::class)->customer($endpoint, null, 'Hosted'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'hosted sms',
    );

    CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-stage2-hosted',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinute(),
        'ended_at' => now(),
        'conversation_id' => $endpoint->id,
    ]);

    $customer = Customer::query()->create([
        'first_name' => 'Hosted',
        'last_name' => 'Stancl',
        'phone' => $phone,
        'email' => 'hosted-stancl@example.test',
    ]);
    $hub = $resolver->forCustomer($customer);

    $inbox = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        (int) $hub->id,
        null,
        null,
        null,
        null,
        'all',
    );

    $rows = collect($inbox['list_items'] ?? []);
    $matching = $rows->filter(
        fn (array $row): bool => ($row['key'] ?? '') === 'conversation:'.$hub->id
            || (int) ($row['customer_id'] ?? 0) === (int) $customer->id
    );

    expect(FakeStanclTenancy::$instance?->initialized)->toBeTrue()
        ->and($rows->where('kind', 'call'))->toHaveCount(0)
        ->and($matching->count())->toBe(1)
        ->and($inbox['selected']['key'] ?? null)->toBe('conversation:'.$hub->id)
        ->and(($inbox['thread']['composer']['kind'] ?? null))->not->toBe('call');
});

it('projects new outbound and answered inbound non-customer calls into the inbox without recordings or duplicates', function () {
    $user = User::factory()->create();

    $first = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAwarranty00000000000000000000001',
        'direction' => CallSessionDirection::Outbound,
        'from_number' => 'sip:wp820@lnp-chelton.sip.twilio.com',
        'to_number' => '+13037998613',
        'normalized_from' => '7194136227',
        'normalized_to' => '3037998613',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subHours(3),
        'ended_at' => now()->subHours(3)->addMinutes(8),
    ]);

    $second = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAwarranty00000000000000000000002',
        'direction' => CallSessionDirection::Outbound,
        'from_number' => 'sip:wp820@lnp-chelton.sip.twilio.com',
        'to_number' => '+13037998613',
        'normalized_from' => '7194136227',
        'normalized_to' => '3037998613',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subHour()->addMinutes(5),
    ]);

    $inbound = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAunknownin0000000000000000000001',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+18633036333',
        'to_number' => '+17194136227',
        'normalized_from' => '8633036333',
        'normalized_to' => '7194136227',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subMinutes(30),
        'answered_at' => now()->subMinutes(30)->addSeconds(5),
        'ended_at' => now()->subMinutes(28),
    ]);

    $warrantyConvs = Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Phone)
        ->where('contact_address', '3037998613')
        ->get();

    expect($warrantyConvs)->toHaveCount(1);
    expect($warrantyConvs->first()->customer_id)->toBeNull();
    expect($first->fresh()->conversation_id)->toBe($warrantyConvs->first()->id);
    expect($second->fresh()->conversation_id)->toBe($warrantyConvs->first()->id);

    $inboundConv = Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Phone)
        ->where('contact_address', '8633036333')
        ->sole();

    expect($inboundConv->customer_id)->toBeNull();
    expect($inbound->fresh()->conversation_id)->toBe($inboundConv->id);
    expect($warrantyConvs->first()->fresh()->waiting_on)->toBe(ConversationWaitingOn::Customer);
    expect($inboundConv->fresh()->waiting_on)->toBe(ConversationWaitingOn::Customer);

    $projection = app(CommunicationsWorkspaceProjection::class)->inbox($user, null, null, null, null, null, 'all');
    $phones = collect($projection['list_items'] ?? [])->pluck('normalized_phone')->all();

    expect($phones)->toContain('3037998613');
    expect($phones)->toContain('8633036333');
});

it('projects historical orphan non-customer calls with null conversation_id into the inbox', function () {
    $user = User::factory()->create();

    $historical = CallSession::withoutEvents(fn () => CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAhistwarr00000000000000000000001',
        'direction' => CallSessionDirection::Outbound,
        'from_number' => 'sip:wp820@lnp-chelton.sip.twilio.com',
        'to_number' => '+13037998613',
        'normalized_from' => '7194136227',
        'normalized_to' => '3037998613',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'conversation_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subDays(2),
        'ended_at' => now()->subDays(2)->addMinutes(9),
    ]));

    expect(Conversation::query()->where('contact_address', '3037998613')->count())->toBe(0);

    $this->artisan('communications:backfill-activity-clocks', ['--link-orphan-calls' => true, '--apply' => true])->assertSuccessful();

    $projection = app(CommunicationsWorkspaceProjection::class)->inbox($user, null, null, null, null, null, 'all');
    $phones = collect($projection['list_items'] ?? [])->pluck('normalized_phone')->all();

    expect($phones)->toContain('3037998613');
    expect(Conversation::query()->where('contact_address', '3037998613')->count())->toBe(1);
    expect($historical->fresh()->conversation_id)->not->toBeNull();
});

it('links orphan calls older than the Inbox window without flooding Needs', function () {
    $user = User::factory()->create();

    $call = fn (string $sid, CallSessionDirection $direction, string $from, string $to, CallSessionStatus $status, int $daysAgo) => CallSession::withoutEvents(fn () => CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => $sid,
        'direction' => $direction,
        'from_number' => '+1'.$from,
        'to_number' => '+1'.$to,
        'normalized_from' => $from,
        'normalized_to' => $to,
        'status' => $status,
        'customer_id' => null,
        'conversation_id' => null,
        'started_at' => now()->subDays($daysAgo),
        'ended_at' => now()->subDays($daysAgo)->addMinutes(4),
    ]));

    $warrantyOld = $call('CAoldwarr1', CallSessionDirection::Outbound, '7194136227', '3037998613', CallSessionStatus::Completed, 40);
    $warrantyOlder = $call('CAoldwarr2', CallSessionDirection::Outbound, '7194136227', '3037998613', CallSessionStatus::Completed, 55);
    $missed = $call('CAoldmiss1', CallSessionDirection::Inbound, '8633036333', '7194136227', CallSessionStatus::Missed, 30);

    $this->artisan('communications:backfill-activity-clocks', ['--link-orphan-calls' => true])->assertSuccessful();

    expect(Conversation::query()->count())->toBe(0);
    expect($warrantyOld->fresh()->conversation_id)->toBeNull();

    $this->artisan('communications:backfill-activity-clocks', ['--link-orphan-calls' => true, '--apply' => true])->assertSuccessful();

    $warranty = Conversation::query()->where('contact_address', '3037998613')->sole();
    $caller = Conversation::query()->where('contact_address', '8633036333')->sole();

    expect($warrantyOld->fresh()->conversation_id)->toBe($warranty->id);
    expect($warrantyOlder->fresh()->conversation_id)->toBe($warranty->id);
    expect($missed->fresh()->conversation_id)->toBe($caller->id);
    expect($warranty->customer_id)->toBeNull();
    expect($caller->customer_id)->toBeNull();
    expect($warranty->waiting_on)->toBe(ConversationWaitingOn::Customer);
    expect($caller->waiting_on)->toBe(ConversationWaitingOn::Customer);

    $phones = collect(app(CommunicationsWorkspaceProjection::class)->inbox($user, null, null, null, null, null, 'all')['list_items'] ?? [])
        ->pluck('normalized_phone')
        ->all();

    expect($phones)->toContain('3037998613');
    expect($phones)->toContain('8633036333');

    $this->artisan('communications:backfill-activity-clocks', ['--link-orphan-calls' => true, '--apply' => true])->assertSuccessful();
    expect(Conversation::query()->count())->toBe(2);
});
