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
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;

require_once __DIR__.'/QueryBudget.php';

/**
 * @return array<string, mixed>
 */
function captureCommunicationsInboxPerformanceBaseline(int $timingIterations = 21): array
{
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $projection = app(CommunicationsWorkspaceProjection::class);

    for ($i = 0; $i < 20; $i++) {
        baselinePerfConversation('555010'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 3);
    }

    $listMeasured = measureQueries(fn () => $projection->inbox(
        $advisor,
        null,
        null,
        null,
        null,
        null,
        'needs',
    ));

    $selectedConversation = baselinePerfConversation('5550209999', 40);

    $selectedMeasured = measureQueries(fn () => $projection->inbox(
        $advisor,
        $selectedConversation->id,
        null,
        null,
        null,
        null,
        'needs',
    ));

    $listOpenMicros = [];
    $switchMicros = [];
    $otherConversation = baselinePerfConversation('5550208888', 5);

    for ($i = 0; $i < $timingIterations; $i++) {
        $start = hrtime(true);
        $projection->inbox($advisor, null, null, null, null, null, 'needs');
        $listOpenMicros[] = (hrtime(true) - $start) / 1000;

        $start = hrtime(true);
        $projection->inbox($advisor, $selectedConversation->id, null, null, null, null, 'needs');
        $switchMicros[] = (hrtime(true) - $start) / 1000;

        $start = hrtime(true);
        $projection->inbox($advisor, $otherConversation->id, null, null, null, null, 'needs');
        $switchMicros[] = (hrtime(true) - $start) / 1000;
    }

    sort($listOpenMicros);
    sort($switchMicros);

    $pollSignatureMeasured = measureQueries(fn () => $projection->pollSignature('needs'));

    return [
        'list_load' => baselineSummarizeMeasurement($listMeasured),
        'selected_thread_40_messages' => baselineSummarizeMeasurement($selectedMeasured),
        'test_ceilings' => [
            'list_load_max_queries' => 80,
            'list_load_attachment_queries_max' => 4,
            'selected_thread_max_queries' => 160,
            'selected_thread_attachment_queries_max' => 14,
            'poll_unchanged_max_queries' => 24,
            'background_poll_max_queries' => 99,
        ],
        'wall_clock_microseconds' => [
            'iterations' => $timingIterations,
            'list_open_p50' => baselinePercentile($listOpenMicros, 50),
            'list_open_p95' => baselinePercentile($listOpenMicros, 95),
            'thread_switch_p50' => baselinePercentile($switchMicros, 50),
            'thread_switch_p95' => baselinePercentile($switchMicros, 95),
            'list_open_min' => $listOpenMicros[0] ?? null,
            'list_open_max' => $listOpenMicros[array_key_last($listOpenMicros)] ?? null,
            'thread_switch_min' => $switchMicros[0] ?? null,
            'thread_switch_max' => $switchMicros[array_key_last($switchMicros)] ?? null,
        ],
        'poll_signature' => [
            'query_count' => $pollSignatureMeasured['count'],
        ],
        'fixture' => [
            'conversations_in_list' => $listMeasured['result']['list_count'] ?? null,
            'selected_thread_events' => count($selectedMeasured['result']['thread']['events'] ?? []),
        ],
    ];
}

function baselinePerfConversation(string $phone, int $messageCount = 12): Conversation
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

/**
 * @param  array{result: mixed, queries: list<array<string, mixed>>, count: int}  $measured
 * @return array<string, mixed>
 */
function baselineSummarizeMeasurement(array $measured): array
{
    $attachmentQueries = array_values(array_filter(
        $measured['queries'],
        fn (array $query): bool => str_contains((string) ($query['query'] ?? ''), 'conversation_message_attachments'),
    ));

    return [
        'query_count' => $measured['count'],
        'attachment_query_count' => count($attachmentQueries),
        'vehicle_single_id_reloads' => count(singleIdReloads($measured['queries'], 'vehicles')),
    ];
}

/**
 * @param  list<float>  $sortedValues
 */
function baselinePercentile(array $sortedValues, int $percentile): ?float
{
    if ($sortedValues === []) {
        return null;
    }

    $index = (int) ceil(($percentile / 100) * count($sortedValues)) - 1;

    return $sortedValues[max(0, min($index, count($sortedValues) - 1))];
}