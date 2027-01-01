@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $mileage = $repairOrder->resolvedMileageIn();
    $proposedCents = $proposed->sum(fn ($proposedConcern) => $totals->concernSubtotalCents($proposedConcern->id));
    $editUrl = route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']);
@endphp
<x-operations.app :title="'Customer preview · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Customer preview" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$editUrl" icon="arrow-left" label="Return to edit" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-customer-preview>
            <a href="{{ $editUrl }}" class="ark-ro-preview__back" data-preview-back>Return to edit</a>
            <h2 class="ark-ro-preview__title">Customer preview</h2>
            <p class="mb-1"><span class="badge bg-azure-lt">Preview</span></p>
            <p class="text-secondary">{{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</p>
            <p class="text-secondary">Private notes, cost, and margin stay off this screen. Returning to edit does not send the estimate.</p>

            <section class="card mb-2" data-preview-vehicle>
                <div class="card-body d-flex justify-content-between gap-3">
                    <span>{{ $vehicleLabel !== '' ? $vehicleLabel : 'Vehicle not recorded' }}</span>
                    <span>{{ $mileage ? number_format($mileage).' mi' : 'Mileage not recorded' }}</span>
                </div>
            </section>

            <section class="card mb-2">
                <div class="card-header">
                    <h2 class="card-title">Existing approvals</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($approved as $approvedConcern)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $approvedConcern->summary }}</span>
                            <span>{{ $money($totals->concernSubtotalCents($approvedConcern->id)) }}</span>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No approved work yet.</div>
                    @endforelse
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                </div>
            </section>

            <section class="card mb-2" data-preview-proposed>
                <div class="card-header">
                    <h2 class="card-title">Proposed work</h2>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($proposed as $proposedConcern)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <span class="fw-medium">{{ $proposedConcern->summary }}</span>
                                <span>{{ $money($totals->concernSubtotalCents($proposedConcern->id)) }}</span>
                            </div>
                            @if (filled($proposedConcern->customer_states))
                                <div class="small text-secondary">{{ $proposedConcern->customer_states }}</div>
                            @endif
                            @foreach ($proposedConcern->lines as $line)
                                <div class="d-flex justify-content-between gap-3 small mt-1">
                                    <span>{{ $line->description }}</span>
                                    <span>{{ $money((int) $line->total_cents) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No proposed work on this estimate.</div>
                    @endforelse
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Estimated tax</span>
                        <span>{{ $money($totals->taxCents()) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Additional total</span>
                        <span>{{ $money($proposedCents) }}</span>
                    </div>
                    <div class="list-group-item text-secondary">Your approved work stays unchanged.</div>
                </div>
            </section>

            <div class="btn-list">
                <a href="{{ $editUrl }}" class="btn">Edit</a>
                <a href="{{ $editUrl }}" class="btn">Return to edit</a>
                @if ($hasLines)
                    <a href="{{ route('operations.repair-orders.portal-preview', $repairOrder) }}" class="btn">Open customer view</a>
                @endif
                <a href="{{ $editUrl }}#send" class="btn btn-primary">Continue to send</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
