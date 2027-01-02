@props(['name', 'label', 'error' => null, 'hint' => null, 'required' => false])

@php
    $message = $error ?? $errors->first($name);
@endphp
<div {{ $attributes->class(['ark-field']) }}>
    <label class="form-label" for="{{ $name }}">{{ $label }}@if ($required)<span class="ark-field__required" aria-hidden="true">*</span>@endif</label>
    {{ $slot }}
    @if (filled($hint))
        <div class="ark-field__hint" id="{{ $name }}-hint">{{ $hint }}</div>
    @endif
    @if (filled($message))
        <div class="ark-field__error invalid-feedback d-block" id="{{ $name }}-error">{{ $message }}</div>
    @endif
</div>
