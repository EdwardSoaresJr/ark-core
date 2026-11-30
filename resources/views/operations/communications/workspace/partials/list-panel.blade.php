@php
    $section = $section ?? null;
    $listFilter = $listFilter ?? 'all';
    $ownerFilter = $ownerFilter ?? 'everyone';
    $filterCounts = is_array($filterCounts ?? null) ? $filterCounts : [];
    $activeChannel = collect(is_array($channelOptions ?? null) ? $channelOptions : [])->firstWhere('active', true);
    $channelNoun = $activeChannel['noun'] ?? null;
    $filtersActive = $listFilter !== 'all'
        || $ownerFilter !== 'everyone'
        || ($channelNoun !== null);
    $selection = array_filter([
        'conversation' => request()->integer('conversation') ?: null,
        'lead' => request()->integer('lead') ?: null,
        'call' => request()->integer('call') ?: null,
        'platform_conversation' => request()->string('platform_conversation')->toString() ?: null,
        'filter' => $listFilter,
        'owner' => $ownerFilter !== 'everyone' ? $ownerFilter : null,
        'channel' => $channelNoun !== null ? $activeChannel['value'] : null,
    ]);
    $totalDiscoverable = (int) ($filterCounts['all'] ?? ($listTotal ?? count($items)));
    $shownTotal = $filtersActive
        ? count($items)
        : (int) ($listTotal ?? count($items));
    $unreadCount = count(array_filter($items, fn (array $item): bool => ! empty($item['unread'])));
    $needsCount = (int) ($filterCounts['needs'] ?? 0);
@endphp

<div class="d-flex flex-column flex-fill overflow-hidden" data-comms-list-panel>
    @if ($section === 'inbox')
        <div class="card-header py-2 d-flex align-items-center gap-2 flex-wrap" data-comms-inbox-header>
            <h3 class="card-title mb-0">Inbox</h3>
            <span class="badge bg-secondary-lt" data-comms-list-total title="Total discoverable conversations">{{ number_format($filtersActive ? $totalDiscoverable : $shownTotal) }}</span>
            @if ($filtersActive)
                @php
                    $matchedBadge = isset($listMatched) ? (int) $listMatched : count($items);
                    $matchedIncomplete = (bool) ($listMatchedIncomplete ?? false);
                @endphp
                <span class="badge bg-azure-lt" data-comms-list-matching title="Conversations matching the active filters">{{ number_format($matchedBadge) }}{{ $matchedIncomplete ? '+' : '' }} matching</span>
            @endif
            @if ($unreadCount > 0)
                <span class="badge bg-primary-lt" data-comms-list-unread>{{ $unreadCount }} unread</span>
            @endif
            @if (! $filtersActive && $needsCount > 0)
                <span class="badge bg-yellow-lt ms-auto" data-comms-list-needs title="Conversations needing attention">{{ $needsCount }} need attention</span>
            @elseif ($unreadCount === 0 && ! $filtersActive)
                <span class="ms-auto"></span>
            @endif
        </div>
    @else
        <div class="card-header py-2">
            <h3 class="card-title">{{ $title }}</h3>
            @if ($count > 0)
                <span class="badge bg-secondary-lt ms-2">{{ $count }}</span>
            @endif
        </div>
    @endif

    @if ($items === [])
        <div class="card-body" data-comms-list-empty>
            @if ($section === 'inbox' && $filtersActive)
                <p class="mb-2" data-comms-empty-filtered>No conversations match your current filters.</p>
                <p class="small text-secondary mb-3">Communications are still retained. Clear filters to see every discoverable conversation.</p>
                <a
                    href="{{ route('operations.communications.inbox', array_filter([
                        'filter' => 'all',
                        'conversation' => request()->integer('conversation') ?: null,
                        'lead' => request()->integer('lead') ?: null,
                        'call' => request()->integer('call') ?: null,
                        'platform_conversation' => request()->string('platform_conversation')->toString() ?: null,
                    ])) }}"
                    class="btn btn-primary btn-sm"
                    data-comms-show-all
                >Show all conversations</a>
            @else
                <p class="text-secondary mb-0">{{ $channelNoun !== null ? 'No '.$channelNoun.' conversations here.' : 'Nothing here yet.' }}</p>
            @endif
        </div>
    @else
        <div class="list-group list-group-flush overflow-auto flex-fill" data-comms-list-items>
            @php $pinnedHeaderShown = false; $unpinnedHeaderShown = false; @endphp
            @foreach ($items as $item)
                @if (! empty($item['pinned']) && ! $pinnedHeaderShown)
                    <div class="list-group-item py-1 px-3 small text-secondary bg-transparent border-0" data-comms-pinned-header role="presentation">Pinned</div>
                    @php $pinnedHeaderShown = true; @endphp
                @endif
                @if ($pinnedHeaderShown && empty($item['pinned']) && ! $unpinnedHeaderShown)
                    <div class="list-group-item py-1 px-3 small text-secondary bg-transparent border-0" data-comms-unpinned-header role="presentation">Inbox</div>
                    @php $unpinnedHeaderShown = true; @endphp
                @endif
                @include('operations.communications.workspace.partials.list-row', [
                    'item' => $item,
                    'isSelected' => filled($selected['key'] ?? null) && ($selected['key'] ?? null) === ($item['key'] ?? null),
                    'listFilter' => $section === 'inbox' ? $listFilter : null,
                ])
            @endforeach
            @if ($section === 'inbox' && ($listTruncated ?? false) && filled($listNext ?? null) && (int) $listNext > count($items))
                @include('operations.communications.workspace.partials.list-more', [
                    'selection' => $selection,
                    'ownerFilter' => $ownerFilter,
                    'listNext' => (int) $listNext,
                    'listShown' => count($items),
                    'listTotal' => $listTotal,
                ])
            @endif
        </div>
    @endif
</div>
