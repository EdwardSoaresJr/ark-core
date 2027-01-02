@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $estimateCents = $row['estimated_cents'] ?? $recommendation->latestEstimatedAmountCents();
@endphp
<x-operations.app :title="'Deferred follow-up · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Deferred follow-up" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="RO #{{ $repairOrder->repair_order_id }}" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-follow-up>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'recommendation',
            ])
            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-follow-up__back" data-follow-up-back>RO #{{ $repairOrder->repair_order_id }}</a>
            <h2 class="mb-1">Schedule follow-up</h2>
            <p class="text-secondary">{{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</p>
            @if ($vehicleLabel !== '')
                <p class="text-secondary">{{ $vehicleLabel }}</p>
            @endif
            <p>This item stays on file. The approved subtotal does not include work that is not approved. Scheduling a review does not send a message.</p>

            <section class="card mb-3" data-deferred-item>
                <div class="card-header">
                    <h2 class="card-title">{{ $recommendation->title }}</h2>
                    <div class="card-actions"><span class="badge {{ ($recordedStatus ?? '') === 'Deferred' ? 'bg-yellow-lt' : 'bg-secondary-lt' }}" data-follow-up-status>{{ $recordedStatus }}</span></div>
                </div>
                <div class="card-body">
                    @if (filled($recommendation->customer_description))
                        <p class="mb-1">{{ $recommendation->customer_description }}</p>
                    @endif
                    @if ($canSeeFinancials && is_numeric($estimateCents) && (int) $estimateCents > 0)
                        <p class="mb-1">Estimate: {{ $money((int) $estimateCents) }}</p>
                    @endif
                    @if ($recommendation->follow_up_at)
                        <p class="mb-0">Review scheduled {{ $recommendation->follow_up_at->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</p>
                    @else
                        <p class="mb-0">No follow-up is scheduled.</p>
                    @endif
                </div>
            </section>

            @if ($canSeeFinancials)
            <section class="card mb-3">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Approved subtotal stays</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between" data-approved-subtotal-detail>
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                </div>
            </section>
            @endif

            @if ($canEdit)
                <form method="post" action="{{ route('operations.repair-orders.recommendations.follow-up', [$repairOrder, $recommendation]) }}" class="card mb-3" data-follow-up-schedule>
                    @csrf
                    <div class="card-body">
                        <input type="hidden" name="action" value="schedule">
                        <div class="btn-list mb-3" data-follow-up-days>
                            <button type="button" class="btn" data-follow-up-offset="7">7 days</button>
                            <button type="button" class="btn" data-follow-up-offset="14">14 days</button>
                            <button type="button" class="btn" data-follow-up-offset="30">30 days</button>
                        </div>
                        <label class="form-label" for="follow-up-at">Schedule draft review</label>
                        <input id="follow-up-at" type="datetime-local" name="follow_up_at" class="form-control mb-2" required>
                        <button type="submit" class="btn btn-primary">Schedule draft review</button>
                    </div>
                </form>
            @endif

            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn">Skip follow-up</a>
            <p class="text-secondary mt-3">Continue only with work that is already authorized. No automatic delivery.</p>
            @if ($canEdit)
                <script>
                    document.querySelectorAll('[data-follow-up-offset]').forEach((button) => {
                        button.addEventListener('click', () => {
                            const input = document.getElementById('follow-up-at');
                            if (!input) return;
                            const when = new Date();
                            when.setDate(when.getDate() + Number(button.getAttribute('data-follow-up-offset')));
                            when.setMinutes(when.getMinutes() - when.getTimezoneOffset());
                            input.value = when.toISOString().slice(0, 16);
                        });
                    });
                </script>
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
