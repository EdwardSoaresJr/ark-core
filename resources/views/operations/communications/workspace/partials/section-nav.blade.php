@php
    use App\Ark\Runtime\Authorization\ArkCapability;

    $listFilter = $listFilter ?? request()->string('filter')->toString() ?: 'all';
    $allInboxUrl = route('operations.communications.inbox', ['filter' => 'all']);
    $ownerFilter = $ownerFilter ?? 'everyone';
    $filterCounts = is_array($filterCounts ?? null) ? $filterCounts : [];
    $channelOptions = is_array($channelOptions ?? null) ? $channelOptions : [];
    $activeChannel = collect($channelOptions)->firstWhere('active', true) ?? ($channelOptions[0] ?? null);
    $channelValue = $activeChannel !== null && ($activeChannel['value'] ?? 'all') !== 'all' ? $activeChannel['value'] : null;
    $statusActive = $listFilter !== 'all';
    $ownerActive = $ownerFilter !== 'everyone';
    $channelActive = $channelValue !== null;
    $filtersActive = $statusActive || $ownerActive || $channelActive;
    $totalDiscoverable = (int) ($filterCounts['all'] ?? 0);
    $listMatched = isset($listMatched) ? (int) $listMatched : null;
    $listMatchedIncomplete = (bool) ($listMatchedIncomplete ?? false);
    // Prefer projection-matched count so channel filters never claim the unfiltered total.
    if ($listMatched !== null) {
        $matchingCount = $listMatched;
    } elseif ($channelActive) {
        $matchingCount = (int) ($listCount ?? $listShown ?? 0);
    } else {
        $matchingCount = (int) ($filterCounts[$listFilter] ?? $filterCounts['all'] ?? 0);
    }
    $selection = array_filter([
        'conversation' => request()->integer('conversation') ?: null,
        'lead' => request()->integer('lead') ?: null,
        'call' => request()->integer('call') ?: null,
        'platform_conversation' => request()->string('platform_conversation')->toString() ?: null,
        'owner' => $ownerActive ? $ownerFilter : null,
        'channel' => $channelValue,
        'filter' => $listFilter,
    ]);
    $clearSelection = array_filter([
        'conversation' => request()->integer('conversation') ?: null,
        'lead' => request()->integer('lead') ?: null,
        'call' => request()->integer('call') ?: null,
        'platform_conversation' => request()->string('platform_conversation')->toString() ?: null,
        'filter' => 'all',
    ]);
    $statusOptions = [
        ['key' => 'all', 'label' => 'All', 'count' => $filterCounts['all'] ?? null],
        ['key' => 'needs', 'label' => 'Needs attention', 'count' => $filterCounts['needs'] ?? null],
        ['key' => 'waiting', 'label' => 'Waiting', 'count' => $filterCounts['waiting'] ?? null],
        ['key' => 'resolved', 'label' => 'Resolved', 'count' => $filterCounts['resolved'] ?? null],
        ['key' => 'archived', 'label' => 'Archive', 'count' => $filterCounts['archived'] ?? null],
        ['key' => 'spam', 'label' => 'Spam', 'count' => $filterCounts['spam'] ?? null],
    ];
    $activeStatus = collect($statusOptions)->firstWhere('key', $listFilter) ?? $statusOptions[0];
    $ownerLabel = match ($ownerFilter) {
        'mine' => 'Assigned to Me',
        'unassigned' => 'Unassigned',
        default => 'All Assignments',
    };
@endphp

@if ($section === 'inbox')
    {{-- Filters stays outside overflow so the dropdown is not clipped. Channels/actions may scroll. --}}
    <div class="d-flex align-items-center gap-2 flex-nowrap flex-shrink-0 mb-2" data-comms-section-bar data-comms-filter-bar data-comms-compact-toolbar data-comms-section-nav>
        <div class="dropdown flex-shrink-0" data-comms-filters-menu>
            <button
                type="button"
                @class(['btn btn-sm dropdown-toggle', 'btn-outline-primary' => $filtersActive, 'btn-ghost-secondary' => ! $filtersActive])
                data-bs-toggle="dropdown"
                data-bs-auto-close="outside"
                data-bs-popper-config='{"strategy":"fixed"}'
                aria-expanded="false"
                aria-haspopup="true"
                aria-label="{{ $filtersActive ? 'Filters Active' : 'Filters' }}"
                data-comms-filters-toggle
            >
                <x-tabler.icon name="adjustments-horizontal" class="me-1" />
                Filters
                @if ($filtersActive)
                    <span class="badge bg-primary-lt ms-1">On</span>
                @endif
            </button>
            <div class="dropdown-menu dropdown-menu-card" style="min-width: 16rem;" data-comms-filters-menu-panel>
                <span class="dropdown-header">Workflow Status</span>
                @foreach ($statusOptions as $statusOption)
                    <a
                        href="{{ route('operations.communications.inbox', array_merge($selection, ['filter' => $statusOption['key']])) }}"
                        @class(['dropdown-item', 'active' => $listFilter === $statusOption['key']])
                        @if ($listFilter === $statusOption['key']) aria-current="page" @endif
                    >
                        {{ $statusOption['label'] }}
                        @if (($statusOption['count'] ?? null) !== null)
                            <span class="float-end text-secondary">{{ $statusOption['count'] }}</span>
                        @endif
                    </a>
                @endforeach
                <div class="dropdown-divider"></div>
                <span class="dropdown-header">Assignment</span>
                @foreach ([
                    ['key' => 'everyone', 'label' => 'All Assignments'],
                    ['key' => 'mine', 'label' => 'Assigned to Me'],
                    ['key' => 'unassigned', 'label' => 'Unassigned'],
                ] as $ownerOption)
                    <a
                        href="{{ route('operations.communications.inbox', array_merge($selection, [
                            'owner' => $ownerOption['key'] === 'everyone' ? null : $ownerOption['key'],
                        ])) }}"
                        @class(['dropdown-item', 'active' => $ownerFilter === $ownerOption['key']])
                        @if ($ownerFilter === $ownerOption['key']) aria-current="page" @endif
                        data-comms-owner-filter="{{ $ownerOption['key'] }}"
                    >
                        {{ $ownerOption['label'] }}
                    </a>
                @endforeach
                @if ($filtersActive)
                    <div class="dropdown-divider"></div>
                    <a
                        href="{{ route('operations.communications.inbox', $clearSelection) }}"
                        class="dropdown-item"
                        data-comms-clear-filters
                    >Clear Filters / Show All</a>
                @endif
            </div>
        </div>

        <div class="vr flex-shrink-0 opacity-25" aria-hidden="true"></div>

        <div class="d-flex align-items-center gap-2 flex-nowrap flex-grow-1 min-w-0 overflow-x-auto" data-comms-folder-scroll>
            <nav class="flex-shrink-0" aria-label="Channel Filter" data-comms-channel-nav>
                <ul class="nav nav-pills flex-nowrap gap-1 mb-0">
                    @foreach ($channelOptions as $channelOption)
                        <li class="nav-item flex-shrink-0">
                            <a
                                href="{{ route('operations.communications.inbox', array_merge($selection, [
                                    'filter' => $listFilter,
                                    'channel' => $channelOption['value'] === 'all' ? null : $channelOption['value'],
                                ])) }}"
                                @class(['nav-link text-nowrap py-1 px-2', 'active' => $channelOption['active']])
                                @if ($channelOption['active']) aria-current="page" @endif
                                data-comms-channel-option="{{ $channelOption['value'] }}"
                            >
                                <x-tabler.icon :name="$channelOption['icon']" class="me-1" />
                                <span class="d-none d-sm-inline">{{ $channelOption['label'] }}</span>
                                <span class="visually-hidden d-sm-none">{{ $channelOption['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            @if ($filtersActive)
                <span class="small text-secondary text-nowrap flex-shrink-0 d-none d-md-inline" data-comms-filter-summary title="Matched rows in the current view versus all discoverable conversations">
                    {{ number_format($matchingCount) }}{{ $listMatchedIncomplete ? '+' : '' }} matching
                    @if ($totalDiscoverable > 0 && $matchingCount !== $totalDiscoverable)
                        of {{ number_format($totalDiscoverable) }}
                    @elseif ($totalDiscoverable > 0 && ! $channelActive && ! $ownerActive)
                        of {{ number_format($totalDiscoverable) }}
                    @endif
                    · {{ $activeStatus['label'] }}
                    @if ($ownerActive)
                        · {{ $ownerLabel }}
                    @endif
                    @if ($channelActive)
                        · {{ $activeChannel['label'] ?? $channelValue }}
                    @endif
                </span>
                <a
                    href="{{ route('operations.communications.inbox', $clearSelection) }}"
                    class="btn btn-sm btn-ghost-primary flex-shrink-0"
                    data-comms-clear-filters
                >Show All</a>
            @endif

            <div class="flex-grow-1 flex-shrink-0" aria-hidden="true" style="min-width: 0.5rem;"></div>

            @can(ArkCapability::OperationsAccess->value)
                <a
                    href="{{ route('operations.communications.inbox', array_merge($selection, ['filter' => 'archived'])) }}"
                    @class(['btn btn-sm flex-shrink-0', 'btn-outline-primary' => $listFilter === 'archived', 'btn-ghost-secondary' => $listFilter !== 'archived'])
                    title="Archived Conversations"
                    data-comms-folder="archived"
                >
                    Archive
                    @if (($filterCounts['archived'] ?? 0) > 0)
                        <span class="badge bg-secondary-lt ms-1">{{ $filterCounts['archived'] }}</span>
                    @endif
                </a>
                <a
                    href="{{ route('operations.communications.inbox', array_merge($selection, ['filter' => 'spam'])) }}"
                    @class(['btn btn-sm flex-shrink-0', 'btn-outline-primary' => $listFilter === 'spam', 'btn-ghost-secondary' => $listFilter !== 'spam'])
                    title="Spam Conversations"
                    data-comms-folder="spam"
                >
                    Spam
                    @if (($filterCounts['spam'] ?? 0) > 0)
                        <span class="badge bg-secondary-lt ms-1">{{ $filterCounts['spam'] }}</span>
                    @endif
                </a>
                <a
                    href="{{ route('operations.communications.calls') }}"
                    class="btn btn-sm btn-ghost-secondary flex-shrink-0"
                    title="Calls & Voicemail Library"
                >Calls Library</a>
                <a
                    href="{{ route('operations.communications.history') }}"
                    class="btn btn-sm btn-ghost-secondary flex-shrink-0"
                    title="Communications History"
                >History</a>
            @endcan
            @stack('ark-communications-links')
            </div>
        </div>
@else
    <div class="d-flex align-items-center gap-2 flex-shrink-0 mb-2" data-comms-section-bar>
        <nav class="flex-fill overflow-auto ark-comms-lanes" aria-label="Communications Sections" data-comms-section-nav>
            <ul class="nav nav-pills flex-nowrap">
                @can(ArkCapability::OperationsAccess->value)
                    <li class="nav-item">
                        <a href="{{ $allInboxUrl }}" class="nav-link text-nowrap">
                            Inbox
                        </a>
                    </li>
                    <li class="nav-item">
                        <a
                            href="{{ route('operations.communications.calls') }}"
                            @class(['nav-link text-nowrap', 'active' => $section === 'calls'])
                            @if ($section === 'calls') aria-current="page" @endif
                        >Calls & VM</a>
                    </li>
                    <li class="nav-item">
                        <a
                            href="{{ route('operations.communications.history') }}"
                            @class(['nav-link text-nowrap', 'active' => $section === 'history'])
                            @if ($section === 'history') aria-current="page" @endif
                        >History</a>
                    </li>
                @endcan
                @can(ArkCapability::CommunicationsCollaborate->value)
                    @cannot(ArkCapability::OperationsAccess->value)
                        <li class="nav-item">
                            <a
                                href="{{ route('operations.communications.involved') }}"
                                @class(['nav-link text-nowrap', 'active' => $section === 'involved'])
                                @if ($section === 'involved') aria-current="page" @endif
                            >Involved</a>
                        </li>
                    @endcannot
                @endcan
                @stack('ark-communications-links')
            </ul>
        </nav>
    </div>
@endif
