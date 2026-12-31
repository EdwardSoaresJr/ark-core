@props(['label' => 'Loading'])

<div {{ $attributes->class(['ark-loading']) }} role="status" aria-live="polite">
    <span class="ark-loading__spinner" aria-hidden="true"></span>
    <span class="ark-loading__label">{{ $label }}</span>
</div>
