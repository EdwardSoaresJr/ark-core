@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $canSeeFinancials = (bool) ($canSeeFinancials ?? auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::FinancialView->value));
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $mileage = $repairOrder->resolvedMileageIn();
    $bayLabel = $repairOrder->shopBoardBayLabel();
    $jobUrl = route('operations.repair-orders.jobs.show', [$repairOrder, $concern]);
    $roUrl = route('operations.repair-orders.show', $repairOrder);
@endphp
<x-operations.app :title="'Work approved · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Work approved" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$roUrl" icon="arrow-left" label="Updated RO" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-job-approved>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'job',
            ])
            <a href="{{ $roUrl }}" class="ark-job-approved__back" data-job-approved-back>Updated RO</a>
            <p class="text-secondary">{{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</p>
            <p>Opening this screen does not start labor. Start work from the repair order when the technician is ready.</p>

            <section class="card mb-3" data-approved-vehicle>
                <div class="card-body d-flex justify-content-between gap-3">
                    <span>{{ $vehicleLabel !== '' ? $vehicleLabel : 'Vehicle not recorded' }}</span>
                    <span>{{ $bayLabel ?: 'Bay not recorded' }} · {{ $mileage ? number_format($mileage).' mi' : 'Mileage not recorded' }}</span>
                </div>
            </section>

            <section class="card mb-3" data-approved-job>
                <div class="card-header">
                    <h2 class="card-title">{{ $concern->summary }}</h2>
                    <div class="card-actions"><span class="badge bg-green-lt">{{ $concern->disposition?->label() ?? 'Draft' }}</span></div>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($concern->lines as $line)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $line->description }}</span>
                            @if ($canSeeFinancials)
                                <span>{{ $money((int) $line->total_cents) }}</span>
                            @endif
                        </div>
                    @endforeach
                    <div class="list-group-item">Progress: {{ $concern->productionStatus()->label() }}</div>
                    <div class="list-group-item">Assigned to {{ $repairOrder->assignedTechnician?->name ?: 'Unassigned' }}</div>
                    @if ($canSeeFinancials)
                        <div class="list-group-item d-flex justify-content-between fw-bold">
                            <span>Approved subtotal</span>
                            <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                        </div>
                    @endif
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Approval history</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($repairOrder->approvalEvents as $approvalEvent)
                        <div class="list-group-item">
                            <div class="fw-medium">{{ \App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::headline($approvalEvent) }}</div>
                            <div class="small text-secondary">{{ $approvalEvent->approved_by ?: 'Customer' }} · {{ $approvalEvent->approved_at?->timezone(config('app.display_timezone'))->format('M j, g:i A') ?? 'time not recorded' }}</div>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No customer approval has been recorded yet.</div>
                    @endforelse
                </div>
            </section>

            <div class="ark-ro-approved-actions btn-list">
                <a href="{{ $jobUrl }}" class="btn btn-primary">Open job</a>
                <a href="{{ $roUrl }}" class="btn">View RO #{{ $repairOrder->repair_order_id }}</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
