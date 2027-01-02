@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $appointment = $repairOrder->appointments->first();
    $bayLabel = $repairOrder->shopBoardBayLabel();
    $laneLabel = $appointment?->serviceTruck?->name ?? $bayLabel ?? 'Bay not recorded';
    $technician = $repairOrder->assignedTechnician?->name ?: 'Unassigned';
    $verifiedCount = $jobs->filter(fn ($job) => $job->productionStatus() === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed)->count();
    $readyForReview = $jobs->isNotEmpty() && $verifiedCount === $jobs->count();
    $backHref = $appointment
        ? route('operations.appointments.show', ['appointment' => $appointment, 'visit' => 1])
        : route('operations.repair-orders.show', $repairOrder);
    $backLabel = $appointment ? 'Mobile service visit' : 'RO #'.$repairOrder->repair_order_id;
@endphp
<x-operations.app :title="'Verify repair · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Verify repair" pretitle="Repair verification">
        <x-slot:actions>
            <x-tabler.page-action :href="$backHref" icon="arrow-left" :label="$backLabel" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-repair-verification>
            <a href="{{ $backHref }}" class="ark-visit-verification__back">{{ $backLabel }}</a>
            <section class="card mb-2" data-verification-identity-card>
                <div class="card-body">
                    <div class="fw-semibold">RO #{{ $repairOrder->repair_order_id }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</div>
                    <div class="text-secondary">{{ $repairOrder->customer?->name }} · {{ $laneLabel }} · {{ $technician }}</div>
                    <div class="text-secondary" data-verification-identity>{{ $bayLabel ?: 'Bay not recorded' }} · {{ $technician }}</div>
                </div>
            </section>
            <div class="ark-visit__steps mb-2" aria-label="Service visit steps">
                <span>
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="car" /></span>
                    Travel
                </span>
                <span>
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="pin" /></span>
                    Arrival
                </span>
                <span>
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="list-check" /></span>
                    Check-in
                </span>
                <span class="is-current">
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="tool" /></span>
                    Service
                </span>
            </div>
            <p class="text-secondary ark-ro-verification-intro">Review work actually performed. Original inspection evidence stays on the inspection. Missing completion is flagged from the recorded job progress.</p>

            @foreach ($jobs as $job)
                @php
                    $progress = $job->productionStatus();
                    $missing = $progress !== \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed;
                    $jobLine = $job->lines->first()?->description;
                    $beforePhoto = $findings->first(fn (array $finding): bool => filled($finding['first_photo_url'] ?? null));
                @endphp
                <section class="card mb-2" data-verification-job="{{ $job->id }}">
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
                        <div class="list-group list-group-flush mb-2" data-verification-job-checks>
                            <div class="list-group-item px-0">Wheel torque not recorded</div>
                            <div class="list-group-item px-0">Brake pedal not recorded</div>
                            <div class="list-group-item px-0">Road test not recorded</div>
                        </div>
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $job]) }}" class="btn btn-sm">Open job</a>
                    </div>
                </section>
            @endforeach

            <section class="card mb-3" data-verification-final-checks>
                <div class="card-header">
                    <h2 class="card-title">Final checks</h2>
                </div>
                <div class="card-body">
                    <div class="list-group list-group-flush">
                        <div class="list-group-item px-0">Wheel torque not recorded</div>
                        <div class="list-group-item px-0">Brake pedal not recorded</div>
                        <div class="list-group-item px-0">Road test not recorded</div>
                    </div>
                    <p class="text-secondary mb-0 mt-2">Final checks not recorded</p>
                </div>
            </section>

            <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="card mb-3 text-decoration-none" data-verification-media>
                <div class="card-body d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">View all media</span>
                    <span aria-hidden="true">›</span>
                </div>
            </a>

            <div class="alert {{ $readyForReview ? 'alert-success' : 'alert-info' }}" data-verification-status>
                {{ $verifiedCount }} {{ $verifiedCount === 1 ? 'job' : 'jobs' }} verified · {{ $readyForReview ? 'Ready for final review' : 'Not ready for final review' }}
            </div>

            <section class="card mb-3" data-verification-evidence>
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
                    @if (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersCloseout->value))
                        <a href="{{ route('operations.repair-orders.visit.payment', $repairOrder) }}" class="btn btn-sm">Collect payment</a>
                    @endif
                </div>
            </section>

            @if (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersCloseout->value))
            <div class="ark-ro-verification-actions" data-visit-verification-actions>
                <a href="{{ route('operations.repair-orders.visit.payment', $repairOrder) }}" class="btn btn-primary w-100 mb-2" data-verification-invoice>Review invoice</a>
            </div>
            @endif
            <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn w-100" data-verification-quality>Review quality checks</a>
        </div>
    </x-tabler.page>
</x-operations.app>
