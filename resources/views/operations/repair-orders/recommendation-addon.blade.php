@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $proposedCents = $proposedConcern ? $totals->concernSubtotalCents($proposedConcern->id) : 0;
@endphp
<x-operations.app :title="'Estimate add-on · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Estimate add-on" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.recommendations.finding-review', [$repairOrder, $recommendation])" icon="arrow-left" label="Finding review" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-addon>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p>Proposed work stays separate from approved work until the customer decides.</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">{{ $recommendation->title }}</h2>
                </div>
                <div class="list-group list-group-flush">
                    @if ($proposedConcern)
                        @foreach ($proposedConcern->lines as $line)
                            <div class="list-group-item d-flex justify-content-between gap-3">
                                <span>{{ $line->description }}</span>
                                <span>{{ $money((int) $line->total_cents) }}</span>
                            </div>
                        @endforeach
                        <div class="list-group-item d-flex justify-content-between fw-bold">
                            <span>Proposed line</span>
                            <span>{{ $money($proposedCents) }}</span>
                        </div>
                    @else
                        <div class="list-group-item text-secondary">This recommendation is not on the estimate yet.</div>
                    @endif
                </div>
            </section>

            <section class="card mb-3">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Approved subtotal</span>
                        <span data-addon-approved>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Proposed subtotal</span>
                        <span data-addon-proposed>{{ $money($proposedCents) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Estimate tax</span>
                        <span>{{ $money($totals->taxCents()) }}</span>
                    </div>
                </div>
            </section>

            <div class="btn-list">
                @if ($canEdit && ! $row['on_current_estimate'])
                    <form method="post" action="{{ route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $recommendation]) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="flow">
                        @if ($concern)
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                        @endif
                        <button type="submit" class="btn btn-primary">Add to estimate</button>
                    </form>
                @endif
                @if ($proposedConcern)
                    <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $proposedConcern, 'edit' => 1]) }}" class="btn">Edit parts and labor</a>
                @endif
                <a href="{{ route('operations.repair-orders.customer-preview', $repairOrder) }}" class="btn">Customer preview</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
