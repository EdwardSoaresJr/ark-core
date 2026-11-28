@php
    use App\Ark\Runtime\Authorization\ArkCapability;

    $listFilter = $listFilter ?? request()->string('filter')->toString() ?: 'all';
    $ownerFilter = $ownerFilter ?? 'everyone';
    $filterCounts = is_array($filterCounts ?? null) ? $filterCounts : [];
    $channelOptions = is_array($channelOptions ?? null) ? $channelOptions : [];
    $activeChannel = collect($channelOptions)->firstWhere('active', true) ?? ($channelOptions[0] ?? null);
    $channelValue = $activeChannel !== null && ($activeChannel['value'] ?? 'all') !== 'all' ? $activeChannel['value'] : null;
    $selection = array_filter([
        'conversation' => request()->integer('conversation') ?: null,
        'lead' => request()->integer('lead') ?: null,
        'call' => request()->integer('call') ?: null,
        'platform_conversation' => request()->string('platform_conversation')->toString() ?: null,
        'owner' => $ownerFilter !== 'everyone' ? $ownerFilter : null,
        'channel' => $channelValue,
        'filter' => $listFilter !== 'all' ? $listFilter : 'all',
    ]);
    $statusOptions = [
        ['key' => 'all', 'label' => 'All statuses', 'count' => $filterCounts['all'] ?? null],
        ['key' => 'needs', 'label' => 'Needs attention', 'count' => $filterCounts['needs'] ?? null],
        ['key' => 'waiting', 'label' => 'Waiting', 'count' => $filterCounts['waiting'] ?? null],
        ['key' => 'resolved', 'label' => 'Resolved', 'count' => $filterCounts['resolved'] ?? null],
    ];
    $activeStatus = collect($statusOptions)->firstWhere('key', $listFilter) ?? $statusOptions[0];
@endphp

@if ($section === 'inbox')
    <div class="d-flex flex-column gap-2 flex-shrink-0 mb-2" data-comms-section-bar>
        <nav class="overflow-auto" aria-label="Channel filter" data-comms-channel-nav>
            <ul class="nav nav-pills flex-nowrap gap-1">
                @foreach ($channelOptions as $channelOption)
                    <li class="nav-item">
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
                            {{ $channelOption['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="d-flex align-items-center gap-2 flex-wrap" data-comms-status-bar>
            <div class="dropdown flex-shrink-0" data-comms-status-filter>
                <button
                    type="button"
                    @class(['btn btn-sm dropdown-toggle', 'btn-outline-primary' => $listFilter !== 'all'])
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                    aria-label="Status: {{ $activeStatus['label'] }}"
                >
                    {{ $activeStatus['label'] }}
                    @if (($activeStatus['count'] ?? null) !== null)
                        <span class="badge bg-secondary-lt ms-1">{{ $activeStatus['count'] }}</span>
                    @endif
                </button>
                <div class="dropdown-menu">
                    <span class="dropdown-header">Workflow status</span>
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
                </div>
            </div>

            @can(ArkCapability::OperationsAccess->value)
                <a
                    href="{{ route('operations.communications.calls') }}"
                    class="btn btn-sm btn-ghost-secondary ms-auto"
                    title="Calls & voicemail library"
                >Calls library</a>
            @endcan
        </div>
    </div>
@else
    <div class="d-flex align-items-center gap-2 flex-shrink-0 mb-2" data-comms-section-bar>
        <nav class="flex-fill overflow-auto ark-comms-lanes" aria-label="Communications sections" data-comms-section-nav>
            <ul class="nav nav-pills flex-nowrap">
                @can(ArkCapability::OperationsAccess->value)
                    <li class="nav-item">
                        <a href="{{ route('operations.communications.inbox', ['filter' => 'all']) }}" class="nav-link text-nowrap">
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
            </ul>
        </nav>
    </div>
@endif
