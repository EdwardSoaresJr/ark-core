@php
    use App\Ark\Operations\Leads\LeadContactPreference;

    $selected = old('contact_preference', $selected ?? null);
    $inputId = $inputId ?? 'contact_preference';
    $inputName = $inputName ?? 'contact_preference';
    $labelClass = $labelClass ?? 'form-label';
    $selectClass = $selectClass ?? 'form-select';
    $xModel = $xModel ?? null;
@endphp

<label for="{{ $inputId }}" class="{{ $labelClass }}">
    Preferred Contact
    <select
        id="{{ $inputId }}"
        name="{{ $inputName }}"
        class="{{ $selectClass }}"
        @if ($xModel) x-model="{{ $xModel }}" @endif
    >
        <option value="" @unless($xModel) @selected($selected === null || $selected === '') @endunless>Not Set</option>
        @foreach (LeadContactPreference::cases() as $option)
            <option value="{{ $option->value }}" @unless($xModel) @selected($selected === $option->value) @endunless>
                {{ $option->formLabel() }}
            </option>
        @endforeach
    </select>
</label>
