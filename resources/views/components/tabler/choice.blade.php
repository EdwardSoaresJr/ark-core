@props(['name', 'value', 'title', 'detail' => null, 'icon' => null, 'checked' => false, 'type' => 'radio'])

{{-- One selectable option in a panel. $end holds a status badge. --}}
<label {{ $attributes->class(['ark-choice']) }}>
    <input class="form-check-input" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @checked($checked)>
    @if ($icon)
        <span class="ark-choice__icon"><x-tabler.icon :name="$icon" /></span>
    @endif
    <span class="ark-row__body">
        <span class="ark-choice__title"><span class="ark-row__title">{{ $title }}</span>{{ $end ?? '' }}</span>
        @if (filled($detail))
            <span class="ark-row__detail">{{ $detail }}</span>
        @endif
        {{ $slot }}
    </span>
</label>
