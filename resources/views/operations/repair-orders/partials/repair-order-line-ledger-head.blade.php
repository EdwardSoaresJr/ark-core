@php
    $ledgerHeadLabel = $ledgerHeadLabel ?? '';
    $canSeeLineFinancials = \App\Ark\Operations\RepairOrders\RepairOrderLineItemPresentation::canSeeLineFinancials(auth()->user());
@endphp

<div @class(['list-group-item', 'ark-line-grid', 'ark-line-grid--financial' => $canSeeLineFinancials, 'd-none', 'd-md-grid', 'py-2', 'subheader', 'text-nowrap'])>
    <span>{{ $ledgerHeadLabel }}</span>
    <span class="text-end">Qty/Hrs</span>
    @if ($canSeeLineFinancials)
        <span class="text-end">Unit cost</span>
    @endif
    <span class="text-end">Rate/price</span>
    @if ($canSeeLineFinancials)
        <span class="text-end">GP</span>
        <span class="text-end">Margin</span>
    @endif
    <span class="text-end">Subtotal</span>
    <span class="text-end">Fees</span>
    <span class="text-end">Tax</span>
    <span class="text-end">Total</span>
</div>
