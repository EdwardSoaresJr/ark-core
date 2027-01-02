@props([
    'label',
    'value' => null,
    'detail' => null,
    'tone' => 'neutral',
    'icon' => null,
    'href' => null,
    'unavailable' => 'Unavailable',
])

@php
    // One figure in an .ark-metrics grid. A missing value reads as unavailable and is never shown as zero.
    $metricTag = filled($href) ? 'a' : 'div';
    $metricMissing = $value === null || $value === '';
@endphp
<{{ $metricTag }} @if (filled($href)) href="{{ $href }}" @endif {{ $attributes->class(['ark-metric', "ark-metric--{$tone}"]) }} data-ark-metric>
    @if ($icon)
        <span class="ark-metric__icon"><x-tabler.icon :name="$icon" /></span>
    @endif
    <div class="ark-metric__body">
        <div class="ark-metric__label">{{ $label }}</div>
        <div @class(['ark-metric__value', 'is-unavailable' => $metricMissing])>{{ $metricMissing ? $unavailable : $value }}</div>
        @if (filled($detail))
            <div class="ark-metric__detail">{{ $detail }}</div>
        @endif
        {{ $slot }}
    </div>
</{{ $metricTag }}>
