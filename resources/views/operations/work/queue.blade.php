@php
    /** @var \App\Ark\Operations\Work\WorkQueue $work_queue */

    $taskCount = (int) ($tasks['total_count'] ?? 0);
    $scheduleCount = (int) ($schedule['total_count'] ?? 0);
    $taskBandCount = $taskCount;
    $snoozedTaskCount = (int) ($snoozed_tasks['total_count'] ?? 0);
    $snoozedFollowUpCount = (int) ($snoozed_follow_ups['total_count'] ?? 0);
    $followUpCount = (int) ($follow_ups['total_count'] ?? 0);
    $followUpOverdueCount = (int) ($follow_ups['overdue_count'] ?? 0);
    $followUpOverdueOpportunity = $follow_ups['overdue_opportunity_label'] ?? null;
    $scheduledDecisionCount = (int) ($scheduled_decisions['total_count'] ?? 0);
    $decisionPressureCount = (int) ($customer_decision_pressure['total_count'] ?? 0);

    $queueCount = match ($work_queue) {
        \App\Ark\Operations\Work\WorkQueue::Tasks => $taskBandCount,
        \App\Ark\Operations\Work\WorkQueue::FollowUps => $followUpCount,
        \App\Ark\Operations\Work\WorkQueue::Scheduled => $scheduledDecisionCount,
        \App\Ark\Operations\Work\WorkQueue::Comms => (int) ($customer_pressure_count ?? 0),
        \App\Ark\Operations\Work\WorkQueue::Decisions => $decisionPressureCount,
    };

    $followUpSubtitle = null;
    if ($work_queue === \App\Ark\Operations\Work\WorkQueue::FollowUps && $followUpOverdueCount > 0) {
        $followUpSubtitle = $followUpOverdueCount.' overdue';
        if (filled($followUpOverdueOpportunity)) {
            $followUpSubtitle .= ' · '.$followUpOverdueOpportunity;
        }
    }

    $queuePageTone = str_replace('ops-home-band--', '', $work_queue->bandClass());
    $addLabel = $work_queue === \App\Ark\Operations\Work\WorkQueue::Tasks ? 'Add Task' : ($work_queue === \App\Ark\Operations\Work\WorkQueue::FollowUps ? 'Add Follow-Up' : null);
    $addStoreRoute = match ($work_queue) {
        \App\Ark\Operations\Work\WorkQueue::Tasks => route('operations.work.tasks.store'),
        \App\Ark\Operations\Work\WorkQueue::FollowUps => route('operations.work.follow-ups.store'),
        default => null,
    };
    $queueDescription = $work_queue === \App\Ark\Operations\Work\WorkQueue::FollowUps && filled($followUpSubtitle)
        ? $followUpSubtitle
        : $work_queue->description();

    $attentionScope = request()->query('scope') === 'mine' ? 'mine' : 'shop';
    $attentionSelectedId = request()->integer('item') ?: null;
    $attentionTab = in_array(request()->query('tab'), ['snoozed', 'completed'], true)
        ? request()->query('tab')
        : 'open';
    $attentionBuckets = ['overdue', 'today', 'tomorrow', 'upcoming'];

    $filterAttentionGroups = function (array $groups) use ($attentionScope, $attentionBuckets): array {
        if ($attentionScope !== 'mine') {
            return $groups;
        }

        $filtered = $groups;
        $total = 0;
        foreach ($attentionBuckets as $bucket) {
            $rows = array_values(array_filter(
                $groups[$bucket] ?? [],
                fn ($row) => ! empty($row['is_mine']),
            ));
            $filtered[$bucket] = $rows;
            $total += count($rows);
        }
        $filtered['total_count'] = $total;

        return $filtered;
    };

    $findAttentionItem = function (array $groups, ?int $selectedId) use ($attentionBuckets): ?array {
        $first = null;
        foreach ($attentionBuckets as $bucket) {
            foreach ($groups[$bucket] ?? [] as $row) {
                $first ??= $row;
                if ($selectedId !== null && (int) ($row['id'] ?? 0) === $selectedId) {
                    return $row;
                }
            }
        }

        return $selectedId === null ? $first : null;
    };

    $attentionGroups = match ($work_queue) {
        \App\Ark\Operations\Work\WorkQueue::Tasks => match ($attentionTab) {
            'completed' => $filterAttentionGroups($completed_tasks ?? []),
            'snoozed' => $filterAttentionGroups($snoozed_tasks ?? []),
            default => $filterAttentionGroups($tasks ?? []),
        },
        \App\Ark\Operations\Work\WorkQueue::FollowUps => $attentionTab === 'snoozed'
            ? $filterAttentionGroups($snoozed_follow_ups ?? [])
            : $filterAttentionGroups($follow_ups ?? []),
        default => [],
    };
    $attentionSelected = in_array($work_queue, [\App\Ark\Operations\Work\WorkQueue::Tasks, \App\Ark\Operations\Work\WorkQueue::FollowUps], true)
        ? $findAttentionItem($attentionGroups, $attentionSelectedId)
        : null;
    if ($attentionSelected !== null) {
        $attentionSelectedId = (int) $attentionSelected['id'];
    }

    $tasksForList = $work_queue === \App\Ark\Operations\Work\WorkQueue::Tasks ? $attentionGroups : ($tasks ?? []);
    $followUpsForList = $work_queue === \App\Ark\Operations\Work\WorkQueue::FollowUps ? $attentionGroups : ($follow_ups ?? []);
@endphp

@php
    $queueToneColor = match ($queuePageTone) {
        'tasks' => 'green',
        'follow-ups' => 'purple',
        'scheduled' => 'yellow',
        'decision' => 'orange',
        default => 'azure',
    };
@endphp

<x-operations.app :title="'Attention · '.$work_queue->label()" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="$work_queue->label()"
        :title-id="'ops-work-queue-'.$work_queue->value"
        :title-count="$queueCount"
        actions-label="Queue Actions"
    >
        <x-slot:actions>
            @if (filled($addLabel) && filled($addStoreRoute))
                @include('operations.work.partials.advisor-work-item-add', [
                    'label' => $addLabel,
                    'storeRoute' => $addStoreRoute,
                ])
            @endif
        </x-slot:actions>

        <div class="ark-attention" data-ark-attention data-work-queue="{{ $work_queue->value }}">
            <p class="text-secondary mb-0" data-work-queue-guidance>{{ $queueDescription }}</p>
            @include('operations.work.partials.attention-header', [
                'attentionScope' => $attentionScope,
                'attentionSelectedId' => $attentionSelectedId,
            ])

            @php
                $queueSwitcher = [
                    [\App\Ark\Operations\Work\WorkQueue::Tasks, $taskBandCount],
                    [\App\Ark\Operations\Work\WorkQueue::FollowUps, $followUpCount],
                    [\App\Ark\Operations\Work\WorkQueue::Scheduled, $scheduledDecisionCount],
                    [\App\Ark\Operations\Work\WorkQueue::Decisions, $decisionPressureCount],
                ];
            @endphp
            <nav class="nav nav-segmented flex-nowrap overflow-auto align-self-start mw-100" aria-label="Attention" data-work-queue-nav>
                @foreach ($queueSwitcher as [$switchQueue, $switchCount])
                    <a
                        href="{{ route('operations.work.queue', $switchQueue) }}"
                        @class(['nav-link flex-shrink-0 text-nowrap', 'active' => $switchQueue === $work_queue])
                        @if ($switchQueue === $work_queue) aria-current="page" @endif
                    >
                        {{ $switchQueue->label() }}
                        @if ($switchCount > 0)
                            <span class="badge bg-secondary-lt ms-1">{{ $switchCount }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            @if (session('status'))
                <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
            @endif

            @switch($work_queue)
                @case(\App\Ark\Operations\Work\WorkQueue::Tasks)
                    <div class="ark-attention-split">
                        <div class="card" data-attention-list>
                            <div class="card-status-top bg-{{ $queueToneColor }}"></div>
                            <div class="card-header">
                                <h2 class="card-title">Advisor task center</h2>
                            </div>
                            @include('operations.work.partials.attention-tabs', [
                                'attentionTab' => $attentionTab,
                                'attentionScope' => $attentionScope,
                                'openCount' => (int) ($tasks['total_count'] ?? 0),
                                'snoozedCount' => $snoozedTaskCount,
                                'completedCount' => (int) ($completed_tasks['total_count'] ?? 0),
                            ])
                            @if ($attentionTab === 'snoozed')
                                <div class="card-body text-secondary" data-attention-snoozed>
                                    Snoozed tasks stay here until their snooze ends. Customer decisions scheduled for a future day stay on Scheduled. Opening a task does not contact the customer.
                                </div>
                            @endif
                            @include('operations.work.partials.queue-tasks-body', [
                                'tasks' => $tasksForList,
                                'attentionScope' => $attentionScope,
                                'attentionSelectedId' => $attentionSelectedId,
                                'attentionTab' => $attentionTab,
                            ])
                        </div>
                        @include('operations.work.partials.attention-detail', ['attentionSelected' => $attentionSelected])
                    </div>
                    @break

                @case(\App\Ark\Operations\Work\WorkQueue::FollowUps)
                    <div class="ark-attention-split">
                        <div class="card" data-attention-list>
                            <div class="card-status-top bg-{{ $queueToneColor }}"></div>
                            <div class="card-header">
                                <h2 class="card-title">Advisor task center</h2>
                            </div>
                            @if ($followUpOverdueCount > 0)
                                <div class="card-body py-2 small fw-bold text-danger border-bottom">
                                    {{ $followUpOverdueCount }} overdue follow-up{{ $followUpOverdueCount === 1 ? '' : 's' }}
                                    @if (filled($followUpOverdueOpportunity))
                                        · {{ $followUpOverdueOpportunity }} opportunity
                                    @endif
                                </div>
                            @endif
                            @include('operations.work.partials.queue-follow-ups-body', [
                                'follow_ups' => $followUpsForList,
                                'attentionScope' => $attentionScope,
                                'attentionSelectedId' => $attentionSelectedId,
                            ])
                        </div>
                        @include('operations.work.partials.attention-detail', ['attentionSelected' => $attentionSelected])
                    </div>
                    @break

                @case(\App\Ark\Operations\Work\WorkQueue::Scheduled)
                    <div class="card">
                        <div class="card-status-top bg-{{ $queueToneColor }}"></div>
                        @include('operations.work.partials.queue-scheduled-body')
                    </div>
                    @break

                @case(\App\Ark\Operations\Work\WorkQueue::Comms)
                    @include('operations.work.partials.queue-comms-body', ['full' => true])
                    @break

                @case(\App\Ark\Operations\Work\WorkQueue::Decisions)
                    @include('operations.work.partials.queue-decisions-body', ['full' => true])
                    @break
            @endswitch
        </div>
    </x-tabler.page>
</x-operations.app>
