{{-- Lazy body for the RO Manage contacts modal. Params: repairOrder, canManageRo, canManageCustomer, canUseDirectory --}}
@if (! $canUseDirectory)
    <div class="alert alert-warning mb-0">You need directory access to assign contacts.</div>
@else
    @if ($canManageCustomer)
        @include('operations.customers.partials.contact-assignments', [
            'customer' => $repairOrder->customer,
            'submitMode' => 'worksheet',
            'currentVehicleId' => $repairOrder->vehicle_id,
        ])
    @endif
    @if ($canManageRo)
        @include('operations.repair-orders.partials.contact-overrides', ['repairOrder' => $repairOrder])
    @endif
@endif
