<?php

use App\Ark\Operations\Communications\CommunicationsQueueResolver;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Communications\ShopTurnAttentionQueue;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Workstations\WorkstationPresence;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

test('shop attention batches customer lead and advisor lookups', function () {
    $advisor = actingAsLearnCurrentAdvisor();
    $work = app(ConversationWork::class);

    foreach ([
        '7195552101',
        '7195552102',
        '7195552103',
        '7195552104',
    ] as $index => $phone) {
        $customer = Customer::query()->create([
            'first_name' => 'Batch',
            'last_name' => 'Caller '.$index,
            'phone' => $phone,
        ]);
        $conversation = $work->ensureForPhone($phone, $customer);
        $customerParticipant = ConversationParticipant::query()->create([
            'conversation_id' => $conversation->id,
            'participant_type' => ConversationParticipantType::Customer,
            'customer_id' => $customer->id,
        ]);
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $customerParticipant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'Batch inbound '.$index,
            'occurred_at' => now()->subMinutes(5),
        ]);
        $work->markNeedsAttention($conversation);
    }

    $measured = measureQueries(
        fn () => app(ShopTurnAttentionQueue::class)->rowsFor($advisor),
    );

    expect($measured['result'])->toHaveCount(4)
        ->and(perConversationOutboundLookups($measured['queries']))->toBe([])
        ->and(singlePhoneCustomerLookups($measured['queries']))->toBe([])
        ->and(whereInLookups($measured['queries'], 'conversation_messages'))->not->toBe([])
        ->and(whereInLookups($measured['queries'], 'customers'))->not->toBe([]);
});

test('shop attention reads every conversation\'s latest customer reply in one query', function () {
    $advisor = actingAsLearnCurrentAdvisor();
    $work = app(ConversationWork::class);

    foreach (['7195552121', '7195552122', '7195552123', '7195552124'] as $index => $phone) {
        $customer = Customer::query()->create([
            'first_name' => 'Replied',
            'last_name' => 'Caller '.$index,
            'phone' => $phone,
        ]);
        $conversation = $work->ensureForPhone($phone, $customer);
        $advisorParticipant = ConversationParticipant::query()->create([
            'conversation_id' => $conversation->id,
            'participant_type' => ConversationParticipantType::Advisor,
            'user_id' => $advisor->id,
        ]);
        $customerParticipant = ConversationParticipant::query()->create([
            'conversation_id' => $conversation->id,
            'participant_type' => ConversationParticipantType::Customer,
            'customer_id' => $customer->id,
        ]);
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $advisorParticipant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Outbound,
            'body' => 'Your estimate is ready.',
            'occurred_at' => now()->subMinutes(30),
        ]);
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $customerParticipant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'An older reply.',
            'occurred_at' => now()->subMinutes(20),
        ]);
        ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'conversation_participant_id' => $customerParticipant->id,
            'channel' => OperationalCommunicationChannel::Sms,
            'direction' => OperationalCommunicationDirection::Inbound,
            'body' => 'Please call me back.',
            'metadata' => $index === 0 ? ['message_action_reply' => 'callback'] : [],
            'occurred_at' => now()->subMinutes(10),
        ]);
        $work->markNeedsAttention($conversation);
    }

    $measured = measureQueries(
        fn () => app(ShopTurnAttentionQueue::class)->rowsFor($advisor),
    );

    $perConversationInbound = array_filter($measured['queries'], function (array $query): bool {
        $sql = strtolower((string) $query['query']);

        return str_contains($sql, 'conversation_messages')
            && in_array('inbound', $query['bindings'] ?? [], true)
            && str_contains($sql, '"conversation_id" = ?');
    });

    expect($measured['result'])->toHaveCount(4)
        ->and(collect($measured['result'])->pluck('state_label')->sort()->values()->all())
        ->toBe(['Customer replied', 'Customer replied', 'Customer replied', 'Customer requested callback'])
        ->and($perConversationInbound)->toBe([]);
});

test('a request builds the attention queue once', function () {
    $advisor = actingAsLearnCurrentAdvisor();
    $work = app(ConversationWork::class);
    $customer = Customer::query()->create([
        'first_name' => 'Once',
        'last_name' => 'Per Request',
        'phone' => '7195552110',
    ]);
    $conversation = $work->ensureForPhone('7195552110', $customer);
    $customerParticipant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);
    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $customerParticipant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'Once inbound',
        'occurred_at' => now()->subMinutes(5),
    ]);
    $work->markNeedsAttention($conversation);

    $resolver = app(CommunicationsQueueResolver::class);
    $full = $resolver->resolve($advisor);
    $again = measureQueries(fn () => $resolver->resolveAttention($advisor));

    expect($full['needs_attention'])->not->toBeEmpty()
        ->and($again['result']['recent_activity'])->toBe([])
        ->and($again['result']['needs_attention'])->toBe($full['needs_attention'])
        ->and(whereInLookups($again['queries'], 'conversation_messages'))->toBe([]);
});

/**
 * @param  list<array<string, mixed>>  $queries
 * @return list<array<string, mixed>>
 */
function perConversationOutboundLookups(array $queries): array
{
    return array_values(array_filter(
        $queries,
        function (array $query): bool {
            $sql = strtolower((string) $query['query']);

            return str_contains($sql, 'conversation_messages')
                && str_contains($sql, 'outbound')
                && ! str_contains($sql, ' in (');
        },
    ));
}

/**
 * @param  list<array<string, mixed>>  $queries
 * @return list<array<string, mixed>>
 */
function singlePhoneCustomerLookups(array $queries): array
{
    return array_values(array_filter(
        $queries,
        function (array $query): bool {
            $sql = strtolower((string) $query['query']);
            if (! str_contains($sql, 'customers') || ! str_contains($sql, 'phone') || str_contains($sql, ' in (')) {
                return false;
            }

            $phones = array_values(array_filter(
                $query['bindings'] ?? [],
                fn (mixed $binding): bool => is_string($binding) && preg_match('/^\d{10}$/', $binding) === 1,
            ));

            return count($phones) === 1;
        },
    ));
}

/**
 * @param  list<array<string, mixed>>  $queries
 * @return list<array<string, mixed>>
 */
function whereInLookups(array $queries, string $table): array
{
    return array_values(array_filter(
        $queries,
        function (array $query) use ($table): bool {
            $sql = strtolower((string) $query['query']);

            return str_contains($sql, $table) && str_contains($sql, ' in (');
        },
    ));
}
