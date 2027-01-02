<x-operations.app title="Check In" ui="tabler">
    @php
        $intakeWorkspaceParams = $intakeWorkspaceParams ?? [];
    @endphp
    <x-tabler.page
        layout="fluid"
        title="Vehicle check-in"
        pretitle="Check In"
        actions-label="Check-In Navigation"
    >
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.workboard')" icon="layout-grid" label="Operations" />
            <x-tabler.page-action :href="route('operations.customers.search', ['intake' => 1])" icon="users" label="Customer Search" />
        </x-slot:actions>

        <p class="text-secondary mb-3" data-intake-guidance>Verify the customer and vehicle, capture why they are here, then open the repair order.</p>
        <div class="d-flex flex-column gap-3" data-intake @if ($appointment ?? null) data-intake-checkin @endif>
            @if (session('status'))
                <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
            @endif
            @if ($appointment ?? null)
                @php
                    $checkInArrived = $appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived;
                    $checkInHasRo = (bool) $appointment->repair_order_id;
                @endphp
                <a href="{{ route('operations.appointments.show', $appointment) }}" class="ark-intake-checkin__back">Appointment details</a>
                <div class="card" data-intake-appointment>
                    <div class="card-body">
                        <div class="ark-intake-checkin__vehicle">
                            {{ $appointment->vehicle ? trim($appointment->vehicle->year.' '.$appointment->vehicle->make.' '.$appointment->vehicle->model) : 'Vehicle not set yet' }}
                        </div>
                        <div class="text-secondary">{{ $appointment->displayName() }}</div>
                        @if ($appointment->vehicle?->vin)
                            <div class="small mt-2">VIN {{ $appointment->vehicle->vin }}</div>
                        @else
                            <div class="small mt-2 text-secondary">VIN not recorded</div>
                        @endif
                        @if ($appointment->concern)
                            <div class="mt-2" data-intake-customer-concern>
                                <div class="subheader">Customer concern</div>
                                <div>{{ $appointment->concern }}</div>
                            </div>
                        @endif
                        @if ($appointment->repairOrder)
                            <a href="{{ route('operations.repair-orders.show', $appointment->repairOrder) }}" class="btn btn-primary mt-3">Open RO</a>
                        @endif
                    </div>
                </div>
                <div class="ark-visit__steps" aria-label="Service visit steps" data-intake-visit-steps>
                    <span @class(['is-complete' => $checkInArrived])>
                        <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="car" /></span>
                        Travel
                    </span>
                    <span @class(['is-complete' => $checkInArrived])>
                        <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="pin" /></span>
                        Arrival
                    </span>
                    <span @class(['is-current' => ! $checkInHasRo, 'is-complete' => $checkInHasRo])>
                        <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="list-check" /></span>
                        Check-in
                    </span>
                    <span @class(['is-current' => $checkInHasRo])>
                        <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="tool" /></span>
                        Service
                    </span>
                </div>
            @endif

            @if (! $customer)
                @php
                    $intakeCustomerShowUrl = str_replace('0', '__CUSTOMER__', route('operations.intake.customers.show', ['customer' => 0]));
                    $intakeCustomerUpdateUrl = str_replace('0', '__CUSTOMER__', route('operations.customers.update', ['customer' => 0]));
                    // Phone-only capture is for inbound calls. Web lead Check-In also carries ?phone=
                    // but must not use the call-capture path (that path skips lead name prefill recovery).
                    $incomingCallCapture = request()->has('phone')
                        && ! request()->has('customer_id')
                        && ! request()->has('lead_id');
                    $initialIntakePhone = filled(old('phone')) ? old('phone') : ($prefillPhone ?? '');
                    $leadContactNames = $leadContactNames ?? ['first_name' => '', 'last_name' => ''];
                    $leadPrefillFirstName = filled(old('first_name')) ? old('first_name') : ($leadContactNames['first_name'] ?? '');
                    $leadPrefillLastName = filled(old('last_name')) ? old('last_name') : ($leadContactNames['last_name'] ?? '');
                    $leadPrefillReferral = filled(old('referral_source')) ? old('referral_source') : ($leadReferralSource ?? '');
                    $leadPrefillEmail = filled(old('email'))
                        ? old('email')
                        : ($lead?->contact_email ?? request()->query('email', ''));
                @endphp
                <div
                    class="row g-3 align-items-start"
                    data-intake-find-workspace
                    x-data="arkIntakeFindCustomer({
                        initialQuery: @js($searchQuery),
                        searchUrl: @js(route('operations.intake.customers.search')),
                        checkUrl: @js(route('operations.intake.customers.duplicates')),
                        customerShowUrl: @js($intakeCustomerShowUrl),
                        storeUrl: @js(route('operations.customers.store')),
                        customerUpdateUrl: @js($intakeCustomerUpdateUrl),
                        initialSelectedCustomerId: @js(old('customer_id') ? (int) old('customer_id') : null),
                        initialFirstName: @js($leadPrefillFirstName),
                        initialLastName: @js($leadPrefillLastName),
                        leadPrefill: @js([
                            'firstName' => $leadPrefillFirstName,
                            'lastName' => $leadPrefillLastName,
                            'phone' => $initialIntakePhone,
                            'email' => $leadPrefillEmail,
                            'contactPreference' => old('contact_preference', $lead?->contact_preference?->value ?? ''),
                            'referralSource' => $leadPrefillReferral,
                        ]),
                        leadId: @js($lead?->id),
                        initialPhone: @js($initialIntakePhone),
                        initialPhoneFromCall: @js($incomingCallCapture),
                        initialEmail: @js($leadPrefillEmail),
                        initialContactPreference: @js(old('contact_preference', $lead?->contact_preference?->value ?? '')),
                        initialAddressLine1: @js(old('address_line_1', '')),
                        initialAddressLine2: @js(old('address_line_2', '')),
                        initialCity: @js(old('city', '')),
                        initialState: @js(old('state', '')),
                        initialPostalCode: @js(old('postal_code', '')),
                        initialReferralSource: @js($leadPrefillReferral),
                        initialCustomerType: @js(old('customer_type', 'Retail')),
                    })"
                >
                    <div class="col-12 col-lg-5">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">Recognize Customer</h3>
                            </div>
                            <div class="card-body p-2 p-md-3">
                                @include('operations.intake.partials.vehicle-checkin', [
                                    'intakeWorkspaceParams' => $intakeWorkspaceParams,
                                ])
                            </div>
                            <div class="card-body p-2 p-md-3">
                                <label for="intake-customer-search" class="form-label">Search Existing</label>
                                <div class="input-icon">
                                    <span class="input-icon-addon">
                                        <x-tabler.icon name="search" />
                                    </span>
                                    <input
                                        id="intake-customer-search"
                                        x-model="query"
                                        type="search"
                                        @if (! $incomingCallCapture) autofocus @endif
                                        autocomplete="off"
                                        placeholder="Name, phone, email, plate, or VIN"
                                        class="form-control"
                                    >
                                </div>
                                <div x-show="searchLoading" x-cloak class="form-hint" aria-live="polite">Searching…</div>

                                <div x-ref="results">
                                    @include('operations.intake.partials.customer-search-results', [
                                        'searchQuery' => $searchQuery,
                                        'searchCustomers' => $searchCustomers,
                                    ])
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-7">
                        @include('operations.intake.partials.customer-create', [
                            'customerTypes' => $customerTypes,
                            'referralSources' => $referralSources,
                            'focusFirstName' => $incomingCallCapture,
                            'intakeWorkspaceParams' => $intakeWorkspaceParams,
                            'lastNameOptional' => $leadLastNameOptional ?? false,
                            'leadPrefillFirstName' => $leadPrefillFirstName,
                            'leadPrefillLastName' => $leadPrefillLastName,
                        ])
                    </div>
                </div>
            @else
                <div class="d-flex flex-column gap-3" data-intake-workspace>
                    @include('operations.intake.partials.intake-context-band', [
                        'customer' => $customer,
                        'intakeStep' => $intakeStep,
                        'selectedVehicle' => $selectedVehicle,
                        'searchQuery' => $searchQuery,
                        'intakeWorkspaceParams' => $intakeWorkspaceParams,
                    ])

                    @if ($intakeStep === 'vehicle')
                        @include('operations.intake.partials.vehicle-select', [
                            'customer' => $customer,
                            'lastVisitVehicle' => $lastVisitVehicle,
                            'intakeWorkspaceParams' => $intakeWorkspaceParams,
                            'lead' => $lead,
                        ])
                    @elseif ($intakeStep === 'open' && $selectedVehicle)
                        <form
                            id="advisor-intake-form"
                            method="POST"
                            action="{{ route('operations.intake.store') }}"
                            data-intake-open-stack
                        >
                            @csrf
                            @include('operations.intake.partials.intake-workspace-hidden')
                            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                            <input type="hidden" name="vehicle_id" value="{{ $selectedVehicle->id }}">

                            @include('operations.intake.partials.open-ro-form-body', [
                                'customer' => $customer,
                                'selectedVehicle' => $selectedVehicle,
                                'initialVisitReason' => $initialVisitReason,
                            ])
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
