@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Review estimate · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Review estimate" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.visit.diagnosis', $repairOrder)" icon="arrow-left" label="Diagnosis" />
        </x-slot:actions>
        <div class="ark-ro-flow" data-visit-supplement>
            <p class="text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <section class="card mb-3">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Approved</span>
                        <span>{{ $forecast['approved_label'] }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Additional request</span>
                        <span>{{ $forecast['pending_label'] }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Projected total</span>
                        <span>{{ $forecast['projected_label'] }}</span>
                    </div>
                </div>
            </section>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">New recommendation</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($recommended as $concern)
                        <div class="list-group-item">{{ $concern->summary }}</div>
                    @empty
                        <div class="list-group-item text-secondary">No additional recommendation is waiting for approval.</div>
                    @endforelse
                </div>
            </section>
            @if (($forecast['pending_cents'] ?? 0) > 0 || ($forecast['needs_authorization_cents'] ?? 0) > 0)
                <div class="alert alert-info">Additional approval needed</div>
            @endif
            <p class="text-secondary">Additional work stays unauthorized until the customer decides on the current estimate.</p>
            <div class="btn-list">
                <a href="{{ route('operations.repair-orders.customer-preview', $repairOrder) }}" class="btn">Preview estimate</a>
                <a href="{{ route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']) }}" class="btn btn-primary">Send for approval</a>
                <a href="{{ route('operations.repair-orders.visit.approved', $repairOrder) }}" class="btn">Work approved</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
