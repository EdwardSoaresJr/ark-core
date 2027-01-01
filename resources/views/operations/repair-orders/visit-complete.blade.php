@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $invoicePaid = $balance->hasIssuedInvoice && $balance->balanceDueCents <= 0;
@endphp
<x-operations.app :title="'Visit complete · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Visit complete" pretitle="Mobile service visit">
        <div class="ark-ro-flow" data-visit-complete>
            <p class="text-secondary">{{ $vehicleLabel }} · {{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</p>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">Summary</h2></div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item">{{ $verified ? 'Repair verified' : 'Repair verification still open' }}</div>
                    <div class="list-group-item">{{ $invoicePaid ? 'Paid' : ($balance->hasIssuedInvoice ? 'Invoice issued' : 'Invoice not issued') }}</div>
                    @if ($canSeeFinancials)
                        <div class="list-group-item">Balance due {{ $money($balance->balanceDueCents) }}</div>
                    @endif
                    <div class="list-group-item">{{ $repairOrder->isTerminal() ? 'Vehicle released' : 'Keys and vehicle release stay on the release screen' }}</div>
                    @if ($appointment)
                        <div class="list-group-item">{{ $appointment->serviceTruck?->name ?? 'Bay or truck' }} · {{ $appointment->technician?->name ?? 'Unassigned' }}</div>
                    @endif
                </div>
            </section>
            <p class="text-secondary">Payment and repair-order closure stay separate. Confirm keys on the release screen. A payment entry alone never releases a vehicle.</p>
            <div class="btn-list">
                @if ($issuedInvoice)
                    <a href="{{ route('operations.repair-orders.estimate-documents.pdf.show', [$repairOrder, $issuedInvoice]) }}" class="btn">View receipt</a>
                @endif
                <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn">Vehicle release</a>
                <a href="{{ route('operations.appointments.index') }}" class="btn btn-primary">Back to schedule</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
