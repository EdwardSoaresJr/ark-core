<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationPin;
use App\Ark\Operations\Conversations\ConversationPinning;
use App\Ark\Operations\Conversations\ConversationPosture;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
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

function orgAdvisor(): User
{
    return User::factory()->create()->assignRole(ArkRole::Advisor->value);
}

function orgAdmin(): User
{
    return User::factory()->create()->assignRole(ArkRole::Admin->value);
}

function orgConversation(string $phone = '7195550100', ?User $owner = null): Conversation
{
    $customer = Customer::query()->create([
        'first_name' => 'Org',
        'last_name' => substr($phone, -4),
        'phone' => $phone,
    ]);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => $owner?->id,
        'posture_changed_at' => now()->subHour(),
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);

    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'Hello organization',
        'occurred_at' => now()->subHour(),
    ]);

    return $conversation->fresh();
}

test('advisor can archive and restore a conversation', function (): void {
    $advisor = orgAdvisor();
    $conversation = orgConversation(owner: $advisor);
    $ownerId = $conversation->owned_by_user_id;

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'archive',
            'filter' => 'all',
            'posture_changed_at' => $conversation->posture_changed_at?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'archived')
        ->assertJsonPath('in_list', true);

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Archived)
        ->and($conversation->archived_at)->not->toBeNull()
        ->and($conversation->owned_by_user_id)->toBe($ownerId);

    expect(ConversationCollaborationEvent::query()->where('event_type', 'archived')->exists())->toBeTrue();

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'restore_archive',
            'filter' => 'archived',
            'posture_changed_at' => $conversation->posture_changed_at?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'needs');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Open)
        ->and($conversation->fresh()->archived_at)->toBeNull();
});

test('inbound sms auto-unarchives but not spam', function (): void {
    $advisor = orgAdvisor();
    $archived = orgConversation('7195550201', $advisor);
    $spam = orgConversation('7195550202', $advisor);
    $posture = app(ConversationPosture::class);

    $posture->archive($archived, $advisor);
    $posture->markSpam($spam, $advisor);

    $posture->recordInbound($archived->fresh());
    $posture->recordInbound($spam->fresh());

    expect($archived->fresh()->status)->toBe(ConversationStatus::Open)
        ->and($archived->fresh()->archived_at)->toBeNull()
        ->and($spam->fresh()->status)->toBe(ConversationStatus::Spam)
        ->and($spam->fresh()->spam_at)->not->toBeNull();

    expect(ConversationCollaborationEvent::query()
        ->where('conversation_id', $archived->id)
        ->where('event_type', 'auto_reopened')
        ->exists())->toBeTrue();
});

test('outbound and resolve do not leave spam or archive incorrectly', function (): void {
    $advisor = orgAdvisor();
    $conversation = orgConversation('7195550300', $advisor);
    $work = app(ConversationWork::class);

    $work->archive($conversation, $advisor);
    $work->resolve($conversation->fresh(), $advisor);
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Archived);

    $work->markSpam($conversation->fresh(), $advisor);
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Spam)
        ->and($conversation->fresh()->archived_at)->toBeNull();

    $work->archive($conversation->fresh(), $advisor);
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Archived)
        ->and($conversation->fresh()->spam_at)->toBeNull();
});

test('archive stays discoverable in All and spam stays in its own folder', function (): void {
    $advisor = orgAdvisor();
    $active = orgConversation('7195550401', $advisor);
    $archived = orgConversation('7195550402', $advisor);
    $spam = orgConversation('7195550403', $advisor);
    $work = app(ConversationWork::class);

    $work->archive($archived, $advisor);
    $work->markSpam($spam, $advisor);

    $counts = $work->counts();
    expect($counts['archived'])->toBe(1)
        ->and($counts['spam'])->toBe(1)
        ->and($counts['all'])->toBeGreaterThanOrEqual(1);

    $workspace = app(CommunicationsWorkspaceProjection::class);
    $activeList = $workspace->inbox($advisor, null, null, null, null, null, 'all', 'everyone');
    $archiveList = $workspace->inbox($advisor, null, null, null, null, null, 'archived', 'everyone');
    $spamList = $workspace->inbox($advisor, null, null, null, null, null, 'spam', 'everyone');

    $keys = fn (array $payload): array => array_map(
        fn (array $item): string => (string) ($item['key'] ?? ''),
        $payload['list_items'] ?? [],
    );

    expect($keys($activeList))->toContain('conversation:'.$active->id)
        ->and($keys($activeList))->toContain('conversation:'.$archived->id)
        ->and($keys($activeList))->not->toContain('conversation:'.$spam->id)
        ->and($keys($archiveList))->toContain('conversation:'.$archived->id)
        ->and($keys($spamList))->toContain('conversation:'.$spam->id);
});

test('personal pins are private and shop pins require permission', function (): void {
    $advisor = orgAdvisor();
    $other = orgAdvisor();
    $admin = orgAdmin();
    $conversation = orgConversation('7195550500', $advisor);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'pin_personal',
            'filter' => 'all',
        ])
        ->assertOk()
        ->assertJsonPath('pin.personal', true);

    expect(app(ConversationPinning::class)->isPinnedPersonal($conversation, $advisor))->toBeTrue()
        ->and(app(ConversationPinning::class)->isPinnedPersonal($conversation, $other))->toBeFalse();

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'pin_shop',
            'filter' => 'all',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'pin_shop',
            'filter' => 'all',
        ])
        ->assertOk()
        ->assertJsonPath('pin.shop', true);

    expect(app(ConversationPinning::class)->isPinnedShop($conversation))->toBeTrue()
        ->and(ConversationPin::query()->where('scope', ConversationPin::SCOPE_SHOP)->count())->toBe(1);
});

test('pinned conversations appear once at the top and are excluded from append pages', function (): void {
    $advisor = orgAdvisor();
    $pageSize = CommunicationsWorkspaceProjection::LIST_PAGE_SIZE;

    $pinned = orgConversation('7195550600', $advisor);
    for ($i = 1; $i <= $pageSize + 5; $i++) {
        orgConversation('719555'.str_pad((string) (600 + $i), 4, '0', STR_PAD_LEFT), $advisor);
    }

    app(ConversationPinning::class)->pinPersonal($pinned, $advisor);

    $workspace = app(CommunicationsWorkspaceProjection::class);
    $first = $workspace->inbox($advisor, null, null, null, null, null, 'all', 'everyone');
    $keys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $first['list_items']);

    expect($keys[0])->toBe('conversation:'.$pinned->id)
        ->and(array_count_values($keys)['conversation:'.$pinned->id] ?? 0)->toBe(1)
        ->and($first['list_items'][0]['pinned'] ?? false)->toBeTrue();

    $last = $first['list_items'][count($first['list_items']) - 1];
    $append = $workspace->inboxAppendPage(
        $advisor,
        'all',
        'everyone',
        null,
        (string) ($last['key'] ?? ''),
        (string) ($last['sort_at'] ?? ''),
    );
    $appendKeys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $append['list_items']);

    expect($appendKeys)->not->toContain('conversation:'.$pinned->id);
});

test('archived pinned conversations stay out of the active pinned section', function (): void {
    $advisor = orgAdvisor();
    $conversation = orgConversation('7195550700', $advisor);
    $pinning = app(ConversationPinning::class);
    $work = app(ConversationWork::class);

    $pinning->pinPersonal($conversation, $advisor);
    $work->archive($conversation, $advisor);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor, null, null, null, null, null, 'all', 'everyone',
    );
    $keys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $workspace['list_items']);
    $archivedRow = collect($workspace['list_items'])->firstWhere('key', 'conversation:'.$conversation->id);

    expect($keys)->toContain('conversation:'.$conversation->id)
        ->and($archivedRow['pinned'] ?? false)->toBeFalse();

    $archive = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor, null, null, null, null, null, 'archived', 'everyone',
    );
    $archiveKeys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $archive['list_items']);
    expect($archiveKeys)->toContain('conversation:'.$conversation->id);
});

test('pin and folder changes invalidate the inbox list poll stamp', function (): void {
    $advisor = orgAdvisor();
    $admin = orgAdmin();
    $conversation = orgConversation('7195550810', $advisor);
    $projection = app(CommunicationsWorkspaceProjection::class);

    $before = $projection->listPollStamp('all');

    app(ConversationPinning::class)->pinPersonal($conversation, $advisor);
    expect($projection->listPollStamp('all'))->not->toBe($before);

    $afterPin = $projection->listPollStamp('all');
    app(ConversationPinning::class)->pinShop($conversation, $admin);
    expect($projection->listPollStamp('all'))->not->toBe($afterPin);

    $afterShop = $projection->listPollStamp('all');
    app(ConversationWork::class)->archive($conversation->fresh(), $advisor);
    expect($projection->listPollStamp('all'))->not->toBe($afterShop);
});

test('work-action client refresh rebuilds the inbox list without a full page reload', function (): void {
    $js = (string) file_get_contents(resource_path('js/ark-comms-workspace.js'));
    $runWork = substr($js, (int) strpos($js, 'const runWorkAction'));

    expect($js)->not->toContain('window.location.reload')
        ->and($runWork)->toContain('refreshList: true')
        ->and($runWork)->toContain('mergeList: false')
        ->and($runWork)->toContain('preserveThread: sameSelection && result.leave !== true');
});

test('technician cannot archive or mark spam', function (): void {
    $tech = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $conversation = orgConversation('7195550800');

    $this->actingAs($tech)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'archive',
            'filter' => 'all',
            'posture_changed_at' => $conversation->posture_changed_at?->toIso8601String(),
        ])
        ->assertForbidden();

    $this->actingAs($tech)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'spam',
            'filter' => 'all',
            'posture_changed_at' => $conversation->posture_changed_at?->toIso8601String(),
        ])
        ->assertForbidden();

    // Technicians receive pin_personal capability; ops Inbox routes still require operations.access.
    expect($tech->can(\App\Ark\Runtime\Authorization\ArkCapability::CommunicationsPinPersonal->value))->toBeTrue()
        ->and($tech->can(\App\Ark\Runtime\Authorization\ArkCapability::CommunicationsOrganize->value))->toBeFalse();
});
