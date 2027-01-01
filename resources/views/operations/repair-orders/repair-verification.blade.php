@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Repair verification · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Repair verification" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="RO #{{ $repairOrder->repair_order_id }}" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-repair-verification>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p>Review work actually performed. Original inspection evidence stays on the inspection. Missing completion is flagged from the recorded job progress.</p>

            @foreach ($jobs as $job)
                @php
                    $progress = $job->productionStatus();
                    $missing = $progress !== \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed;
                @endphp
                <section class="card mb-3" data-verification-job="{{ $job->id }}">
                    <div class="card-header">
                        <h2 class="card-title">{{ $job->summary }}</h2>
                        <div class="card-actions">{{ $progress->label() }}</div>
                    </div>
                    <div class="card-body">
                        @if ($missing)
                            <p class="text-warning mb-2" data-verification-missing>Verification is incomplete while this job is not completed.</p>
                        @else
                            <p class="mb-2">This job is marked completed.</p>
                        @endif
                        @if (filled($job->verified_findings))
                            <p>{{ $job->verified_findings }}</p>
                        @endif
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $job]) }}" class="btn btn-sm">Open job</a>
                    </div>
                </section>
            @endforeach

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Original inspection evidence</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($findings as $finding)
                        <div class="list-group-item">
                            <div class="fw-medium">{{ $finding['label'] }}</div>
                            @if (filled($finding['measurement']))
                                <div class="small text-secondary">{{ $finding['measurement'] }}</div>
                            @endif
                            @if (filled($finding['first_photo_url']))
                                <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" width="96" height="72" class="mt-2">
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No recorded inspection findings.</div>
                    @endforelse
                </div>
                <div class="card-body">
                    <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="btn btn-sm">Open inspection media</a>
                    <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn btn-sm">Vehicle release</a>
                    <a href="{{ route('operations.repair-orders.visit.payment', $repairOrder) }}" class="btn btn-sm btn-primary">Collect payment</a>
                </div>
            </section>
        </div>
    </x-tabler.page>
</x-operations.app>
