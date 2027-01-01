@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $invoiceJobs = $repairOrder->concerns
        ->filter(fn ($concern) => $concern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved)
        ->sortBy('position');
    if ($invoiceJobs->isEmpty()) {
        $invoiceJobs = $repairOrder->concerns->sortBy('position');
    }
    $openJobs = $repairOrder->concerns
        ->reject(fn ($concern) => $invoiceJobs->contains('id', $concern->id))
        ->sortBy('position');
    $appointment = $repairOrder->appointments->first();
    $backLabel = ($appointment?->service_location_type?->isOnSite() ?? false)
        ? 'Mobile service visit'
        : 'RO #'.$repairOrder->repair_order_id;
@endphp
<x-operations.app :title="'Collect payment · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Collect payment" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.verification', $repairOrder)" icon="arrow-left" :label="$backLabel" />
        </x-slot:actions>
        <div class="ark-ro-flow" data-visit-payment>
            <a href="{{ route('operations.repair-orders.verification', $repairOrder) }}" class="ark-visit-payment__back">{{ $backLabel }}</a>
            <section class="card mb-3">
                <div class="card-body">
                    <div class="fw-semibold">{{ $repairOrder->customer?->name }} · RO #{{ $repairOrder->repair_order_id }}</div>
                    @if ($vehicleLabel !== '')
                        <div class="text-secondary">{{ $vehicleLabel }}</div>
                    @endif
                </div>
            </section>
            <div class="ark-visit__steps mb-3" aria-label="Service visit steps">
                <span>
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="car" /></span>
                    Travel
                </span>
                <span>
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="pin" /></span>
                    Arrival
                </span>
                <span>
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="list-check" /></span>
                    Check-in
                </span>
                <span class="is-current">
                    <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="tool" /></span>
                    Service
                </span>
            </div>
            <section class="card mb-3">
                <div class="card-header"><h2 class="card-title">Invoice</h2></div>
                <div class="list-group list-group-flush">
                    @foreach ($invoiceJobs as $concern)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $concern->summary }}</span>
                            @if ($canSeeFinancials)
                                <span>{{ $money($totals->concernSubtotalCents($concern->id)) }}</span>
                            @endif
                        </div>
                    @endforeach
                    @foreach ($openJobs as $concern)
                        <div class="list-group-item d-flex justify-content-between gap-3">
                            <span>{{ $concern->summary }} · {{ $concern->disposition?->label() ?? 'Draft' }} · not invoiced</span>
                            @if ($canSeeFinancials)
                                <span>{{ $money($totals->concernSubtotalCents($concern->id)) }}</span>
                            @endif
                        </div>
                    @endforeach
                    @if ($canSeeFinancials)
                        <div class="list-group-item d-flex justify-content-between fw-bold">
                            <span>Total</span>
                            <span>{{ $money($approvedTotals->totalCents()) }}</span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between fw-bold">
                            <span>Balance due</span>
                            <span>{{ $money($balance->balanceDueCents) }}</span>
                        </div>
                    @endif
                    @unless ($balance->hasIssuedInvoice)
                        <div class="list-group-item text-secondary">Invoice not issued</div>
                    @endunless
                </div>
            </section>
            @if ($canRecordPayment && $balance->hasIssuedInvoice && $balance->balanceDueCents > 0)
                <form method="post" action="{{ route('operations.repair-orders.payment.update', $repairOrder) }}" class="card mb-3" data-visit-payment-form>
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
                        <p>Records a payment already taken. No new charge.</p>
                        <div class="ark-visit-payment__actions" data-visit-payment-actions>
                            <button type="submit" class="btn btn-primary">Record {{ $canSeeFinancials ? $money($balance->balanceDueCents).' ' : '' }}payment</button>
                            <a href="{{ route('operations.repair-orders.visit.complete', $repairOrder) }}" class="btn">Visit complete</a>
                        </div>
                    </div>
                </form>
            @else
                <section class="card mb-3">
                    <div class="card-header"><h2 class="card-title">Payment method</h2></div>
                    <div class="card-body">
                        <p class="text-secondary mb-1">Payment method not recorded</p>
                        <p class="text-secondary mb-0">Terminal reference not recorded</p>
                    </div>
                </section>
                <p>Records a payment already taken. No new charge.</p>
                <div class="ark-visit-payment__actions" data-visit-payment-actions>
                    @if ($canRecordPayment && ! $balance->hasIssuedInvoice)
                        <form method="post" action="{{ route('operations.repair-orders.invoice.store', $repairOrder) }}">
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <button type="submit" class="btn btn-primary">Issue invoice</button>
                        </form>
                    @elseif ($balance->hasIssuedInvoice && $balance->balanceDueCents <= 0)
                        <p>No balance is due.</p>
                    @endif
                    <a href="{{ route('operations.repair-orders.visit.complete', $repairOrder) }}" class="btn">Visit complete</a>
                </div>
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
