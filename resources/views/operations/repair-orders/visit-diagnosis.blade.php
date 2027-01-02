@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $appointment = $repairOrder->appointments->first();
@endphp
<x-operations.app :title="'Diagnosis · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" :title="'RO #'.$repairOrder->repair_order_id" pretitle="Diagnosis">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="Repair order" />
        </x-slot:actions>
        <div class="ark-ro-flow" data-visit-diagnosis>
            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-visit-diagnosis__back">Repair order</a>
            <section class="card mb-3">
                <div class="card-body">
                    <div class="fw-semibold">{{ $vehicleLabel !== '' ? $vehicleLabel : 'Vehicle' }}</div>
                    <div class="text-secondary">{{ $repairOrder->customer?->name }} · {{ $appointment?->serviceTruck?->name ?? $repairOrder->shopBoardBayLabel() ?? 'Bay not recorded' }}</div>
                </div>
            </section>
            <div class="btn-list mb-3" data-visit-diagnosis-tabs>
                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-sm">Work</a>
                <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="btn btn-sm">Inspection</a>
                <a href="{{ route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']) }}" class="btn btn-sm">Notes</a>
                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-sm">More</a>
            </div>
            @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                <section class="card mb-3">
                    <div class="card-header">
                        <h2 class="card-title">{{ $concern->summary }}</h2>
                        <div class="card-actions">{{ $concern->disposition?->label() ?? 'Draft' }}</div>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between gap-2 align-items-center mb-2">
                            @if ($canSeeFinancials)
                                <div class="fw-semibold">{{ $money($totals->concernSubtotalCents($concern->id)) }}</div>
                            @endif
                            <div class="text-secondary">{{ $repairOrder->assignedTechnician?->name ?? 'Unassigned' }} · Time not recorded</div>
                        </div>
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn btn-sm">Open job</a>
                    </div>
                </section>
            @endforeach
            <p class="text-secondary" data-visit-diagnosis-note>Record findings and evidence in the existing repair order and inspection. Completing diagnosis does not authorize additional work.</p>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">Findings</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($findings as $finding)
                        <div class="list-group-item">
                            <div class="fw-medium">{{ $finding['label'] }}</div>
                            @if (filled($finding['note']))
                                <div class="small text-secondary">{{ $finding['note'] }}</div>
                            @endif
                            @if (filled($finding['first_photo_url']))
                                <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" width="96" height="72" class="mt-2">
                            @else
                                <div class="small text-secondary mt-2">Finding photo not recorded</div>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No recorded findings yet. Finding photo not recorded.</div>
                    @endforelse
                </div>
            </section>
            <div class="ark-ro-diagnosis-actions btn-list">
                @if ($concern)
                    <a href="{{ route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]) }}" class="btn">Add recommendation</a>
                    <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'complete' => 1]) }}" class="btn btn-primary">Complete diagnosis</a>
                @endif
                <a href="{{ route('operations.repair-orders.visit.supplement', $repairOrder) }}" class="btn">Review estimate</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
