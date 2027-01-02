@props(['label' => 'Loading', 'rows' => 0])

@if ((int) $rows > 0)
    <div {{ $attributes->class(['ark-loading-rows']) }} role="status" aria-live="polite" aria-busy="true">
        <span class="sr-only">{{ $label }}</span>
        @for ($row = 0; $row < (int) $rows; $row++)
            <span class="ark-skeleton" aria-hidden="true"></span>
        @endfor
    </div>
@else
    <div {{ $attributes->class(['ark-loading']) }} role="status" aria-live="polite">
        <span class="ark-loading__spinner" aria-hidden="true"></span>
        <span class="ark-loading__label">{{ $label }}</span>
    </div>
@endif
