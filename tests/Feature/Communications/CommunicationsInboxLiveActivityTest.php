<?php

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
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerSmsConsentStatus;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function liveActivityConversation(string $phone, Carbon $occurredAt, ?Carbon $postureAt = null): Conversation
{
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => $postureAt ?? $occurredAt,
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
        'body' => 'Customer message '.$phone,
        'occurred_at' => $occurredAt,
    ]);

    return $conversation->fresh();
}

test('inbox order follows last communication activity not assignment or resolve posture', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $older = liveActivityConversation('7195558101', now()->subDays(3), now()->subDays(3));
    $newer = liveActivityConversation('7195558102', now()->subHour(), now()->subHour());

    $older->forceFill(['posture_changed_at' => now()])->save();
    app(ConversationWork::class)->assign($older, $advisor);
    app(ConversationWork::class)->resolve($newer, $advisor);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        listFilter: 'all',
    );

    $keys = collect($workspace['list_items'])->pluck('key')->values()->all();
    $newerIndex = array_search('conversation:'.$newer->id, $keys, true);
    $olderIndex = array_search('conversation:'.$older->id, $keys, true);

    expect($newerIndex)->toBeInt()
        ->and($olderIndex)->toBeInt()
        ->and($newerIndex)->toBeLessThan($olderIndex);

    $olderRow = collect($workspace['list_items'])->firstWhere('key', 'conversation:'.$older->id);
    expect(Carbon::parse($olderRow['sort_at'])->lt(now()->subDay()))->toBeTrue();
});

test('assignment and resolve do not fabricate new communication activity in the inbox fragment', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = liveActivityConversation('7195558110', now()->subDays(5), now()->subDays(5));
    $before = app(CommunicationsWorkspaceProjection::class)->pollSignature('all', $conversation->id);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'assign',
            'assign_to' => 'me',
            'filter' => 'all',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk();

    $assigned = $conversation->fresh();
    $afterAssign = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $assigned->id,
        null,
        null,
        listFilter: 'all',
    );
    $row = collect($afterAssign['list_items'])->firstWhere('key', 'conversation:'.$assigned->id);

    expect(Carbon::parse($row['sort_at'])->lt(now()->subDay()))->toBeTrue()
        ->and($assigned->posture_changed_at?->gt(now()->subMinute()))->toBeTrue();

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $assigned), [
            'action' => 'resolve',
            'filter' => 'all',
            'posture_changed_at' => optional($assigned->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk();

    $afterResolve = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $assigned->id,
        null,
        null,
        listFilter: 'all',
    );
    $resolvedRow = collect($afterResolve['list_items'])->firstWhere('key', 'conversation:'.$assigned->id);

    expect(Carbon::parse($resolvedRow['sort_at'])->lt(now()->subDay()))->toBeTrue();

    // Poll signature may change for workflow metadata, but list sort stays on communication time.
    expect($before)->not->toBe('')
        ->and($resolvedRow['snippet'])->toContain('Customer message');
});

test('new inbound communication changes the poll signature and appears in the fragment without a page reload', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $open = liveActivityConversation('7195558120', now()->subMinutes(30));
    $signature = app(CommunicationsWorkspaceProjection::class)->pollSignature('all', $open->id);

    $unchanged = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'conversation' => $open->id,
            'signature' => $signature,
        ]))
        ->assertOk()
        ->json();

    expect($unchanged['unchanged'] ?? false)->toBeTrue();

    $incoming = liveActivityConversation('7195558121', now());

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'conversation' => $open->id,
            'signature' => $signature,
        ]))
        ->assertOk()
        ->json();

    expect($payload['unchanged'] ?? false)->toBeFalse()
        ->and($payload['signature'])->not->toBe($signature)
        ->and($payload['list'])->toContain('(719) 555-8121')
        ->and($payload['list'])->toContain('conversation:'.$incoming->id)
        // Shop-wide list activity must not rebuild the unchanged open thread.
        ->and($payload['thread'] ?? null)->toBeNull()
        ->and($payload['context'] ?? null)->toBeNull();
});

test('selected conversation stays selected in fragments while counts refresh', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $selected = liveActivityConversation('7195558130', now()->subMinutes(10));
    liveActivityConversation('7195558131', now());

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'all',
            'conversation' => $selected->id,
        ]))
        ->assertOk()
        ->json();

    expect($payload['list'])->toContain('conversation:'.$selected->id)
        ->and($payload['thread'])->toContain('Customer message 7195558130')
        ->and($payload['list_count'] ?? null)->not->toBeNull()
        ->and($payload['nav'])->toContain('data-comms-filters-menu');
});

test('historical and filtered conversations remain discoverable from the shared inbox', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $historical = liveActivityConversation('7195558140', now()->subDays(40), now()->subDays(40));
    app(ConversationWork::class)->resolve($historical, $advisor);

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        listFilter: 'all',
    );
    expect(collect($all['list_items'])->pluck('key'))->toContain('conversation:'.$historical->id);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'resolved']))
        ->assertOk()
        ->assertSee('(719) 555-8140', false)
        ->assertSee('Clear filters / Show all', false);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('(719) 555-8140', false);
});

test('sms restrictions stay enforced when texting is unavailable', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Live',
        'last_name' => 'Guard',
        'phone' => '7195558150',
        'email' => 'live.guard@example.test',
        'sms_consent_status' => CustomerSmsConsentStatus::Subscribed,
    ]);
    $conversation = liveActivityConversation('7195558150', now()->subMinute());
    ConversationParticipant::query()
        ->where('conversation_id', $conversation->id)
        ->update(['customer_id' => $customer->id]);

    $page = (string) $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->getContent();

    expect($page)->toContain('data-comms-sms-unavailable-input')
        ->and($page)->toContain('data-comms-composer-unavailable=')
        ->and($page)->toContain('id="comms-composer-tab-internal"')
        ->and($page)->not->toContain('New activity · Show');
});

test('list sync policy unit coverage rejects the manual New activity control', function (): void {
    $result = Process::run([
        'node',
        '--test',
        base_path('resources/js/ark-comms-list-sync.test.js'),
    ]);

    if (! $result->successful()) {
        $this->fail($result->errorOutput()."\n".$result->output());
    }

    expect($result->exitCode())->toBe(0);
});
