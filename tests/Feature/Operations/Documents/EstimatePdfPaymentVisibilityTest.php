<?php

use App\Ark\Operations\Documents\EstimateDocumentPdfSnapshot;
use App\Ark\Operations\Documents\InvoicePdfFinancialSnapshot;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;

test('estimate pdf omits financial block when no payments exist', function () {
    $repairOrder = financialCloseoutRepairOrder();
    $estimate = $repairOrder->fresh()->estimateDocuments()->latest('id')->first()
        ?? app(\App\Ark\Operations\Documents\EstimateDocumentService::class)->resolveForRepairOrder($repairOrder, null);

    $snapshot = app(InvoicePdfFinancialSnapshot::class)->append($estimate->fresh(), $estimate->snapshot_json ?? []);

    expect($snapshot)->not->toHaveKey('financial');
});

test('estimate pdf shows deposits remaining balance and payment history after a deposit', function () {
    $repairOrder = financialCloseoutRepairOrder();
    $estimate = $repairOrder->fresh()->estimateDocuments()->latest('id')->first()
        ?? app(\App\Ark\Operations\Documents\EstimateDocumentService::class)->resolveForRepairOrder($repairOrder, null);

    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder->fresh(),
        2500,
        PaymentMethod::Card,
        reference: 'deposit:test',
    );

    $snapshot = app(InvoicePdfFinancialSnapshot::class)->append($estimate->fresh(), $estimate->snapshot_json ?? []);

    expect($snapshot['financial']['deposits_applied'])->toBe('$25.00')
        ->and($snapshot['financial']['deposits_applied_cents'])->toBe(2500)
        ->and($snapshot['financial']['entries'])->not->toBeEmpty()
        ->and($snapshot['financial']['estimate_remaining'])->toBeTrue();

    $html = view('operations.documents.partials._document-footer', [
        'variant' => 'pdf',
        'snapshot' => array_merge($snapshot, [
            'document_footer' => app(\App\Ark\Operations\Documents\DocumentFooterPresenter::class)->present($snapshot),
        ]),
    ])->render();

    expect($html)
        ->toContain('Deposits')
        ->toContain('$25.00')
        ->toContain('Estimated remaining')
        ->toContain('Payments');
});

test('invoice pdf still shows payments after deposit carries forward', function () {
    $repairOrder = financialCloseoutRepairOrder();
    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder->fresh(),
        2500,
        PaymentMethod::Card,
        reference: 'deposit:carry',
    );

    issueFinalInvoiceFor($repairOrder->fresh());
    $invoice = app(\App\Ark\Operations\Financial\BalanceDueCalculator::class)->issuedInvoice($repairOrder->fresh());

    app(RecordLedgerEntryAction::class)->recordPayment(
        $repairOrder->fresh(),
        5000,
        PaymentMethod::Card,
    );

    $snapshot = app(InvoicePdfFinancialSnapshot::class)->append($invoice->fresh(), $invoice->snapshot_json ?? []);

    expect($snapshot['financial']['payments_applied'])->toBe('$50.00')
        ->and($snapshot['financial']['entries'])->not->toBeEmpty();

    $html = view('operations.documents.partials._document-footer', [
        'variant' => 'pdf',
        'snapshot' => array_merge($snapshot, [
            'document_footer' => app(\App\Ark\Operations\Documents\DocumentFooterPresenter::class)->present($snapshot),
        ]),
    ])->render();

    expect($html)
        ->toContain('Payments')
        ->toContain('Balance due')
        ->not->toContain('Estimated remaining');
});
