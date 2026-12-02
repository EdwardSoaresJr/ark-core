@props([
    'locationType' => null,
    'address' => [],
    'idPrefix' => 'appointment',
])

@php
    use App\Ark\Operations\Booking\ServiceLocationType;

    $selectedType = old('service_location_type', $locationType);
    $address = is_array($address) ? $address : [];
@endphp

<fieldset
    class="form-fieldset"
    x-data="{
        locationType: @js($selectedType),
        showAddress() {
            return this.locationType === @js(ServiceLocationType::CustomerSite->value)
                || this.locationType === @js(ServiceLocationType::FleetSite->value);
        },
    }"
    data-appointment-service-location
>
    <div class="subheader mb-2">Service location</div>
    <div class="mb-3">
        <label class="form-label" for="{{ $idPrefix }}-service-location-type">Where service happens</label>
        <select
            id="{{ $idPrefix }}-service-location-type"
            name="service_location_type"
            class="form-select"
            x-model="locationType"
        >
            <option value="" @selected($selectedType === null || $selectedType === '' || $selectedType === ServiceLocationType::Shop->value)>
                At the shop
            </option>
            @foreach ([ServiceLocationType::CustomerSite, ServiceLocationType::FleetSite] as $type)
                <option value="{{ $type->value }}" @selected($selectedType === $type->value)>
                    {{ $type->label() }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="row g-3" x-show="showAddress()" x-cloak>
        <div class="col-12">
            <label class="form-label" for="{{ $idPrefix }}-service-line1">Street</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-line1"
                name="service_address_line1"
                value="{{ old('service_address_line1', $address['line1'] ?? '') }}"
                class="form-control"
            >
        </div>
        <div class="col-12">
            <label class="form-label" for="{{ $idPrefix }}-service-line2">Apt / suite</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-line2"
                name="service_address_line2"
                value="{{ old('service_address_line2', $address['line2'] ?? '') }}"
                class="form-control"
            >
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="{{ $idPrefix }}-service-city">City</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-city"
                name="service_address_city"
                value="{{ old('service_address_city', $address['city'] ?? '') }}"
                class="form-control"
            >
        </div>
        <div class="col-sm-3">
            <label class="form-label" for="{{ $idPrefix }}-service-state">State</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-state"
                name="service_address_state"
                maxlength="32"
                value="{{ old('service_address_state', $address['state'] ?? '') }}"
                class="form-control"
            >
        </div>
        <div class="col-sm-3">
            <label class="form-label" for="{{ $idPrefix }}-service-postal">ZIP</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-postal"
                name="service_address_postal_code"
                value="{{ old('service_address_postal_code', $address['postal_code'] ?? '') }}"
                class="form-control"
            >
        </div>
        <div class="col-12">
            <label class="form-label" for="{{ $idPrefix }}-service-notes">Gate / parking notes</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-notes"
                name="service_address_notes"
                value="{{ old('service_address_notes', $address['notes'] ?? '') }}"
                class="form-control"
            >
        </div>
    </div>
</fieldset>