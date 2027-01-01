@php
    $assignedTechnician = $repairOrder->assignedTechnician;
    $technicianName = $assignedTechnician?->name ?? 'Unassigned';
@endphp
<div class="card" data-ro-assigned-technician>
    <div class="card-header">
        <h3 class="card-title">Assigned technician</h3>
    </div>
    <div class="card-body py-2">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="fw-semibold">{{ $technicianName }}</div>
                <div class="small text-secondary">Repair order assignment</div>
            </div>
            <a href="{{ route('operations.time-clock.index') }}" class="btn btn-sm">Time Clock</a>
        </div>
        @if (! $repairOrder->isTerminal() && ($technicians ?? collect())->isNotEmpty())
            <div class="mt-2">
                @include('operations.repair-orders.partials.repair-order-technician-select', [
                    'repairOrder' => $repairOrder,
                    'technicians' => $technicians,
                    'estimateVersion' => $estimateVersion,
                    'selectId' => 'workspace-assigned-technician',
                ])
            </div>
        @endif
        <p class="small text-secondary mb-0 mt-2">Elapsed job time stays on Time Clock until a repair-order timer is recorded.</p>
    </div>
</div>
