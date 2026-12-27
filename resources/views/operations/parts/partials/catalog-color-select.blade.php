@php
    $colorName = $name ?? 'color';
    $colorValue = $value ?? '';
    $allowAutomatic = $allowAutomatic ?? false;
@endphp
<label class="d-block">
    <span class="{{ $labelClass ?? 'form-label' }}">Button Color</span>
    <select
        name="{{ $colorName }}"
        class="form-select {{ $selectClass ?? '' }}"
    >
        @if ($allowAutomatic)
            <option value="" @selected($colorValue === '' || $colorValue === null)>Automatic</option>
        @endif
        @foreach (\App\Ark\Operations\Parts\PartsCatalogButtonColor::labels() as $colorKey => $colorLabel)
            <option value="{{ $colorKey }}" @selected($colorValue === $colorKey)>{{ $colorLabel }}</option>
        @endforeach
    </select>
</label>
