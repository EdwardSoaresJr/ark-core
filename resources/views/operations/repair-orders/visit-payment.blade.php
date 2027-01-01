@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
@endphp
<x-operations.app :title="'Collect payment · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Collect payment" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.verification', $repairOrder)" icon="arrow-left" label="Mobile service visit" />
        </x-slot:actions>
        <div class="ark-ro-flow" data-visit-payment>
            <p class="text-secondary">{{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</p>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">Invoice</h2></div>
                <div class="list-group list-group-flush">
                    @foreach ($repairOrder->concerns->sortBy('position') as $concern)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $concern->summary }}</span>
                            @if ($canSeeFinancials)
                                <span>{{ $money($totals->concernSubtotalCents($concern->id)) }}</span>
                            @endif
                        </div>
                    @endforeach
                    @if ($canSeeFinancials)
                        <div class="list-group-item d-flex justify-content-between fw-bold">
                            <span>Balance due</span>
                            <span>{{ $money($balance->balanceDueCents) }}</span>
                        </div>
                    @endif
                </div>
            </section>
            <p>Records a payment already taken. No new charge.</p>
            @if ($canRecordPayment && ! $balance->hasIssuedInvoice)
                <form method="post" action="{{ route('operations.repair-orders.invoice.store', $repairOrder) }}" class="mb-3">
                    @csrf
                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                    <button type="submit" class="btn">Issue invoice</button>
                </form>
            @endif
            @if ($canRecordPayment && $balance->hasIssuedInvoice && $balance->balanceDueCents > 0)
                <form method="post" action="{{ route('operations.repair-orders.payment.update', $repairOrder) }}" class="card mb-3">
                    @csrf
                    @method('PATCH')
                    <div class="card-body">
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <input type="hidden" name="{{ \App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD }}" value="{{ $financialIntent }}">
                        <input type="hidden" name="return_to" value="visit">
                        <div class="mb-2">Payment method</div>
                        @foreach ($methods as $method)
                            <label class="form-check">
                                <input class="form-check-input" type="radio" name="payment_method" value="{{ $method['key'] }}" @checked($loop->first)>
                                <span class="form-check-label">{{ $method['label'] }}</span>
                            </label>
                        @endforeach
                        <label class="form-label mt-2" for="visit-payment-amount">Amount</label>
                        <input id="visit-payment-amount" name="amount" class="form-control mb-2" inputmode="decimal" value="{{ number_format($balance->balanceDueCents / 100, 2, '.', '') }}" required>
                        <label class="form-label" for="visit-payment-reference">Terminal reference</label>
                        <input id="visit-payment-reference" name="reference" class="form-control mb-2" maxlength="255">
                        <button type="submit" class="btn btn-primary">Record {{ $canSeeFinancials ? $money($balance->balanceDueCents).' ' : '' }}payment</button>
                    </div>
                </form>
            @elseif ($balance->hasIssuedInvoice && $balance->balanceDueCents <= 0)
                <p>No balance is due.</p>
            @endif
            <a href="{{ route('operations.repair-orders.visit.complete', $repairOrder) }}" class="btn">Visit complete</a>
        </div>
    </x-tabler.page>
</x-operations.app>
