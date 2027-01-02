@props(['title' => null, 'icon' => null, 'accent' => false, 'level' => 2, 'tag' => 'section', 'collapsible' => false, 'open' => true])

{{-- A titled surface. $aside sits beside the title; $heading replaces the plain title; $total closes the panel with a highlighted amount. --}}
@php
    $panelTag = $collapsible ? 'details' : $tag;
    $headTag = $collapsible ? 'summary' : 'div';
@endphp
<{{ $panelTag }} @if ($collapsible && $open) open @endif {{ $attributes->class(['ark-panel', 'ark-panel--accent' => $accent, 'ark-panel--collapsible' => $collapsible]) }}>
    @if (filled($title) || isset($heading))
        <{{ $headTag }} class="ark-panel__head">
            <h{{ $level }} class="ark-panel__title">@if ($icon)<x-tabler.icon :name="$icon" />@endif<span>{{ $heading ?? $title }}</span></h{{ $level }}>
            @isset($aside)
                <div class="ark-panel__aside">{{ $aside }}</div>
            @endisset
            @if ($collapsible)
                <x-tabler.icon name="chevron-down" class="ark-panel__chevron" />
            @endif
        </{{ $headTag }}>
    @endif
    {{ $slot }}
    @isset($total)
        <div {{ $total->attributes->class(['ark-panel__total']) }}>{{ $total }}</div>
    @endisset
</{{ $panelTag }}>
