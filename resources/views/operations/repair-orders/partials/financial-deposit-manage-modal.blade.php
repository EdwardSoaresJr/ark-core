<template id="deposit-manage-template-{{ $repairOrder->repair_order_id }}">
    <div
        class="card shadow-lg position-relative"
        style="width: min(96vw, 52rem); max-height: min(90vh, 46rem)"
        role="dialog"
        aria-modal="true"
        aria-labelledby="deposit-manage-title-{{ $repairOrder->repair_order_id }}"
        data-deposit-manage-dialog
        data-deposit-breakdown-dialog
        data-repair-order-id="{{ $repairOrder->repair_order_id }}"
    >
        <div class="card-header align-items-start">
            <div style="min-width: 0">
                <h2 id="deposit-manage-title-{{ $repairOrder->repair_order_id }}" class="card-title">Manage deposit</h2>
                <p class="small text-secondary mb-0 mt-1">Review the suggested deposit, adjust this repair order, and request or waive the deposit.</p>
            </div>
            <button type="button" class="btn-close ms-auto" aria-label="Close" data-ops-deposit-breakdown-close data-ops-deposit-manage-close></button>
        </div>
        <div class="card-body overflow-auto" style="min-height: 0">
            @include('operations.repair-orders.partials.financial-deposit-manage-editor', [
                'repairOrder' => $repairOrder,
                'financial' => $financial,
            ])
        </div>
    </div>
</template>
