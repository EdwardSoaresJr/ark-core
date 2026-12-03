@php
    use App\Ark\Operations\Customers\CustomerIdentityType;
    use App\Ark\Operations\Settings\ShopSettings;

    $hubCustomerTypes = $customerTypes ?? \App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog::selectableForCustomers(ShopSettings::current());
    $customerFieldInvalid = fn (string $field): bool => $errors->has($field);
    $hubIdentityType = old('identity_type', $customer->identityType()->value);
@endphp

<x-tabler.workspace-modal
    :initial-task="$initialTask ?? null"
    :initial-context="$initialContext ?? []"
>
    <div data-workspace-modal-panel x-show="task === 'hub-customer'" x-cloak>
        <form
            method="POST"
            action="{{ route('operations.customers.update', $customer) }}"
            data-workspace-modal-form="hub-customer"
            x-data="{ identityType: @js($hubIdentityType) }"
        >
            @csrf
            @method('PATCH')
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="hub-customer-identity-type">Customer type</label>
                    <select id="hub-customer-identity-type" name="identity_type" class="form-select" x-model="identityType" @class(['form-select', 'is-invalid' => $customerFieldInvalid('identity_type')])>
                        @foreach (CustomerIdentityType::cases() as $identityType)
                            <option value="{{ $identityType->value }}">{{ $identityType->label() }}</option>
                        @endforeach
                    </select>
                    <div class="form-hint">Independent of billing class. Does not change pricing or liability by itself.</div>
                </div>
                <div class="col-12" x-show="identityType === 'business'" x-cloak>
                    <label class="form-label" for="hub-customer-business-name">Business name</label>
                    <input id="hub-customer-business-name" name="business_name" value="{{ old('business_name', $customer->business_name) }}" :required="identityType === 'business'" @class(['form-control', 'is-invalid' => $customerFieldInvalid('business_name')])>
                    @error('business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6" x-show="identityType === 'individual'" x-cloak>
                    <label class="form-label" for="hub-customer-first-name">First name</label>
                    <input id="hub-customer-first-name" name="first_name" value="{{ old('first_name', $customer->isBusiness() ? '' : $customer->first_name) }}" :required="identityType === 'individual'" @class(['form-control', 'is-invalid' => $customerFieldInvalid('first_name')])>
                    @error('first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6" x-show="identityType === 'individual'" x-cloak>
                    <label class="form-label" for="hub-customer-last-name">Last name</label>
                    <input id="hub-customer-last-name" name="last_name" value="{{ old('last_name', $customer->isBusiness() ? '' : $customer->last_name) }}" :required="identityType === 'individual'" @class(['form-control', 'is-invalid' => $customerFieldInvalid('last_name')])>
                    @error('last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="hub-customer-phone"><span x-text="identityType === 'business' ? 'Business phone' : 'Phone'"></span></label>
                    <input id="hub-customer-phone" name="phone" value="{{ old('phone', $customer->phone) }}" @class(['form-control', 'is-invalid' => $customerFieldInvalid('phone')])>
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="hub-customer-email"><span x-text="identityType === 'business' ? 'Business email' : 'Email'"></span></label>
                    <input id="hub-customer-email" name="email" value="{{ old('email', $customer->email) }}" type="email" @class(['form-control', 'is-invalid' => $customerFieldInvalid('email')])>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    @include('operations.customers.partials.contact-preference-select', [
                        'selected' => old('contact_preference', $customer->contact_preference?->value),
                        'inputId' => 'hub-customer-contact-preference',
                        'labelClass' => 'form-label',
                        'selectClass' => 'form-select mt-2',
                    ])
                    @error('contact_preference')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="hub-customer-messenger-psid">Messenger PSID</label>
                    <input id="hub-customer-messenger-psid" name="messenger_psid" value="{{ old('messenger_psid', $customer->messenger_psid) }}" autocomplete="off" @class(['form-control', 'is-invalid' => $customerFieldInvalid('messenger_psid')])>
                    @error('messenger_psid')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="hub-customer-type">Billing class</label>
                    @php
                        $hubClassOptions = collect($hubCustomerTypes)->values();
                        $hubCurrentClass = $customer->billingClassRow();
                        $hubSelectedClassKey = old('billing_class_key', $hubCurrentClass['key'] ?? null);
                        if ($hubCurrentClass !== null && ! $hubClassOptions->contains('key', $hubCurrentClass['key'])) {
                            $hubClassOptions->prepend($hubCurrentClass);
                        }
                        $hubOverpaymentDefault = old(
                            'overpayment_disposition_default',
                            $customer->overpayment_disposition_default?->value
                                ?? \App\Ark\Operations\Financial\OverpaymentDisposition::Ask->value,
                        );
                    @endphp
                    <select id="hub-customer-type" name="billing_class_key" @class(['form-select', 'is-invalid' => $customerFieldInvalid('billing_class_key') || $customerFieldInvalid('customer_type')])>
                        @foreach ($hubClassOptions as $type)
                            <option value="{{ $type['key'] }}" @selected($hubSelectedClassKey === $type['key'])>{{ $type['name'] }}</option>
                        @endforeach
                    </select>
                    @error('billing_class_key')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @error('customer_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="hub-overpayment-disposition">Overpayment default</label>
                    <select
                        id="hub-overpayment-disposition"
                        name="overpayment_disposition_default"
                        @class(['form-select', 'is-invalid' => $customerFieldInvalid('overpayment_disposition_default')])
                    >
                        @foreach (\App\Ark\Operations\Financial\OverpaymentDisposition::customerDefaults() as $disposition)
                            <option value="{{ $disposition->value }}" @selected($hubOverpaymentDefault === $disposition->value)>
                                {{ $disposition->label() }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-hint">When a payment exceeds selected invoices, ask staff, keep account credit, or return excess when possible. Staff can override on each payment.</div>
                    @error('overpayment_disposition_default')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="hub-customer-notes">Notes</label>
                    <textarea id="hub-customer-notes" name="notes" rows="8" @class(['form-control font-monospace', 'is-invalid' => $customerFieldInvalid('notes')])>{{ old('notes', $customer->notes) }}</textarea>
                    @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </form>
    </div>

    @foreach ($customer->vehicles as $hubVehicle)
        <div
            data-workspace-modal-panel
            x-show="task === 'hub-vehicle' && String(context.vehicleId) === '{{ $hubVehicle->id }}'"
            x-cloak
        >
            <form
                method="POST"
                action="{{ route('operations.customers.vehicles.update', [$customer, $hubVehicle]) }}"
                data-workspace-modal-form="hub-vehicle"
                x-data="arkVehicleDecode(@js([
                    'decodeUrl' => route('operations.vehicles.decode-vin'),
                    'csrfToken' => csrf_token(),
                ]))"
            >
                @csrf
                @method('PATCH')
                @include('operations.vehicles.partials.workspace-vehicle-fields-tabler', [
                    'vehicle' => $hubVehicle,
                    'idPrefix' => 'hub-vehicle-'.$hubVehicle->id,
                ])
            </form>
        </div>
    @endforeach

    <div data-workspace-modal-panel x-show="task === 'hub-vehicle-create'" x-cloak>
        <form
            method="POST"
            action="{{ route('operations.customers.vehicles.store', $customer) }}"
            data-workspace-modal-form="hub-vehicle-create"
            x-data="arkVehicleDecode(@js([
                'decodeUrl' => route('operations.vehicles.decode-vin'),
                'csrfToken' => csrf_token(),
            ]))"
        >
            @csrf
            @include('operations.vehicles.partials.workspace-vehicle-fields-tabler', [
                'vehicle' => null,
                'idPrefix' => 'hub-vehicle-new',
            ])
        </form>
    </div>

    <div data-workspace-modal-panel x-show="task === 'hub-document'" x-cloak>
        @include('operations.documents.partials.add-document-panel-tabler', [
            'customer' => $customer,
            'storeUrl' => route('operations.customers.documents.store', $customer),
            'scanUrl' => route('operations.customers.documents.scan', $customer),
            'customerRepairOrders' => $customer->repairOrders ?? collect(),
            'repairOrder' => null,
        ])
    </div>
</x-tabler.workspace-modal>
