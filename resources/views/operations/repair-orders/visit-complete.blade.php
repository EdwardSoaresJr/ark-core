@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $invoicePaid = $balance->hasIssuedInvoice && $balance->balanceDueCents <= 0;
    $laneLabel = $appointment?->serviceTruck?->name
        ?? $repairOrder->shopBoardBayLabel()
        ?? 'Bay not recorded';
    $technician = $appointment?->technician?->name
        ?? $repairOrder->assignedTechnician?->name
        ?? 'Unassigned';
    $visitPretitle = ($appointment?->service_location_type?->isOnSite() ?? false)
        ? 'Mobile service visit'
        : 'RO #'.$repairOrder->repair_order_id;
@endphp
<x-operations.app :title="'Visit complete · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Visit complete" :pretitle="$visitPretitle">
        <div class="ark-ro-flow" data-visit-complete>
            <div class="text-center mb-3">
                <div class="mb-2" aria-hidden="true"><x-tabler.icon name="circle-check" /></div>
                <div class="fw-semibold">{{ $vehicleLabel !== '' ? $vehicleLabel : 'Vehicle not recorded' }}</div>
                <div class="text-secondary">{{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</div>
            </div>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">Summary</h2></div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item">{{ $verified ? 'Repair verified' : 'Repair verification still open' }}</div>
                    <div class="list-group-item">{{ $invoicePaid ? 'Paid' : ($balance->hasIssuedInvoice ? 'Invoice issued' : 'Invoice not issued') }}</div>
                    @if ($canSeeFinancials)
                        <div class="list-group-item">Balance due {{ $money($balance->balanceDueCents) }}</div>
                    @endif
                    <div class="list-group-item">Keys not recorded</div>
                    <div class="list-group-item">{{ $repairOrder->isTerminal() ? 'Vehicle released' : 'Vehicle not released' }}</div>
                </div>
            </section>
            <section class="card mb-3">
                <div class="card-body">
                    <div>{{ $laneLabel }} · {{ $technician }}</div>
                    <div class="text-secondary">Travel time not recorded · On site time not recorded</div>
                </div>
            </section>
            <p class="text-secondary">Payment and repair-order closure stay separate. Confirm keys on the release screen. A payment entry alone never releases a vehicle.</p>
            <div class="btn-list mb-2" data-visit-complete-receipt>
                @if ($issuedInvoice && $canViewEstimates)
                    <a href="{{ route('operations.repair-orders.estimate-documents.pdf.show', [$repairOrder, $issuedInvoice]) }}" class="btn">{{ $invoicePaid ? 'View receipt' : 'View invoice' }}</a>
                @elseif (! $issuedInvoice)
                    <span class="text-secondary">Receipt not recorded</span>
                @endif
                <span class="text-secondary">Send receipt not recorded</span>
                <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn">Vehicle release</a>
            </div>
            <div class="ark-visit-complete__actions" data-visit-complete-actions>
                <a href="{{ route('operations.appointments.index') }}" class="btn btn-primary w-100">Back to schedule</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
