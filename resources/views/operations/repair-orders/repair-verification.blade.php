@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $bayLabel = $repairOrder->shopBoardBayLabel();
    $technician = $repairOrder->assignedTechnician?->name ?: 'Unassigned';
    $verifiedCount = $jobs->filter(fn ($job) => $job->productionStatus() === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed)->count();
    $readyForReview = $jobs->isNotEmpty() && $verifiedCount === $jobs->count();
@endphp
<x-operations.app :title="'Repair verification · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Repair verification" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="RO #{{ $repairOrder->repair_order_id }}" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-repair-verification>
            <p class="text-secondary mb-1">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p class="text-secondary" data-verification-identity>{{ $bayLabel ?: 'Bay not recorded' }} · {{ $technician }}</p>
            <p>Review work actually performed. Original inspection evidence stays on the inspection. Missing completion is flagged from the recorded job progress.</p>

            @foreach ($jobs as $job)
                @php
                    $progress = $job->productionStatus();
                    $missing = $progress !== \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed;
                    $jobLine = $job->lines->first()?->description;
                    $beforePhoto = $findings->first(fn (array $finding): bool => filled($finding['first_photo_url'] ?? null));
                @endphp
                <section class="card mb-3" data-verification-job="{{ $job->id }}">
                    <div class="card-header">
                        <h2 class="card-title">{{ $job->summary }}</h2>
                        <div class="card-actions">
                            <span class="badge {{ $missing ? 'bg-secondary-lt' : 'bg-green-lt' }}">{{ $missing ? $progress->label() : 'Verified' }}</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2" data-verification-photos>
                            <div class="col-6">
                                <div class="small text-secondary">Before</div>
                                @if ($beforePhoto)
                                    <img src="{{ $beforePhoto['first_photo_url'] }}" alt="{{ $beforePhoto['label'] }}" class="img-fluid rounded">
                                @else
                                    <p class="text-secondary mb-0">Before photo not recorded</p>
                                @endif
                            </div>
                            <div class="col-6">
                                <div class="small text-secondary">After</div>
                                <p class="text-secondary mb-0">After photo not recorded</p>
                            </div>
                        </div>
                        @if (filled($jobLine))
                            <p class="mb-2">{{ $jobLine }}</p>
                        @endif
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

            <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="card mb-3 text-decoration-none" data-verification-media>
                <div class="card-body d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">View all media</span>
                    <span aria-hidden="true">›</span>
                </div>
            </a>

            <div class="alert {{ $readyForReview ? 'alert-success' : 'alert-info' }}" data-verification-status>
                {{ $verifiedCount }} {{ $verifiedCount === 1 ? 'job' : 'jobs' }} verified · {{ $readyForReview ? 'Ready for final review' : 'Not ready for final review' }}
            </div>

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
                    <a href="{{ route('operations.repair-orders.visit.payment', $repairOrder) }}" class="btn btn-sm">Collect payment</a>
                </div>
            </section>

            <div class="ark-ro-verification-actions">
                <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn btn-primary w-100" data-verification-quality>Review quality checks</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
