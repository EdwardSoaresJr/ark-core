{{--
    Manage who the shop talks to on a customer account. Shared by the repair order "Manage contacts" modal
    and the customer Contacts tab.
    Params: customer, submitMode ('worksheet' inside a repair order, 'plain' on the customer page), currentVehicleId?
--}}
@php
    use App\Ark\Operations\Directory\Enums\CustomerContactRole;
    use App\Ark\Operations\Directory\Enums\EndpointChannel;

    $submitMode = $submitMode ?? 'plain';
    $currentVehicleId = $currentVehicleId ?? null;
    $contactAssignments = $contactAssignments ?? $customer->contactAssignments()->with(['person.endpoints', 'vehicle'])->orderBy('role')->orderBy('id')->get();
    $contactVehicles = $customer->vehicles()->orderBy('id')->get();
    $submitAttributes = $submitMode === 'worksheet'
        ? 'data-refresh-scope="worksheet" @submit.prevent="arkRoOverlaySubmit($event)"'
        : '';
    $endpointValue = fn ($person, EndpointChannel $channel) => $person?->endpoints
        ->filter(fn ($endpoint) => $endpoint->channel === $channel && filled($endpoint->value))
        ->sortByDesc('is_primary')
        ->first()?->value;
@endphp

<div data-contact-assignments>
    <div class="alert alert-info small" role="note">
        Assigning a contact tells the shop who to reach for each kind of message. It does <strong>not</strong> give them portal access
        and does <strong>not</strong> make them responsible for the bill - the customer account stays the payer.
    </div>

    <div class="mb-3">
        <div class="subheader mb-1">Customer record (default)</div>
        <div class="border rounded px-2 py-1 small" data-contact-default>
            <span class="fw-medium">{{ $customer->name }}</span>
            <span class="text-secondary">· {{ $customer->display_phone ?: 'no phone' }} · {{ $customer->email ?: 'no email' }}</span>
            <div class="text-secondary">Used for every message unless a role below says otherwise.</div>
        </div>
    </div>

    @php
        $accountAssignments = $contactAssignments->filter(fn ($assignment) => $assignment->role?->isAccountScoped() ?? true)->values();
        $vehicleAssignments = $contactAssignments->filter(fn ($assignment) => $assignment->role?->isVehicleScoped() ?? false)->values();
    @endphp

    <div class="mb-3">
        <div class="subheader mb-1">Account contacts</div>
        @forelse ($accountAssignments as $assignment)
            <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 mb-1 small" data-contact-assignment="{{ $assignment->id }}">
                <span class="badge bg-blue-lt">{{ $assignment->role->label() }}</span>
                @if ($assignment->is_default)
                    <span class="badge bg-green-lt">Default</span>
                @endif
                <span class="fw-medium">{{ $assignment->person?->name() ?? 'Removed contact' }}</span>
                <span class="text-secondary">
                    {{ $endpointValue($assignment->person, EndpointChannel::Phone) ?: 'no phone' }} ·
                    {{ $endpointValue($assignment->person, EndpointChannel::Email) ?: 'no email' }}
                </span>
                <form method="POST" action="{{ route('operations.customers.contact-assignments.destroy', [$customer, $assignment]) }}" class="ms-auto" {!! $submitAttributes !!}>
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-ghost-danger">Remove</button>
                </form>
            </div>
        @empty
            <p class="small text-secondary mb-0">No account contacts yet. Messages use the customer record until roles are assigned.</p>
        @endforelse
    </div>

    <div class="mb-3">
        <div class="subheader mb-1">Vehicle drivers</div>
        <p class="small text-secondary mb-1">Permanent drivers belong on a vehicle. Temporary drop-off contacts belong on the visit.</p>
        @forelse ($vehicleAssignments as $assignment)
            <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 mb-1 small" data-contact-assignment="{{ $assignment->id }}">
                <span class="badge bg-blue-lt">{{ $assignment->role->label() }}</span>
                @if ($assignment->is_default)
                    <span class="badge bg-green-lt">Default</span>
                @endif
                <span class="fw-medium">{{ $assignment->person?->name() ?? 'Removed contact' }}</span>
                <span class="text-secondary">
                    {{ $endpointValue($assignment->person, EndpointChannel::Phone) ?: 'no phone' }} ·
                    {{ $endpointValue($assignment->person, EndpointChannel::Email) ?: 'no email' }}
                </span>
                <span class="text-secondary">· {{ $assignment->vehicle ? $assignment->vehicle->display_name : 'Choose a vehicle' }}</span>
                <form method="POST" action="{{ route('operations.customers.contact-assignments.destroy', [$customer, $assignment]) }}" class="ms-auto" {!! $submitAttributes !!}>
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-ghost-danger">Remove</button>
                </form>
            </div>
        @empty
            <p class="small text-secondary mb-0">No vehicle drivers assigned.</p>
        @endforelse
    </div>

    <form
        method="POST"
        action="{{ route('operations.customers.contact-assignments.store', $customer) }}"
        class="border rounded p-2"
        {!! $submitAttributes !!}
        data-contact-assignment-form
        x-data="{ role: '{{ CustomerContactRole::Primary->value }}' }"
    >
        @csrf
        <div class="subheader mb-2">Add a contact</div>
        <div class="row g-2">
            <div class="col-12 col-md-5">
                @include('operations.directory.partials.ro-picker', ['type' => 'person', 'field' => 'person_id', 'label' => 'Contact', 'placeholder' => 'Search people or create new'])
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="contact-role-{{ $submitMode }}">Role</label>
                <select class="form-select" name="role" id="contact-role-{{ $submitMode }}" required x-model="role">
                    @foreach (CustomerContactRole::cases() as $role)
                        <option value="{{ $role->value }}">{{ $role->label() }}{{ $role->isVehicleScoped() ? ' (vehicle)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4" x-show="role === '{{ CustomerContactRole::Driver->value }}'" x-cloak>
                <label class="form-label" for="contact-vehicle-{{ $submitMode }}">Vehicle</label>
                <select class="form-select" name="vehicle_id" id="contact-vehicle-{{ $submitMode }}" :disabled="role !== '{{ CustomerContactRole::Driver->value }}'">
                    <option value="">Select vehicle</option>
                    @foreach ($contactVehicles as $contactVehicle)
                        <option value="{{ $contactVehicle->id }}" @selected((int) $currentVehicleId === (int) $contactVehicle->id)>
                            {{ $contactVehicle->display_name }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3 mt-2">
            <label class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="is_default" value="1">
                <span class="form-check-label small">Default for this role</span>
            </label>
            <button type="submit" class="btn btn-primary btn-sm ms-auto">Add contact</button>
        </div>
    </form>
</div>
