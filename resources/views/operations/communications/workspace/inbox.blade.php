@php
    /** @var array<string, mixed> $workspace */
    $listFilter = $workspace['list_filter'] ?? 'all';
    $isInvolved = ($workspace['section'] ?? '') === 'involved';
    $listTitle = $isInvolved ? 'Involved' : match ($listFilter) {
        'waiting' => 'Waiting',
        'resolved' => 'Resolved',
        'all' => 'Inbox',
        default => 'Needs attention',
    };
    $listDescription = $isInvolved ? 'Conversations you are mentioned in, assigned to, or working on' : match ($listFilter) {
        'waiting' => 'Waiting on the customer - still owned work',
        'resolved' => 'Closed - reopen when they come back',
        'all' => 'Every relationship thread',
        default => 'Who needs the shop right now',
    };
@endphp

<x-operations.app :title="$isInvolved ? 'Involved' : 'Inbox'" ui="tabler">
    <x-operations.communications-workspace
        :section="$workspace['section']"
        :list-items="$workspace['list_items']"
        :list-count="$workspace['list_count']"
        :selected="$workspace['selected']"
        :thread="$workspace['thread']"
        :context="$workspace['context']"
        :list-title="$listTitle"
        :list-description="$listDescription"
        :list-filter="$listFilter"
        :filter-counts="$workspace['filter_counts'] ?? null"
        :list-shown="$workspace['list_shown'] ?? null"
        :list-total="$workspace['list_total'] ?? null"
        :list-truncated="$workspace['list_truncated'] ?? false"
        :list-next="$workspace['list_next'] ?? null"
        :list-matched="$workspace['list_matched'] ?? $workspace['list_count'] ?? null"
        :list-matched-incomplete="(bool) ($workspace['list_matched_incomplete'] ?? false)"
        :turn-filter="$workspace['turn_filter'] ?? null"
        :turn-counts="$workspace['turn_counts'] ?? null"
        :poll-signature="$workspace['poll_signature'] ?? ''"
        :live-events="$workspace['live_events'] ?? []"
        :platform-backed="(bool) ($workspace['platform_backed'] ?? false)"
        :owner-filter="$workspace['owner_filter'] ?? 'everyone'"
        :owner-counts="$workspace['owner_counts'] ?? null"
        :channel-options="$workspace['channel_options'] ?? null"
    >
        @if (filled($workspace['error'] ?? null) || session('error'))
            <div class="alert alert-warning flex-shrink-0 mb-2" role="alert">
                {{ $workspace['error'] ?? session('error') }}
            </div>
        @endif
        @foreach ($workspace['notices'] ?? [] as $notice)
            <div class="alert alert-info flex-shrink-0 mb-2 py-2 small" role="status" data-comms-workspace-notice>{{ $notice }}</div>
        @endforeach
        @if (session('status'))
            <div class="alert alert-success flex-shrink-0 mb-2" role="status">
                {{ session('status') }}
            </div>
        @endif
    </x-operations.communications-workspace>
</x-operations.app>
