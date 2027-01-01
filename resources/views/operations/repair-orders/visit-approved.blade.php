@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Work approved · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Work approved" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.visit.supplement', $repairOrder)" icon="arrow-left" label="Review estimate" />
        </x-slot:actions>
        <div class="ark-ro-flow" data-visit-approved>
            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-visit-approved__back">RO #{{ $repairOrder->repair_order_id }}</a>
            @php
                $latestApproval = $repairOrder->approvalEvents->sortByDesc('approved_at')->first();
            @endphp
            @if ($latestApproval)
                <div class="alert alert-success" role="status">
                    {{ \App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::headline($latestApproval) }}
                    · {{ $latestApproval->approved_at?->timezone(config('app.display_timezone'))->format('g:i A') ?? 'time not recorded' }}
                    · {{ $latestApproval->approved_by ?: 'Customer portal' }}
                </div>
            @else
                <div class="alert alert-warning" role="status">Customer approval not recorded</div>
            @endif
            <p class="text-secondary">{{ $vehicleLabel }} · RO #{{ $repairOrder->repair_order_id }}</p>
            <p>Opening this screen does not start labor. Start approved work when the technician is ready. A decline, stale link, or pending response does not authorize new work.</p>
            <section class="card mb-3">
                <div class="list-group list-group-flush">
                    @forelse ($approved as $concern)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>
                                {{ $concern->summary }}
                                <span class="badge bg-green-lt">Approved</span>
                                · {{ $concern->productionStatus()->label() }}
                            </span>
                            @if ($canSeeFinancials)
                                <span>{{ $money((int) $concern->lines->sum('total_cents')) }}</span>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No approved work is recorded yet.</div>
                    @endforelse
                    @if ($canSeeFinancials)
                        <div class="list-group-item d-flex justify-content-between fw-bold">
                            <span>Authorized total</span>
                            <span>{{ $money($approvedTotals->totalCents()) }}</span>
                        </div>
                    @endif
                </div>
            </section>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">Approval history</h2></div>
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
            <div class="ark-visit-approved__actions" data-visit-approved-actions>
                @if ($canStartWork && $startConcern)
                    <form method="post" action="{{ route('operations.repair-orders.concerns.production-status', [$repairOrder, $startConcern]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <button type="submit" name="production_status" value="in_progress" class="btn btn-primary">Start approved work</button>
                    </form>
                @else
                    <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-primary">Open updated RO</a>
                @endif
                <a href="{{ route('operations.repair-orders.verification', $repairOrder) }}" class="btn">Verify repair</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
