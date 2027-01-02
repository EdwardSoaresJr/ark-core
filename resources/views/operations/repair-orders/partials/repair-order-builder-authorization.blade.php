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
    class="ark-ro-builder-drawer ark-ro-builder-drawer--roomy"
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
                <div class="ark-ro-builder-drawer__context">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                <h2 class="h2 mb-0" id="ro-builder-authorization-title">Authorization review</h2>
                <div class="ark-ro-builder-drawer__subject">{{ $vehicleTitle }}</div>
                <x-tabler.badge tone="info" icon="file-text" class="mt-2">Version {{ $repairOrder->estimate_version ?: 1 }} · Customer portal</x-tabler.badge>
            </div>
            <button type="button" class="btn btn-icon" x-on:click="close()" aria-label="Close authorization review" title="Close"><x-tabler.icon name="x" /></button>
        </div>

        <div class="row g-4">
            <div class="col-12 col-lg-7">
                <x-tabler.panel title="Decisions by job" icon="list-check" :level="3">
                    <x-slot:aside><span class="ark-row__detail">Before tax</span></x-slot:aside>
                    <div class="ark-panel__body ark-filters" data-ro-builder-authorization-filters role="group" aria-label="Filter decisions">
                        @foreach (['all' => ['All', null, null], 'approved' => ['Approved', 'success', 'circle-check'], 'deferred' => ['Deferred', 'warning', 'calendar-time'], 'declined' => ['Declined', 'danger', 'circle-x']] as $filterKey => [$filterLabel, $filterTone, $filterIcon])
                            <button type="button" @class(['btn', "ark-tone--{$filterTone}" => $filterTone]) :class="filter === '{{ $filterKey }}' ? 'btn-primary' : ''" :aria-pressed="(filter === '{{ $filterKey }}').toString()" x-on:click="filter = '{{ $filterKey }}'">@if ($filterIcon)<x-tabler.icon :name="$filterIcon" />@endif{{ $filterLabel }} {{ $reviewCounts[$filterKey] }}</button>
                        @endforeach
                    </div>
                    <div class="ark-panel__list">
                        @forelse ($reviewConcerns as $reviewConcern)
                            @php
                                $reviewDisposition = $reviewConcern->disposition ?? \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Draft;
                            @endphp
                            <x-tabler.row
                                :href="route('operations.repair-orders.jobs.show', [$repairOrder, $reviewConcern])"
                                :title="$reviewConcern->summary"
                                :detail="filled($reviewConcern->customer_states) ? $reviewConcern->customer_states : 'Customer concern not recorded'"
                                :value="$totals->format($totals->concernSubtotalCents($reviewConcern->id))"
                                data-ro-builder-authorization-job="{{ $reviewConcern->id }}"
                                x-show="visible('{{ $reviewDisposition->value }}')"
                            >
                                <x-slot:end><x-tabler.badge :tone="$reviewDisposition->tone()" :icon="$reviewDisposition->tablerIcon()">{{ $reviewDisposition->decisionLabel() }}</x-tabler.badge></x-slot:end>
                            </x-tabler.row>
                        @empty
                            <div class="ark-panel__empty">No jobs on this estimate.</div>
                        @endforelse
                    </div>
                    <div class="ark-panel__foot">Only approved work is released.</div>
                </x-tabler.panel>
            </div>
            <div class="col-12 col-lg-5 ark-panels">
                <x-tabler.panel title="Portal history" icon="clock" :level="3">
                    <div class="ark-lines ark-lines--flush">
                        @if ($presentationRevision)
                            <div><div><strong>Estimate presented</strong><small>{{ $presentationRevision->presented_at?->timezone($displayTimezone)->format('M j, Y g:i A') ?? 'time not recorded' }}</small></div></div>
                        @else
                            <div class="ark-row__detail">Estimate presented not recorded.</div>
                        @endif
                        @forelse ($approvalEvents as $approvalEvent)
                            <div><div>
                                <strong>{{ \App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::headline($approvalEvent) }}</strong>
                                <small>{{ $approvalEvent->approved_by ?: 'Customer' }} · {{ $approvalEvent->approved_at?->timezone($displayTimezone)->format('M j, Y g:i A') ?? 'time not recorded' }}</small>
                            </div></div>
                        @empty
                            <div class="ark-row__detail">No customer approval has been recorded yet.</div>
                            <div class="ark-row__detail">Customer response not recorded.</div>
                            <div class="ark-row__detail">View signed record not recorded.</div>
                        @endforelse
                    </div>
                </x-tabler.panel>
                <x-tabler.panel aria-label="Totals">
                    <div class="ark-lines ark-lines--flush">
                        <div>
                            <strong>Approved subtotal</strong>
                            <span class="ark-amount ark-money" data-ro-builder-approved-subtotal>{{ $totals->format($approvedSubtotalCents) }}</span>
                        </div>
                        <div>
                            <span>Tax</span>
                            <span class="ark-amount ark-money">{{ $totals->format($totals->taxCents()) }}</span>
                        </div>
                    </div>
                    <x-slot:total>
                        <span>{{ $allApproved ? 'Authorized total' : 'Estimate total' }}</span>
                        <span class="ark-money">{{ $totals->format($totals->totalCents()) }}</span>
                    </x-slot:total>
                </x-tabler.panel>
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
