@props([
    'kind' => 'empty',
    'title',
    'icon' => null,
    'inline' => false,
])

@php
    // Empty, error, unavailable, restricted and success states inside a panel. The default slot explains; $action offers the next step.
    $stateIcon = $icon ?? match ($kind) {
        'error' => 'circle-x',
        'unavailable', 'restricted' => 'alert-triangle',
        'success' => 'circle-check',
        default => 'circle-dashed',
    };
@endphp
<div {{ $attributes->class(['ark-state', "ark-state--{$kind}", 'ark-state--inline' => $inline]) }} role="{{ $kind === 'error' ? 'alert' : 'status' }}" data-ark-state="{{ $kind }}">
    <span class="ark-state__icon"><x-tabler.icon :name="$stateIcon" /></span>
    <div class="ark-state__body">
        <p class="ark-state__title">{{ $title }}</p>
        @if ($slot->isNotEmpty())
            <div class="ark-state__text">{{ $slot }}</div>
        @endif
    </div>
    @isset($action)
        <div class="ark-state__actions">{{ $action }}</div>
    @endisset
</div>
