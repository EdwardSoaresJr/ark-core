@props(['label' => 'More actions', 'text' => null, 'up' => false, 'textBind' => null])

{{-- Overflow menu. Children are links or buttons; a text label shows that label, otherwise a dots button. --}}
<div {{ $attributes->class(['dropdown', 'ark-menu', 'dropup' => $up]) }}>
    <button type="button" @class(['btn', 'btn-icon' => blank($text), 'ark-menu__toggle']) data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" aria-label="{{ $label }}" title="{{ $label }}">
        @if (filled($text))
            @if ($textBind)<span x-text="{{ $textBind }}">{{ $text }}</span>@else{{ $text }}@endif<x-tabler.icon name="chevron-down" />
        @else
            <x-tabler.icon name="dots" />
        @endif
    </button>
    <div class="dropdown-menu dropdown-menu-end ark-menu__list">{{ $slot }}</div>
</div>
