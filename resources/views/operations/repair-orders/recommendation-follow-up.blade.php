@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Deferred follow-up · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Deferred follow-up" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="RO #{{ $repairOrder->repair_order_id }}" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-follow-up>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p>The deferred item stays on file. The approved subtotal does not include deferred work. Scheduling a review does not send a message.</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">{{ $recommendation->title }}</h2>
                </div>
                <div class="card-body">
                    <p class="mb-1">{{ $row['last_decision'] ?? 'Deferred' }}</p>
                    @if ($recommendation->follow_up_at)
                        <p class="mb-0">Review scheduled {{ $recommendation->follow_up_at->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</p>
                    @else
                        <p class="mb-0">No follow-up is scheduled.</p>
                    @endif
                </div>
            </section>

            <section class="card mb-3">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                </div>
            </section>

            @if ($canEdit)
                <form method="post" action="{{ route('operations.repair-orders.recommendations.follow-up', [$repairOrder, $recommendation]) }}" class="card mb-3">
                    @csrf
                    <div class="card-body">
                        <input type="hidden" name="action" value="schedule">
                        <label class="form-label" for="follow-up-at">Schedule draft review</label>
                        <input id="follow-up-at" type="datetime-local" name="follow_up_at" class="form-control mb-2" required>
                        <button type="submit" class="btn btn-primary">Schedule review</button>
                    </div>
                </form>
            @endif

            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn">Skip for now</a>
            <p class="text-secondary mt-3">Continue only with work that is already authorized. No automatic delivery.</p>
        </div>
    </x-tabler.page>
</x-operations.app>
