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

function perfAdvisor(): User
{
    return User::factory()->create()->assignRole(ArkRole::Advisor->value);
}

function perfConversation(string $phone, int $messageCount = 12): Conversation
{
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Lee',
        'phone' => $phone,
        'email' => $phone.'@example.test',
    ]);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(5),
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);

    for ($i = 0; $i < $messageCount; $i++) {
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $participant->id,
            'direction' => $i % 2 === 0
                ? OperationalCommunicationDirection::Inbound
                : OperationalCommunicationDirection::Outbound,
            'channel' => OperationalCommunicationChannel::Sms,
            'body' => 'Message '.$i,
            'occurred_at' => now()->subMinutes($messageCount - $i),
        ]);
    }

    return $conversation;
}

test('inbox list load does not issue per-row attachment queries', function (): void {
    $advisor = perfAdvisor();
    for ($i = 0; $i < 20; $i++) {
        perfConversation('555010'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 3);
    }

    $measured = measureQueries(function () use ($advisor) {
        return app(CommunicationsWorkspaceProjection::class)->inbox(
            $advisor,
            null,
            null,
            null,
            null,
            null,
            'needs',
        );
    });

    $attachmentQueries = array_values(array_filter(
        $measured['queries'],
        fn (array $query): bool => str_contains((string) ($query['query'] ?? ''), 'conversation_message_attachments'),
    ));

    expect($measured['result']['list_count'])->toBeGreaterThan(0)
        ->and(count($attachmentQueries))->toBeLessThan(5)
        ->and($measured['count'])->toBeLessThan(80);
});

test('selected inbox thread stays under a stable query budget', function (): void {
    $advisor = perfAdvisor();
    $conversation = perfConversation('5550209999', 40);

    $measured = measureQueries(function () use ($advisor, $conversation) {
        return app(CommunicationsWorkspaceProjection::class)->inbox(
            $advisor,
            $conversation->id,
            null,
            null,
            null,
            null,
            'needs',
        );
    });

    $attachmentQueries = array_values(array_filter(
        $measured['queries'],
        fn (array $query): bool => str_contains((string) ($query['query'] ?? ''), 'conversation_message_attachments'),
    ));

    expect($measured['result']['thread'])->not->toBeNull()
        ->and(count($measured['result']['thread']['events'] ?? []))->toBeGreaterThan(0)
        // List + relationship timeline may batch attachments a few times; never once-per-message.
        ->and(count($attachmentQueries))->toBeLessThan(15)
        // Context/permission/signal work still dominates; guard against the old 300+ path.
        ->and($measured['count'])->toBeLessThan(180);
});

test('compound poll signature unchanged path stays cheap', function (): void {
    $advisor = perfAdvisor();
    perfConversation('5550301111', 5);

    $signature = app(CommunicationsWorkspaceProjection::class)->pollSignature('needs');
    expect($signature)->toContain('.');

    $measured = measureQueries(function () use ($advisor, $signature) {
        return $this->actingAs($advisor)
            ->getJson(route('operations.communications.workspace.fragment', [
                'section' => 'inbox',
                'filter' => 'needs',
                'signature' => $signature,
            ]))
            ->assertOk()
            ->json();
    });

    expect($measured['result']['unchanged'] ?? null)->toBeTrue()
        ->and($measured['count'])->toBeLessThan(25);
});

test('background poll refreshes list without rebuilding an unchanged thread', function (): void {
    $advisor = perfAdvisor();
    $open = perfConversation('5550402222', 20);
    $other = perfConversation('5550403333', 3);

    $projection = app(CommunicationsWorkspaceProjection::class);
    $before = $projection->pollSignature('needs', $open->id);
    expect($before)->toContain('.');

    // Shop-wide list stamp moves; selected thread stamp stays put.
    ConversationMessage::query()->create([
        'conversation_id' => $other->id,
        'conversation_participant_id' => ConversationParticipant::query()
            ->where('conversation_id', $other->id)
            ->value('id'),
        'direction' => OperationalCommunicationDirection::Inbound,
        'channel' => OperationalCommunicationChannel::Sms,
        'body' => 'Other thread activity',
        'occurred_at' => now(),
    ]);

    $after = $projection->pollSignature('needs', $open->id);
    expect($projection->threadStampUnchanged($before, $after))->toBeTrue()
        ->and($before)->not->toBe($after);

    $measured = measureQueries(function () use ($advisor, $open, $before) {
        return $this->actingAs($advisor)
            ->getJson(route('operations.communications.workspace.fragment', [
                'section' => 'inbox',
                'filter' => 'needs',
                'conversation' => $open->id,
                'signature' => $before,
            ]))
            ->assertOk()
            ->json();
    });

    expect($measured['result']['unchanged'] ?? false)->toBeFalse()
        ->and($measured['result']['list'] ?? null)->not->toBeNull()
        ->and($measured['result']['thread'] ?? null)->toBeNull()
        ->and($measured['result']['context'] ?? null)->toBeNull()
        ->and($measured['count'])->toBeLessThan(100);
});
