@props(['title', 'detail' => null, 'href' => null, 'icon' => null, 'image' => null, 'value' => null, 'chevron' => null, 'tone' => 'action', 'dot' => null])

{{-- One record in a panel: optional icon tile or photo, a strong title, supporting detail and a trailing value. $actions holds separate controls beside the row. --}}
@php
    $rowTag = filled($href) ? 'a' : ($attributes->get('type') === 'button' ? 'button' : 'div');
    $rowChevron = $chevron ?? $rowTag !== 'div';
@endphp
@isset($actions)<div class="ark-row-group">@endisset
<{{ $rowTag }} @if (filled($href)) href="{{ $href }}" @endif {{ $attributes->class(['ark-row']) }}>
    @if (filled($image))
        <img src="{{ $image }}" alt="" class="ark-row__image" width="88" height="66" loading="lazy">
    @elseif ($icon)
        <span class="ark-row__tile ark-tone--{{ $tone }}"><x-tabler.icon :name="$icon" /></span>
    @endif
    <span class="ark-row__body">
        <span class="ark-row__title">@if ($dot)<span class="ark-dot ark-tone--{{ $dot }}" aria-hidden="true"></span>@endif{{ $title }}</span>
        @if (filled($detail))
            <span class="ark-row__detail">{{ $detail }}</span>
        @endif
        {{ $slot }}
    </span>
    @isset($end)
        <span class="ark-row__end">@if (filled($value))<span class="ark-row__value">{{ $value }}</span>@endif{{ $end }}</span>
    @elseif (filled($value))
        <span class="ark-row__value">{{ $value }}</span>
    @endisset
    @if ($rowChevron)
        <x-tabler.icon name="chevron-right" class="ark-row__chevron" />
    @endif
</{{ $rowTag }}>
@isset($actions)<div class="ark-row-group__actions">{{ $actions }}</div></div>@endisset
