@php
    $canSeeProfit = \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user());
    $billingClass = $repairOrder->customer?->customer_type ?: 'Retail';
    $customerName = trim(($repairOrder->customer?->first_name ?? '').' '.($repairOrder->customer?->last_name ?? ''));
@endphp
@if ($canSeeProfit)
    <div class="card" data-ro-builder-summary>
        <div class="card-body d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm flex-fill" data-ro-builder-pricing onclick="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'pricing' } }))">Pricing &amp; discounts</button>
            <button type="button" class="btn btn-sm flex-fill" data-ro-builder-profit onclick="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'profit' } }))">View profitability</button>
        </div>
    </div>
@endif

<div class="card" data-ro-builder-payers>
    <div class="card-header">
        <h3 class="card-title">Payers</h3>
        <div class="card-actions">
            <button type="button" class="btn btn-sm" data-ro-builder-manage-payers onclick="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'payers' } }))">Manage payers</button>
        </div>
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
</div>
