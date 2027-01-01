@php
    $tab = $attentionTab ?? 'open';
    $scope = ($attentionScope ?? 'shop') === 'mine' ? 'mine' : null;
    $tabUrl = function (string $name) use ($scope): string {
        return route('operations.work.queue', array_filter([
            'queue' => 'tasks',
            'scope' => $scope,
            'tab' => $name === 'open' ? null : $name,
        ]));
    };
@endphp
<nav class="nav nav-tabs card-header-tabs px-3" aria-label="Task status" data-attention-tabs>
    <a href="{{ $tabUrl('open') }}" @class(['nav-link', 'active' => $tab === 'open']) @if ($tab === 'open') aria-current="page" @endif data-attention-tab="open">
        Open
        @if (($openCount ?? 0) > 0)
            <span class="badge bg-secondary-lt ms-1">{{ $openCount }}</span>
        @endif
    </a>
    <a href="{{ $tabUrl('snoozed') }}" @class(['nav-link', 'active' => $tab === 'snoozed']) @if ($tab === 'snoozed') aria-current="page" @endif data-attention-tab="snoozed">
        Snoozed
        @if (($snoozedCount ?? 0) > 0)
            <span class="badge bg-secondary-lt ms-1">{{ $snoozedCount }}</span>
        @endif
    </a>
    <a href="{{ $tabUrl('completed') }}" @class(['nav-link', 'active' => $tab === 'completed']) @if ($tab === 'completed') aria-current="page" @endif data-attention-tab="completed">
        Completed
        @if (($completedCount ?? 0) > 0)
            <span class="badge bg-secondary-lt ms-1">{{ $completedCount }}</span>
        @endif
    </a>
</nav>
