@php
    $canSeeProfit = \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user());
    $billingClass = $repairOrder->customer?->customer_type ?: 'Retail';
    $customerName = trim(($repairOrder->customer?->first_name ?? '').' '.($repairOrder->customer?->last_name ?? ''));
    $firstConcern = $repairOrder->concerns->sortBy('position')->first();
    $pricingUrl = $firstConcern
        ? route('operations.repair-orders.jobs.show', [$repairOrder, $firstConcern])
        : route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']);
@endphp
<div class="card" data-ro-builder-summary>
    <div class="card-header">
        <h3 class="card-title">Estimate summary</h3>
    </div>
    <dl class="card-body mb-0">
        <div class="d-flex justify-content-between gap-3 py-1">
            <dt class="fw-normal text-secondary">Labor</dt>
            <dd class="mb-0 fw-semibold ark-money" data-ro-builder-labor>{{ $totals->format($totals->laborCents()) }}</dd>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <dt class="fw-normal text-secondary">Parts</dt>
            <dd class="mb-0 fw-semibold ark-money" data-ro-builder-parts>{{ $totals->format($totals->partsCents()) }}</dd>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <dt class="fw-normal text-secondary">Subtotal</dt>
            <dd class="mb-0 fw-semibold ark-money" data-ro-builder-subtotal>{{ $totals->format($totals->subtotalBeforeTaxCents()) }}</dd>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <dt class="fw-normal text-secondary">Tax</dt>
            <dd class="mb-0 fw-semibold ark-money" data-ro-builder-tax>{{ $totals->format($totals->taxCents()) }}</dd>
        </div>
        <div class="d-flex justify-content-between gap-3 border-top pt-2 mt-1">
            <dt class="h3 mb-0">Total</dt>
            <dd class="h3 mb-0 ark-money" data-ro-builder-total>{{ $totals->format($totals->totalCents()) }}</dd>
        </div>
    </dl>
    <div class="card-footer d-flex flex-column gap-2">
        @if ($canSeeProfit)
            <button type="button" class="btn btn-sm" data-ro-builder-pricing onclick="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'pricing' } }))">Pricing &amp; discounts</button>
            <button type="button" class="btn btn-sm" data-ro-builder-profit onclick="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'profit' } }))">View profitability</button>
        @endif
    </div>
</div>

<div class="card" data-ro-builder-payers>
    <div class="card-header">
        <h3 class="card-title">Payers</h3>
    </div>
    <div class="card-body">
        <div class="d-flex justify-content-between gap-3">
            <div>
                <div class="fw-semibold">{{ filled($customerName) ? $customerName : 'Customer' }}</div>
                <div class="small text-secondary">{{ $billingClass }}</div>
            </div>
            <div class="fw-semibold">100%</div>
        </div>
        <p class="small text-secondary mt-2 mb-0">Coverage, responsibility, and payments stay on the existing repair order. Saving a payer does not approve work or post a payment.</p>
    </div>
    <div class="card-footer">
        <button type="button" class="btn btn-sm" data-ro-builder-manage-payers onclick="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'payers' } }))">Manage payers</button>
    </div>
</div>
