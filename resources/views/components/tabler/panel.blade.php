@props(['title' => null, 'icon' => null, 'accent' => false, 'level' => 2, 'tag' => 'section'])

{{-- A titled surface. $aside sits beside the title; $total closes the panel with a highlighted amount. --}}
<{{ $tag }} {{ $attributes->class(['ark-panel', 'ark-panel--accent' => $accent]) }}>
    @if (filled($title))
        <div class="ark-panel__head">
            <h{{ $level }} class="ark-panel__title">@if ($icon)<x-tabler.icon :name="$icon" />@endif<span>{{ $title }}</span></h{{ $level }}>
            @isset($aside)
                <div class="ark-panel__aside">{{ $aside }}</div>
            @endisset
        </div>
    @endif
    {{ $slot }}
    @isset($total)
        <div {{ $total->attributes->class(['ark-panel__total']) }}>{{ $total }}</div>
    @endisset
</{{ $tag }}>
