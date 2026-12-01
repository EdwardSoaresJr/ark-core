@php
    $itemUrl = $item['select_url'] ?? $item['url'] ?? '#';
    $headline = $item['headline'] ?? $item['name'] ?? 'Unknown';
    $phone = trim((string) ($item['phone'] ?? $item['subtitle'] ?? ''));
    $preview = trim((string) ($item['preview'] ?? $item['snippet'] ?? ''));
    $ageLabel = trim((string) ($item['age_label'] ?? ''));
    $badge = trim((string) ($item['badge'] ?? ''));
    $badgeTone = (string) ($item['badge_tone'] ?? 'needs');
    $initials = (string) ($item['initials'] ?? '');
    $ownerInitials = (string) ($item['owner_initials'] ?? '');
    $sourceLabel = trim((string) ($item['source_label'] ?? ''));
    $assignedName = trim((string) ($item['assigned_name'] ?? ''));
    $assignedLabel = trim((string) ($item['assigned_label'] ?? ''));
    if ($assignedLabel === '') {
        $assignedLabel = $assignedName !== '' ? 'Assigned to '.$assignedName : 'Unassigned';
    } elseif ($assignedName === '' && ! str_starts_with(strtolower($assignedLabel), 'assigned') && strtolower($assignedLabel) !== 'unassigned') {
        $assignedName = $assignedLabel;
        $assignedLabel = 'Assigned to '.$assignedName;
    }
    $unread = ! empty($item['unread']);
    $roHint = trim(implode(' · ', array_filter([
        $item['ro_label'] ?? null,
        $item['vehicle_label'] ?? null,
    ])));
    // Red is kept for what is urgent: an overdue follow-up or a call that is ringing or in progress.
    $liveCall = ! empty($item['live_call']);
    $badgeClass = match ($badgeTone) {
        'urgent' => 'bg-red-lt',
        'waiting' => 'bg-yellow-lt',
        'follow' => 'bg-azure-lt',
        'resolved' => 'bg-green-lt',
        default => 'bg-primary-lt',
    };
    // Always show compact workflow status on All. Under a restrictive filter, skip repeating that filter's own label.
    $showBadge = $badge !== '' && (($listFilter ?? null) === null || $listFilter === 'all' || $badgeTone !== $listFilter);
    if (! empty($item['out_of_filter'])) {
        $showBadge = $badge !== '';
    }
    $channelIcon = (string) ($item['channel_icon'] ?? '');
    $channelText = (string) ($item['channel_text'] ?? '');
@endphp

<a
    href="{{ $itemUrl }}"
    data-comms-list-row
    data-comms-row-key="{{ $item['key'] ?? '' }}"
    data-comms-sort-at="{{ $item['sort_at'] ?? '' }}"
    @class(['list-group-item list-group-item-action ark-comms-row px-3 py-2', 'active' => $isSelected, 'ark-comms-row--unread' => $unread])
    @if ($isSelected) aria-current="true" @endif
>
    <div class="d-flex gap-3">
        <x-tabler.avatar :name="$headline" :initials="$initials" class="flex-shrink-0" />
        <div class="flex-fill overflow-hidden">
            <div class="d-flex align-items-center gap-1">
                @if (! empty($item['pinned']))
                    <span class="text-secondary flex-shrink-0" title="{{ ! empty($item['pin_shop']) ? 'Pinned for shop' : 'Pinned for you' }}" aria-label="{{ ! empty($item['pin_shop']) ? 'Pinned for shop' : 'Pinned for you' }}">
                        <x-tabler.icon name="pin" class="icon-inline" />
                    </span>
                @endif
                <span @class(['text-truncate', 'fw-bold' => $unread, 'fw-medium' => ! $unread])>{{ $headline }}</span>
                @if ($ageLabel !== '')
                    <span @class(['ms-auto ps-1 small text-nowrap', 'text-primary fw-medium' => $unread, 'text-secondary' => ! $unread])>{{ $ageLabel }}</span>
                @endif
            </div>
            <div class="d-flex align-items-center gap-2">
                <div @class(['small text-truncate flex-fill', 'text-body' => $unread, 'text-secondary' => ! $unread])>{{ $preview !== '' ? $preview : $phone }}</div>
                @if ($unread)
                    <span class="badge badge-dot bg-primary flex-shrink-0" role="img" aria-label="Unread" data-comms-unread></span>
                @endif
            </div>
            <div class="d-flex flex-wrap align-items-center gap-1 mt-1 small">
                @php
                    $channelBadges = is_array($item['channel_badges'] ?? null) ? $item['channel_badges'] : [];
                @endphp
                @if ($channelBadges !== [])
                    @foreach ($channelBadges as $badgeLabel)
                        <span class="badge bg-secondary-lt" data-comms-row-channel-badge>{{ $badgeLabel }}</span>
                    @endforeach
                @elseif ($channelIcon !== '' && $channelText !== '')
                    <span class="d-inline-flex align-items-center gap-1 text-secondary" title="{{ $channelText }}" data-comms-row-channel="{{ $item['channel'] ?? '' }}">
                        <x-tabler.icon :name="$channelIcon" class="icon-inline" />{{ $channelText }}
                    </span>
                @endif
                @if ($sourceLabel !== '')
                    <span class="badge bg-secondary-lt">{{ $sourceLabel }}</span>
                @endif
                @if ($liveCall)
                    <span class="badge bg-red-lt" data-comms-row-urgent>Live call</span>
                @endif
                @if ($showBadge)
                    <span class="badge {{ $badgeClass }}" @if ($badgeTone === 'urgent') data-comms-row-urgent @endif>{{ $badge }}</span>
                @endif
                <span
                    class="text-secondary text-truncate"
                    data-comms-row-assignment
                    title="{{ $assignedName !== '' ? 'Assigned advisor: '.$assignedName : 'Unassigned' }}"
                >{{ $assignedLabel }}</span>
                @php
                    $meta = implode(' · ', array_filter([$roHint, $phone !== $headline && $preview !== '' ? $phone : '']));
                @endphp
                @if ($meta !== '')
                    <span class="text-secondary text-truncate">{{ $meta }}</span>
                @endif
                @if ($ownerInitials !== '' && $assignedName !== '')
                    <span class="avatar avatar-xs ms-auto" title="Assigned to {{ $assignedName }}">{{ $ownerInitials }}</span>
                @endif
            </div>
        </div>
    </div>
</a>
