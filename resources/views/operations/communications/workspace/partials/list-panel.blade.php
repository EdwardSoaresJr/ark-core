@php
    use App\Ark\Operations\Communications\CommunicationsInbox;

    $section = $section ?? null;
    $listFilter = $listFilter ?? 'all';
    $ownerFilter = $ownerFilter ?? 'everyone';
    $ownerCounts = is_array($ownerCounts ?? null) ? $ownerCounts : ['everyone' => $count, 'mine' => 0, 'unassigned' => 0];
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
                <span class="badge bg-azure-lt" data-comms-list-matching>{{ number_format(count($items)) }} matching</span>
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
        <nav class="p-2 border-bottom" aria-label="Advisor filter">
            <div class="btn-group w-100">
                @foreach ([
                    ['key' => 'everyone', 'label' => 'Everyone'],
                    ['key' => 'mine', 'label' => 'Mine'],
                    ['key' => 'unassigned', 'label' => 'Unassigned'],
                ] as $ownerLink)
                    <a
                        href="{{ route('operations.communications.inbox', array_merge($selection, ['owner' => $ownerLink['key']])) }}"
                        @class(['btn btn-sm', 'active' => $ownerFilter === $ownerLink['key']])
                        @if ($ownerFilter === $ownerLink['key']) aria-current="page" @endif
                    >
                        {{ $ownerLink['label'] }}
                        <span class="text-secondary ms-1 d-lg-none d-xxl-inline">{{ $ownerCounts[$ownerLink['key']] ?? 0 }}</span>
                    </a>
                @endforeach
            </div>
        </nav>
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
                    href="{{ CommunicationsInbox::url(array_filter([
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
            @foreach ($items as $item)
                @include('operations.communications.workspace.partials.list-row', [
                    'item' => $item,
                    'isSelected' => filled($selected['key'] ?? null) && ($selected['key'] ?? null) === ($item['key'] ?? null),
                    'listFilter' => $section === 'inbox' ? $listFilter : null,
                ])
            @endforeach
            @if ($section === 'inbox' && ($listTruncated ?? false) && filled($listNext ?? null) && (int) $listNext > count($items))
                <a
                    href="{{ route('operations.communications.inbox', array_merge($selection, ['owner' => $ownerFilter, 'shown' => (int) $listNext])) }}"
                    class="list-group-item list-group-item-action text-center text-secondary small"
                    data-comms-list-more
                    data-shown="{{ (int) $listNext }}"
                >
                    Show more @if ($listTotal !== null)<span class="ms-1">{{ count($items) }} of {{ (int) $listTotal }}</span>@endif
                </a>
            @endif
        </div>
    @endif
</div>
