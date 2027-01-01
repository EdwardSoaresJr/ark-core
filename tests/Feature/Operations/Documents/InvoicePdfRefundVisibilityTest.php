<?php

use App\Ark\Operations\Documents\InvoicePdfFinancialSnapshot;
use App\Ark\Operations\Documents\NativePhpPdfRenderer;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;

test('invoice summary shows a refund so the displayed lines reach the balance due', function () {
    $repairOrder = financialCloseoutRepairOrder();

    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder->fresh(),
        2500,
        PaymentMethod::Card,
        reference: 'deposit:refund-display',
    );

    issueFinalInvoiceFor($repairOrder->fresh());
    $invoice = app(BalanceDueCalculator::class)->issuedInvoice($repairOrder->fresh());

    app(RecordLedgerEntryAction::class)->recordPayment(
        $repairOrder->fresh(),
        5500,
        PaymentMethod::Card,
    );
    app(RecordLedgerEntryAction::class)->recordRefund($repairOrder->fresh(), 1000);

    $balance = app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh());
    $snapshot = app(InvoicePdfFinancialSnapshot::class)->append($invoice->fresh(), $invoice->snapshot_json ?? []);

    expect($balance->balanceDueCents)->toBe(8000)
        ->and($snapshot['financial']['refunds_applied'])->toBe('$10.00')
        ->and($snapshot['financial']['refunds_applied_cents'])->toBe(1000)
        ->and($snapshot['financial']['balance_due_cents'])->toBe(8000)
        ->and($snapshot['financial']['balance_due'])->toBe('$80.00');

    $footer = view('operations.documents.partials._document-footer', [
        'variant' => 'pdf',
        'snapshot' => array_merge($snapshot, [
            'document_footer' => app(\App\Ark\Operations\Documents\DocumentFooterPresenter::class)->present($snapshot),
        ]),
    ])->render();

    $native = view(NativePhpPdfRenderer::VIEW, [
        'document' => $invoice->fresh(),
        'snapshot' => $snapshot,
    ])->render();

    expect($footer)
        ->toContain('Refunds')
        ->toContain('+$10.00')
        ->toContain('Balance due')
        ->toContain('$80.00')
        ->and($native)
        ->toContain('Refunds applied')
        ->toContain('$10.00')
        ->toContain('$80.00');
});
