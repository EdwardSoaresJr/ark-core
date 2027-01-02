@php
    $reviewConcerns = $repairOrder->concerns->sortBy('position');
    $reviewCounts = [
        'all' => $reviewConcerns->count(),
        'approved' => $reviewConcerns->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved)->count(),
        'deferred' => $reviewConcerns->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Deferred)->count(),
        'declined' => $reviewConcerns->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Declined)->count(),
    ];
    $approvedSubtotalCents = $reviewConcerns
        ->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved)
        ->sum(fn ($reviewConcern) => $totals->concernSubtotalCents($reviewConcern->id));
    $customerName = trim(($repairOrder->customer?->first_name ?? '').' '.($repairOrder->customer?->last_name ?? '')) ?: 'Customer';
    $vehicleTitle = $repairOrder->vehicle?->display_name ?? 'Vehicle';
    $builderUrl = route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']);
    $openAuthorization = request()->query('panel') === 'authorization';
    $approvalEvents = $repairOrder->approvalEvents ?? collect();
    $firstApproved = $reviewConcerns->first(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved);
    $allApproved = $reviewCounts['all'] > 0 && $reviewCounts['approved'] === $reviewCounts['all'];
    $presentationRevision = app(\App\Ark\Operations\Presentation\PresentedEstimateSnapshotBuilder::class)->currentRevision($repairOrder);
    $displayTimezone = config('app.display_timezone') ?: config('app.timezone');
@endphp
<div
    class="ark-ro-builder-drawer"
    data-ro-builder-authorization-panel
    x-data="{
        open: @js($openAuthorization),
        filter: 'all',
        close() { this.open = false; },
        visible(disposition) {
            return this.filter === 'all' || this.filter === disposition;
        },
    }"
    x-on:ark-ro-builder-open-authorization.window="open = true"
    x-show="open"
    x-cloak
>
    <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
    <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-authorization-title">
        <div class="ark-ro-builder-drawer__header">
            <div>
                <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                <h2 class="h2 mb-0" id="ro-builder-authorization-title">Authorization review</h2>
                <div class="text-secondary">{{ $vehicleTitle }}</div>
                <div class="small text-secondary mt-1">Version {{ $repairOrder->estimate_version ?: 1 }} · Customer portal</div>
            </div>
            <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close authorization review">Close</button>
        </div>

        <div class="row g-3">
            <div class="col-12 col-lg-7">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Decisions by job</h3>
                        <div class="card-actions small text-secondary">Before tax</div>
                    </div>
                    <div class="card-body pb-2">
                        <div class="d-flex flex-wrap gap-2" data-ro-builder-authorization-filters>
                            <button type="button" class="btn btn-sm" :class="filter === 'all' ? 'btn-primary' : ''" x-on:click="filter = 'all'">All {{ $reviewCounts['all'] }}</button>
                            <button type="button" class="btn btn-sm" :class="filter === 'approved' ? 'btn-primary' : ''" x-on:click="filter = 'approved'">Approved {{ $reviewCounts['approved'] }}</button>
                            <button type="button" class="btn btn-sm" :class="filter === 'deferred' ? 'btn-primary' : ''" x-on:click="filter = 'deferred'">Deferred {{ $reviewCounts['deferred'] }}</button>
                            <button type="button" class="btn btn-sm" :class="filter === 'declined' ? 'btn-primary' : ''" x-on:click="filter = 'declined'">Declined {{ $reviewCounts['declined'] }}</button>
                        </div>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse ($reviewConcerns as $reviewConcern)
                            @php
                                $decision = $reviewConcern->disposition?->value ?? 'draft';
                                $decisionLabel = $reviewConcern->disposition?->decisionLabel() ?? 'Draft';
                            @endphp
                            <a
                                href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $reviewConcern]) }}"
                                class="list-group-item list-group-item-action"
                                data-ro-builder-authorization-job="{{ $reviewConcern->id }}"
                                x-show="visible(@js($decision))"
                            >
                                <div class="d-flex justify-content-between gap-3">
                                    <div>
                                        <div class="fw-semibold">{{ $reviewConcern->summary }}</div>
                                        <div class="small text-secondary">{{ filled($reviewConcern->customer_states) ? $reviewConcern->customer_states : 'Customer concern not recorded' }}</div>
                                        <div class="small text-secondary">{{ $decisionLabel }}</div>
                                    </div>
                                    <div class="ark-money">{{ $totals->format($totals->concernSubtotalCents($reviewConcern->id)) }}</div>
                                </div>
                            </a>
                        @empty
                            <div class="list-group-item text-secondary">No jobs on this estimate.</div>
                        @endforelse
                    </div>
                    <div class="card-footer small text-secondary">Only approved work is released.</div>
                </div>
            </div>
            <div class="col-12 col-lg-5">
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">Portal history</h3>
                    </div>
                    <div class="list-group list-group-flush">
                        @if ($presentationRevision)
                            <div class="list-group-item">
                                <div class="fw-semibold">Estimate presented</div>
                                <div class="small text-secondary">{{ $presentationRevision->presented_at?->timezone($displayTimezone)->format('M j, Y g:i A') ?? 'time not recorded' }}</div>
                            </div>
                        @else
                            <div class="list-group-item small text-secondary">Estimate presented not recorded.</div>
                        @endif
                        @forelse ($approvalEvents as $approvalEvent)
                            <div class="list-group-item">
                                <div class="fw-semibold">{{ \App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::headline($approvalEvent) }}</div>
                                <div class="small text-secondary">
                                    {{ $approvalEvent->approved_by ?: 'Customer' }}
                                    · {{ $approvalEvent->approved_at?->timezone($displayTimezone)->format('M j, Y g:i A') ?? 'time not recorded' }}
                                </div>
                            </div>
                        @empty
                            <div class="list-group-item small text-secondary">No customer approval has been recorded yet.</div>
                            <div class="list-group-item small text-secondary">Customer response not recorded.</div>
                            <div class="list-group-item small text-secondary">View signed record not recorded.</div>
                        @endforelse
                    </div>
                </div>
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between gap-3">
                            <span>Approved subtotal</span>
                            <span class="ark-money" data-ro-builder-approved-subtotal>{{ $totals->format($approvedSubtotalCents) }}</span>
                        </div>
                        <div class="d-flex justify-content-between gap-3 py-1">
                            <span>Tax</span>
                            <span class="ark-money">{{ $totals->format($totals->taxCents()) }}</span>
                        </div>
                        <div class="d-flex justify-content-between gap-3 fw-bold">
                            <span>{{ $allApproved ? 'Authorized total' : 'Estimate total' }}</span>
                            <span class="ark-money">{{ $totals->format($totals->totalCents()) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="ark-ro-builder-drawer__footer">
            <a href="{{ $builderUrl }}" class="btn">Close</a>
            @if ($firstApproved)
                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $firstApproved]) }}" class="btn btn-primary" data-ro-builder-view-approved>View approved work</a>
            @else
                <a href="{{ $builderUrl }}" class="btn btn-primary">View approved work</a>
            @endif
        </div>
    </aside>
</div>
