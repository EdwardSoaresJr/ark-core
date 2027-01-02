@props(['tone' => 'info', 'icon' => null, 'title' => null])

{{-- A short status message with an icon. --}}
@php
    $noticeIcon = $icon ?? match ($tone) {
        'success' => 'circle-check',
        'warning', 'attention' => 'alert-triangle',
        'danger' => 'circle-x',
        default => 'info-circle',
    };
@endphp
<div {{ $attributes->class(['ark-notice', "ark-tone--{$tone}"]) }}>
    <x-tabler.icon :name="$noticeIcon" />
    <div class="ark-notice__body">
        @if (filled($title))
            <strong class="ark-notice__title">{{ $title }}</strong>
        @endif
        {{ $slot }}
    </div>
</div>
