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
                    @click="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'add' } }))"
                >Canned jobs</button>
                <button
                    type="button"
                    class="btn btn-sm btn-primary"
                    data-ro-builder-add-job
                    data-workspace-modal-trigger="add-work"
                    @click="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'add' } }))"
                >Add job</button>
            </div>
        @endunless
    </div>

    <div class="ark-ro-builder-job-list" data-ro-builder-job-list>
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
                $builderJobUrl = route('operations.repair-orders.jobs.show', [$repairOrder, $builderConcern]);
                $builderLines = $builderConcern->lines;
            @endphp
            <article class="ark-ro-builder-job" data-ro-builder-job="{{ $builderConcern->id }}">
                <div class="ark-ro-builder-job__head">
                    <div>
                        <div class="fw-semibold">{{ $builderConcern->summary }}</div>
                        <span class="badge {{ $builderTone }}">{{ $builderBadge }}</span>
                    </div>
                    <div class="text-nowrap fw-semibold ark-money">{{ $totals->format($totals->concernSubtotalCents($builderConcern->id)) }}</div>
                </div>
                @php
                    $builderConcernText = trim((string) ($builderConcern->customer_states ?: $repairOrder->visit_reason));
                @endphp
                <div class="ark-ro-builder-job__concern">
                    <div class="small text-secondary">Customer concern</div>
                    <div>{{ $builderConcernText !== '' ? $builderConcernText : 'Not recorded yet.' }}</div>
                </div>
                @if ($builderLines->isNotEmpty())
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 ark-ro-builder-job__lines">
                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th>Qty / hrs</th>
                                    <th>Rate</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($builderLines as $builderLine)
                                    @php
                                        $builderQty = (float) ($builderLine->quantity ?? 0);
                                        $builderRate = (int) ($builderLine->unit_price_cents ?? 0);
                                        $builderLineTotal = (int) round($builderQty * $builderRate);
                                        $builderDescription = filled($builderLine->customer_description)
                                            ? $builderLine->customer_description
                                            : $builderLine->description;
                                    @endphp
                                    <tr>
                                        <td>{{ $builderDescription }}</td>
                                        <td>{{ rtrim(rtrim(number_format($builderQty, 2, '.', ''), '0'), '.') }}</td>
                                        <td class="ark-money">{{ $totals->format($builderRate) }}</td>
                                        <td class="ark-money">{{ $totals->format($builderLineTotal) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <div class="ark-ro-builder-job__actions">
                    <a href="{{ $builderJobUrl }}" class="btn btn-sm">Edit</a>
                    @unless ($isTerminal)
                        <button type="button" class="btn btn-sm" data-ro-builder-edit-labor="{{ $builderConcern->id }}" @click="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'labor', concernId: {{ $builderConcern->id }} } }))">+ Labor</button>
                        <button type="button" class="btn btn-sm" data-ro-builder-select-parts="{{ $builderConcern->id }}" @click="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'parts', concernId: {{ $builderConcern->id }} } }))">+ Part</button>
                        <a href="{{ $builderJobUrl }}" class="btn btn-sm">+ Sublet</a>
                        <a href="{{ $builderJobUrl }}" class="btn btn-sm">+ Note</a>
                    @endunless
                </div>
            </article>
        @empty
            <div class="p-3 text-secondary">No jobs on this estimate.</div>
        @endforelse
    </div>
</div>
