@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Work approved · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Work approved" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="Updated RO" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-job-approved>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p>Opening this screen does not start labor. Start work from the repair order when the technician is ready.</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">{{ $concern->summary }}</h2>
                    <div class="card-actions">{{ $concern->disposition?->label() ?? 'Draft' }}</div>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($concern->lines as $line)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $line->description }}</span>
                            <span>{{ $money((int) $line->total_cents) }}</span>
                        </div>
                    @endforeach
                    <div class="list-group-item">Progress: {{ $concern->productionStatus()->label() }}</div>
                    <div class="list-group-item">Technician: {{ $repairOrder->assignedTechnician?->name ?: 'Unassigned' }}</div>
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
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

            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-primary">Open updated RO</a>
        </div>
    </x-tabler.page>
</x-operations.app>
