@props(['tone' => 'info', 'icon' => null, 'title' => null, 'dismissible' => false])

{{-- A short status message with an icon. $dismissible adds a close button. --}}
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
    @if ($dismissible)
        <button type="button" class="ark-notice__close" aria-label="Dismiss" onclick="this.closest('.ark-notice').hidden = true" data-notice-dismiss><x-tabler.icon name="x" /></button>
    @endif
</div>
