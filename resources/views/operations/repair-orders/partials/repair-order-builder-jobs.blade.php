@php
    $builderConcerns = $repairOrder->concerns;
    $builderJobCount = $builderConcerns->count();
@endphp
<div class="ark-ro-builder-jobs" data-ro-builder-jobs>
    <div class="ark-ro-builder-jobs__bar">
        <h2 class="ark-ro-builder-jobs__title">Jobs <span data-ro-builder-job-count>{{ $builderJobCount }}</span></h2>
        @unless ($isTerminal)
            <div class="ark-ro-builder-jobs__actions">
                <button
                    type="button"
                    class="btn btn-sm"
                    data-ro-builder-canned
                    data-workspace-modal-trigger="saved-work"
                    @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'saved-work', invokeEl: $event.currentTarget } }))"
                >Canned jobs</button>
                <button
                    type="button"
                    class="btn btn-sm btn-primary"
                    data-ro-builder-add-job
                    data-workspace-modal-trigger="add-work"
                    @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'add-work', invokeEl: $event.currentTarget } }))"
                >Add job</button>
            </div>
        @endunless
    </div>

    <div class="list-group list-group-flush" data-ro-builder-job-list>
        @forelse ($builderConcerns as $builderConcern)
            @php
                $builderDisposition = $builderConcern->disposition;
                $builderBadge = $builderDisposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Draft
                    ? 'Requested'
                    : $builderDisposition->label();
                $builderTone = match ($builderDisposition) {
                    \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved => 'bg-teal-lt',
                    \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Recommended => 'bg-yellow-lt',
                    \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Deferred,
                    \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Declined => 'bg-secondary-lt',
                    default => 'bg-azure-lt',
                };
            @endphp
            <a href="#concern-{{ $builderConcern->id }}" class="list-group-item list-group-item-action" data-ro-builder-job="{{ $builderConcern->id }}">
                <div class="d-flex justify-content-between gap-3">
                    <div>
                        <div class="fw-semibold">{{ $builderConcern->summary }}</div>
                        <span class="badge {{ $builderTone }}">{{ $builderBadge }}</span>
                    </div>
                    <div class="text-nowrap fw-semibold ark-money">{{ $totals->format($totals->concernSubtotalCents($builderConcern->id)) }}</div>
                </div>
            </a>
        @empty
            <div class="list-group-item text-secondary">No jobs on this estimate.</div>
        @endforelse
    </div>
</div>
