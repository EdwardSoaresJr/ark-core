@props([
    'locationType' => null,
    'address' => [],
    'idPrefix' => 'appointment',
    'customerMailingAddress' => null,
])

@php
    use App\Ark\Operations\Booking\ServiceLocationType;

    $selectedType = old('service_location_type', $locationType);
    $address = is_array($address) ? $address : [];
    $mailing = is_array($customerMailingAddress) ? $customerMailingAddress : [];
    $hasMailing = filled($mailing['line1'] ?? null);
@endphp

<fieldset
    class="form-fieldset"
    x-data="{
        locationType: @js($selectedType),
        mailing: @js($mailing),
        line1: @js(old('service_address_line1', $address['line1'] ?? '')),
        line2: @js(old('service_address_line2', $address['line2'] ?? '')),
        city: @js(old('service_address_city', $address['city'] ?? '')),
        state: @js(old('service_address_state', $address['state'] ?? '')),
        postalCode: @js(old('service_address_postal_code', $address['postal_code'] ?? '')),
        notes: @js(old('service_address_notes', $address['notes'] ?? '')),
        showAddress() {
            return this.locationType === @js(ServiceLocationType::CustomerSite->value)
                || this.locationType === @js(ServiceLocationType::FleetSite->value);
        },
        canPrefillMailing() {
            return this.showAddress()
                && Boolean(this.mailing?.line1)
                && ! String(this.line1 || '').trim();
        },
        useMailingAddress() {
            if (! this.mailing?.line1) {
                return;
            }
            this.line1 = this.mailing.line1 || '';
            this.line2 = this.mailing.line2 || '';
            this.city = this.mailing.city || '';
            this.state = this.mailing.state || '';
            this.postalCode = this.mailing.postal_code || '';
        },
    }"
    data-appointment-service-location
>
    <div class="subheader mb-2">Service location</div>
    <div class="form-hint mb-3">
        Shop visits stay at the bay. On-site visits need a service address for this appointment — separate from the customer’s mailing / billing address.
    </div>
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
        @if ($hasMailing)
            <div class="col-12" x-show="canPrefillMailing()">
                <button type="button" class="btn btn-sm" @click="useMailingAddress()">
                    Use customer mailing address
                </button>
                <div class="form-hint mt-1">Prefills the on-site service fields. Edit if the work happens somewhere else.</div>
            </div>
        @endif
        <div class="col-12">
            <label class="form-label" for="{{ $idPrefix }}-service-line1">Street</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-line1"
                name="service_address_line1"
                x-model="line1"
                class="form-control"
            >
        </div>
        <div class="col-12">
            <label class="form-label" for="{{ $idPrefix }}-service-line2">Apt / suite</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-line2"
                name="service_address_line2"
                x-model="line2"
                class="form-control"
            >
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="{{ $idPrefix }}-service-city">City</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-city"
                name="service_address_city"
                x-model="city"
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
                x-model="state"
                class="form-control"
            >
        </div>
        <div class="col-sm-3">
            <label class="form-label" for="{{ $idPrefix }}-service-postal">ZIP</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-postal"
                name="service_address_postal_code"
                x-model="postalCode"
                class="form-control"
            >
        </div>
        <div class="col-12">
            <label class="form-label" for="{{ $idPrefix }}-service-notes">Gate / parking notes</label>
            <input
                type="text"
                id="{{ $idPrefix }}-service-notes"
                name="service_address_notes"
                x-model="notes"
                class="form-control"
            >
        </div>
    </div>
</fieldset>
