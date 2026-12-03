{{--
    Per-repair-order recipient overrides, inside the RO "Manage contacts" modal.
    Params: repairOrder
    Routing only: never changes the customer or vehicle contact defaults, grants portal access, approves work, or moves the bill.
--}}
@php
    use App\Ark\Operations\Directory\Routing\RecipientRoutingResolver;
    use App\Ark\Operations\Directory\Routing\RoutingPurpose;

    // Load raw purpose strings first so a corrupt/legacy value cannot 500 the whole Manage contacts modal.
    $overrideRows = $repairOrder->contactOverrides()
        ->with(['person.endpoints', 'organization.endpoints'])
        ->orderBy('purpose')
        ->get();
    $overrides = $overrideRows->filter(function ($override): bool {
        $raw = $override->getAttributes()['purpose'] ?? null;

        return is_string($raw) && RoutingPurpose::tryFrom($raw) !== null;
    })->values();
    $overrideResolver = app(RecipientRoutingResolver::class);
@endphp

<div class="mt-4 pt-3 border-top" data-ro-contact-overrides>
    <div class="subheader mb-1">Recipients for this repair order only</div>
    <p class="small text-secondary mb-2">
        Use this when one visit needs a different person or company to receive a message (for example, the fleet manager for this estimate).
        It does not change the customer or vehicle contacts above.
    </p>

    @forelse ($overrides as $override)
        @php($resolved = $overrideResolver->forRepairOrder($repairOrder, $override->purpose))
        <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 mb-1 small" data-ro-contact-override="{{ $override->id }}">
            <span class="badge bg-purple-lt text-capitalize">{{ $override->purpose->label() }}</span>
            <span class="fw-medium">{{ $override->displayLabel() }}</span>
            <span class="text-secondary">{{ $resolved->emailSource === 'repair_order_override' ? ($resolved->email ?: 'no email on file') : 'no email on file - customer default is used' }}</span>
            <form method="POST" action="{{ route('operations.repair-orders.contact-overrides.destroy', [$repairOrder, $override]) }}" class="ms-auto" data-refresh-scope="worksheet" @submit.prevent="arkRoOverlaySubmit($event)">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-ghost-danger">Clear</button>
            </form>
        </div>
    @empty
        <p class="small text-secondary">No overrides. This repair order follows the customer and vehicle contacts.</p>
    @endforelse

    <form method="POST" action="{{ route('operations.repair-orders.contact-overrides.store', $repairOrder) }}" class="border rounded p-2 mt-2" data-refresh-scope="worksheet" @submit.prevent="arkRoOverlaySubmit($event)" data-ro-contact-override-form>
        @csrf
        <div class="row g-2">
            <div class="col-12 col-md-4">
                <label class="form-label" for="ro-override-purpose">Message</label>
                <select class="form-select" id="ro-override-purpose" name="purpose" required>
                    @foreach (RoutingPurpose::repairOrderOverridable() as $purpose)
                        <option value="{{ $purpose->value }}">{{ ucfirst($purpose->label()) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4">
                @include('operations.directory.partials.ro-picker', ['type' => 'person', 'field' => 'person_id', 'label' => 'Send to person', 'placeholder' => 'Search people'])
            </div>
            <div class="col-12 col-md-4">
                @include('operations.directory.partials.ro-picker', ['type' => 'organization', 'field' => 'organization_id', 'label' => 'or company', 'placeholder' => 'Search companies', 'kind' => ''])
            </div>
            <div class="col-12">
                <label class="form-label" for="ro-override-endpoint">Specific email or phone (optional)</label>
                <input type="number" class="form-control" id="ro-override-endpoint" name="endpoint_id" min="1" placeholder="Endpoint id from the contact's card" inputmode="numeric">
                <div class="form-hint">Leave blank to use their primary email/phone. Must belong to the person or company above.</div>
            </div>
        </div>
        <label class="form-check mt-2 mb-1">
            <input class="form-check-input" type="checkbox" name="confirm_routing_only" value="1" required>
            <span class="form-check-label small">
                I understand this only changes who is suggested to receive this message on this repair order. It does not change the customer's or vehicle's contacts,
                give portal access, authorize work, or make them responsible for the bill.
            </span>
        </label>
        <div class="text-end"><button type="submit" class="btn btn-primary btn-sm">Save recipient for this repair order</button></div>
    </form>
</div>
