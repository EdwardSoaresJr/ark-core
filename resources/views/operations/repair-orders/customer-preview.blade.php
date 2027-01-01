@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Customer preview · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Customer preview" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder'])" icon="arrow-left" label="Return to edit" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-customer-preview>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p>This preview shows customer scope, evidence, additional cost, and existing approvals. Private notes, cost, and margin stay off this screen. Returning to edit does not send the estimate.</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Existing approvals</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($approved as $approvedConcern)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $approvedConcern->summary }}</span>
                            <span>{{ $money($totals->concernSubtotalCents($approvedConcern->id)) }}</span>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No approved work yet.</div>
                    @endforelse
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Proposed work</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($proposed as $proposedConcern)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <span>{{ $proposedConcern->summary }}</span>
                                <span>{{ $money($totals->concernSubtotalCents($proposedConcern->id)) }}</span>
                            </div>
                            @if (filled($proposedConcern->customer_states))
                                <div class="small text-secondary">{{ $proposedConcern->customer_states }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No proposed work on this estimate.</div>
                    @endforelse
                </div>
            </section>

            <div class="btn-list">
                <a href="{{ route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']) }}" class="btn">Return to edit</a>
                @if ($hasLines)
                    <a href="{{ route('operations.repair-orders.portal-preview', $repairOrder) }}" class="btn btn-primary">Open customer view</a>
                @endif
                <a href="{{ route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']) }}#send" class="btn">Continue to send</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
