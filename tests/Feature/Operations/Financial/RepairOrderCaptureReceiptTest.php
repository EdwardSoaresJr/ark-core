<?php

use App\Ark\Operations\Financial\CustomerPaymentReceipt;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordRepairOrderCustomerPaymentReceiptAction;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use Illuminate\Support\Str;

beforeEach(function () {
    enableHostedPlatformPayments();
});

test('repair order invoice capture creates one customer payment receipt linked to the ledger', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $invoice = app(\App\Ark\Operations\Financial\BalanceDueCalculator::class)->issuedInvoice($repairOrder->fresh());

    $publicId = (string) Str::uuid();
    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => $publicId,
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'amount_cents' => 5000,
        'currency' => 'USD',
        'status' => PaymentCaptureAttemptStatus::Pending,
        'idempotency_key' => 'core-'.$publicId,
        'provider' => 'platform',
        'provider_payment_id' => 'pmt_test_receipt_1',
        'cloud_capture_id' => 'pi_test_receipt_1',
        'initiated_by' => null,
        'initiated_at' => now(),
    ]);

    $settled = app(ApplyPaymentCaptureResultAction::class)->apply($attempt, [
        'status' => 'succeeded',
        'capture_id' => 'pi_test_receipt_1',
        'provider' => 'platform',
        'provider_payment_id' => 'pmt_test_receipt_1',
        'amount_cents' => 5000,
    ]);

    expect($settled->status)->toBe(PaymentCaptureAttemptStatus::Succeeded)
        ->and($settled->customer_payment_receipt_id)->not->toBeNull()
        ->and($settled->ledger_entry_id)->not->toBeNull();

    $receipt = CustomerPaymentReceipt::query()->findOrFail($settled->customer_payment_receipt_id);
    $ledger = RepairOrderLedgerEntry::query()->findOrFail($settled->ledger_entry_id);

    expect($receipt->amount_cents)->toBe(5000)
        ->and($receipt->customer_id)->toBe($repairOrder->customer_id)
        ->and($receipt->intent_key)->toBe($publicId)
        ->and($ledger->customer_payment_receipt_id)->toBe($receipt->id)
        ->and($ledger->amount_cents)->toBe(5000)
        ->and((int) $ledger->financial_document_id)->toBe((int) $invoice->id);

    // Idempotent replay — no second receipt or ledger row.
    $replay = app(ApplyPaymentCaptureResultAction::class)->apply($settled->fresh(), [
        'status' => 'succeeded',
        'capture_id' => 'pi_test_receipt_1',
        'provider' => 'platform',
        'provider_payment_id' => 'pmt_test_receipt_1',
        'amount_cents' => 5000,
    ]);

    expect(CustomerPaymentReceipt::query()->where('customer_id', $repairOrder->customer_id)->count())->toBe(1)
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->where('entry_type', 'payment')->count())->toBe(1)
        ->and($replay->ledger_entry_id)->toBe($settled->ledger_entry_id);
});

test('repair order deposit capture creates a receipt without requiring an invoice', function () {
    $repairOrder = financialCloseoutRepairOrder();

    $publicId = (string) Str::uuid();
    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => $publicId,
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'context_kind' => PaymentCaptureContextKind::Deposit,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'amount_cents' => 2500,
        'currency' => 'USD',
        'status' => PaymentCaptureAttemptStatus::Pending,
        'idempotency_key' => 'core-'.$publicId,
        'provider' => 'platform',
        'provider_payment_id' => 'pmt_test_deposit_1',
        'cloud_capture_id' => 'pi_test_deposit_1',
        'initiated_by' => null,
        'initiated_at' => now(),
    ]);

    $settled = app(ApplyPaymentCaptureResultAction::class)->apply($attempt, [
        'status' => 'succeeded',
        'capture_id' => 'pi_test_deposit_1',
        'provider' => 'platform',
        'provider_payment_id' => 'pmt_test_deposit_1',
        'amount_cents' => 2500,
    ]);

    $receipt = CustomerPaymentReceipt::query()->findOrFail($settled->customer_payment_receipt_id);
    $ledger = RepairOrderLedgerEntry::query()->findOrFail($settled->ledger_entry_id);

    expect($receipt->amount_cents)->toBe(2500)
        ->and($receipt->allocated_cents)->toBe(2500)
        ->and($ledger->entry_type->value)->toBe('deposit')
        ->and($ledger->customer_payment_receipt_id)->toBe($receipt->id);
});

test('failed captures do not create receipts', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $publicId = (string) Str::uuid();
    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => $publicId,
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'amount_cents' => 1000,
        'currency' => 'USD',
        'status' => PaymentCaptureAttemptStatus::Pending,
        'idempotency_key' => 'core-'.$publicId,
        'provider' => 'platform',
        'provider_payment_id' => null,
        'cloud_capture_id' => null,
        'initiated_by' => null,
        'initiated_at' => now(),
    ]);

    $failed = app(ApplyPaymentCaptureResultAction::class)->apply($attempt, [
        'status' => 'failed',
        'reason_code' => 'card_declined',
    ]);

    expect($failed->status)->toBe(PaymentCaptureAttemptStatus::Failed)
        ->and($failed->customer_payment_receipt_id)->toBeNull()
        ->and(CustomerPaymentReceipt::query()->count())->toBe(0);
});

test('receipt helper is idempotent for the same intent key', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $action = app(RecordRepairOrderCustomerPaymentReceiptAction::class);
    $intent = (string) Str::uuid();

    $first = $action->execute(
        $repairOrder->fresh(),
        2000,
        PaymentMethod::Card,
        $intent,
        'payment',
        reference: 'capture:test',
    );
    $second = $action->execute(
        $repairOrder->fresh(),
        2000,
        PaymentMethod::Card,
        $intent,
        'payment',
        reference: 'capture:test',
    );

    expect($second['receipt']->id)->toBe($first['receipt']->id)
        ->and($second['ledger_entry_id'])->toBe($first['ledger_entry_id'])
        ->and(CustomerPaymentReceipt::query()->count())->toBe(1)
        ->and(RepairOrderLedgerEntry::query()->where('entry_type', 'payment')->count())->toBe(1);
});
