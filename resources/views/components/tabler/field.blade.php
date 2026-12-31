@props(['name', 'label', 'error' => null])

@php
    $message = $error ?? $errors->first($name);
@endphp
<div {{ $attributes->class(['ark-field']) }}>
    <label class="form-label" for="{{ $name }}">{{ $label }}</label>
    {{ $slot }}
    @if (filled($message))
        <div class="ark-field__error invalid-feedback d-block" id="{{ $name }}-error">{{ $message }}</div>
    @endif
</div>
