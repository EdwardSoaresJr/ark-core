<?php

use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('processor refund records a ledger refund for a deposit only after provider success', function () {
    enableHostedPlatformPayments();
    Http::fake([
        'https://cloud.test/api/v1/services/payments/refunds' => Http::response([
            'ok' => true,
            'status' => 'succeeded',
            'provider_refund_id' => 'ref_test_1',
            'idempotency_key' => 'ignored',
        ], 200),
        'https://cloud.test/api/v1/services/payments/refunds/*' => Http::response([], 404),
        'https://cloud.test/api/v1/services/payments/readiness' => Http::response([
            'ok' => true,
            'status' => 'connected',
            'provider' => 'forward',
            'supports_terminal' => false,
            'supports_keyed' => true,
            'supports_portal' => true,
            'available_devices' => [],
            'public_config' => null,
        ], 200),
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = financialCloseoutRepairOrder();

    $deposit = app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        2500,
        PaymentMethod::Card,
        $advisor,
        'capture:'.Str::uuid(),
    );

    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => 2500,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit->value,
        'capture_method' => PaymentCaptureMethod::Keyed->value,
        'status' => PaymentCaptureAttemptStatus::Succeeded->value,
        'idempotency_key' => 'core-'.Str::uuid(),
        'provider' => 'forward',
        'provider_payment_id' => 'pi_test_refund_1',
        'ledger_entry_id' => $deposit->id,
        'initiated_at' => now(),
        'provider_refs' => ['account_id' => 'acct_test'],
    ]);

    $operationId = (string) Str::uuid();
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $operationId,
        ])
        ->assertRedirect();

    $refund = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->first();

    expect($refund)->not->toBeNull()
        ->and($refund->amount_cents)->toBe(2500)
        ->and($refund->reference)->toContain('ref_test_1')
        ->and($repairOrder->fresh()->balanceDue()->unappliedDepositsCents)->toBe(0);

    // Original deposit preserved.
    expect($deposit->fresh()->isVoided())->toBeFalse()
        ->and($attempt->fresh()->provider_payment_id)->toBe('pi_test_refund_1');

    // Retry of the same authorized operation does not create another ledger refund.
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $operationId,
        ])
        ->assertRedirect();

    expect(RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->count())->toBe(1);
});

test('processor refund does not write the ledger when the provider rejects', function () {
    enableHostedPlatformPayments();
    Http::fake([
        'https://cloud.test/api/v1/services/payments/refunds' => Http::response([
            'ok' => false,
            'reason_code' => 'refund_rejected',
            'message' => 'Refund rejected by processor',
        ], 422),
        'https://cloud.test/api/v1/services/payments/refunds/*' => Http::response([], 404),
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = financialCloseoutRepairOrder();
    $deposit = app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        2500,
        PaymentMethod::Card,
        $advisor,
        'capture:'.Str::uuid(),
    );

    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => 2500,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit->value,
        'capture_method' => PaymentCaptureMethod::Keyed->value,
        'status' => PaymentCaptureAttemptStatus::Succeeded->value,
        'idempotency_key' => 'core-'.Str::uuid(),
        'provider' => 'forward',
        'provider_payment_id' => 'pi_test_refund_2',
        'ledger_entry_id' => $deposit->id,
        'initiated_at' => now(),
        'provider_refs' => ['account_id' => 'acct_test'],
    ]);

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => (string) Str::uuid(),
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('entry');

    expect(RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->count())->toBe(0)
        ->and($repairOrder->fresh()->balanceDue()->unappliedDepositsCents)->toBe(2500);
});

test('two independently authorized equal-amount refunds against one capture are distinct operations', function () {
    enableHostedPlatformPayments();
    Http::fake([
        'https://cloud.test/api/v1/services/payments/refunds' => Http::sequence()
            ->push([
                'ok' => true,
                'status' => 'succeeded',
                'provider_refund_id' => 'ref_eq_2',
                'idempotency_key' => 'ignored',
            ], 200),
        'https://cloud.test/api/v1/services/payments/refunds/*' => Http::response([], 404),
        'https://cloud.test/api/v1/services/payments/readiness' => Http::response([
            'ok' => true,
            'status' => 'connected',
            'provider' => 'forward',
            'supports_terminal' => false,
            'supports_keyed' => true,
            'supports_portal' => true,
            'available_devices' => [],
            'public_config' => null,
        ], 200),
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = financialCloseoutRepairOrder();
    $deposit = app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        10000,
        PaymentMethod::Card,
        $advisor,
        'capture:'.Str::uuid(),
    );

    $opFirst = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $opSecond = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $firstKey = 'ro-refund-'.$deposit->id.'-2500-'.substr(sha1($opFirst), 0, 12);

    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => 10000,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit->value,
        'capture_method' => PaymentCaptureMethod::Keyed->value,
        'status' => PaymentCaptureAttemptStatus::Succeeded->value,
        'idempotency_key' => 'core-'.Str::uuid(),
        'provider' => 'forward',
        'provider_payment_id' => 'pi_eq_amount',
        'ledger_entry_id' => $deposit->id,
        'initiated_at' => now(),
        'provider_refs' => [
            'account_id' => 'acct_test',
            'refunds' => [
                $firstKey => [
                    'status' => 'succeeded',
                    'amount_cents' => 2500,
                    'provider_refund_id' => 'ref_eq_1',
                ],
            ],
        ],
    ]);

    // First authorized $25 — settles ledger-only from provider_refs.
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $opFirst,
        ])
        ->assertRedirect();

    // Retry same operation: still one ledger refund.
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $opFirst,
        ])
        ->assertRedirect();

    expect(RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->count())->toBe(1);

    // Second independently authorized $25 against the same capture.
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $opSecond,
        ])
        ->assertRedirect();

    $refunds = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->orderBy('id')
        ->get();

    expect($refunds)->toHaveCount(2)
        ->and($refunds[0]->amount_cents)->toBe(2500)
        ->and($refunds[1]->amount_cents)->toBe(2500)
        ->and($refunds[0]->reference)->not->toBe($refunds[1]->reference)
        ->and($refunds[1]->reference)->toContain('ref_eq_2')
        ->and($repairOrder->fresh()->balanceDue()->unappliedDepositsCents)->toBe(5000);
});

test('external processor refund can be reconciled from provider amount_refunded without a refund object id', function () {
    enableHostedPlatformPayments();
    Http::fake([
        'https://cloud.test/api/v1/services/payments/refunds' => Http::response([
            'ok' => true,
            'status' => 'succeeded',
            'provider_refund_id' => null,
            'external_refund_identity' => 'pi_ext_1:amount_refunded:2500:pmt_ext_1',
            'reason_code' => 'external_refund_reconciled',
            'idempotency_key' => 'ignored',
        ], 200),
        'https://cloud.test/api/v1/services/payments/refunds/*' => Http::response([], 404),
        'https://cloud.test/api/v1/services/payments/readiness' => Http::response([
            'ok' => true,
            'status' => 'connected',
            'provider' => 'forward',
            'supports_terminal' => false,
            'supports_keyed' => true,
            'supports_portal' => true,
            'available_devices' => [],
            'public_config' => null,
        ], 200),
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = financialCloseoutRepairOrder();
    $deposit = app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        2500,
        PaymentMethod::Card,
        $advisor,
        'capture:'.Str::uuid(),
    );

    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => 2500,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit->value,
        'capture_method' => PaymentCaptureMethod::Keyed->value,
        'status' => PaymentCaptureAttemptStatus::Succeeded->value,
        'idempotency_key' => 'core-'.Str::uuid(),
        'provider' => 'forward',
        'provider_payment_id' => 'pi_ext_1',
        'ledger_entry_id' => $deposit->id,
        'initiated_at' => now(),
        'provider_refs' => ['account_id' => 'acct_test', 'payment_id' => 'pmt_ext_1'],
    ]);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => (string) Str::uuid(),
        ])
        ->assertRedirect();

    $refund = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->first();

    expect($refund)->not->toBeNull()
        ->and($refund->amount_cents)->toBe(2500)
        ->and($refund->reference)->toStartWith('processor-refund-external:')
        ->and($refund->notes)->toContain('pi_ext_1:amount_refunded:2500')
        ->and($deposit->fresh()->isVoided())->toBeFalse()
        ->and($repairOrder->fresh()->balanceDue()->unappliedDepositsCents)->toBe(0);
});

test('ledger-only reconcile applies when provider_refs already holds a confirmed external refund', function () {
    enableHostedPlatformPayments();
    Http::fake([
        'https://cloud.test/api/v1/services/payments/refunds' => Http::response([
            'message' => 'should not create another refund',
        ], 500),
        'https://cloud.test/api/v1/services/payments/refunds/*' => Http::response([], 404),
        'https://cloud.test/api/v1/services/payments/readiness' => Http::response([
            'ok' => true,
            'status' => 'connected',
            'provider' => 'forward',
            'supports_terminal' => false,
            'supports_keyed' => true,
            'supports_portal' => true,
            'available_devices' => [],
            'public_config' => null,
        ], 200),
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = financialCloseoutRepairOrder();
    $deposit = app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        2500,
        PaymentMethod::Card,
        $advisor,
        'capture:'.Str::uuid(),
    );

    $captureKey = 'core-'.Str::uuid();
    $operationId = '11111111-1111-1111-1111-111111111111';
    $refundKey = 'ro-refund-'.$deposit->id.'-2500-'.substr(sha1($operationId), 0, 12);
    $externalIdentity = 'pi_stored_1:amount_refunded:2500:pmt_stored_1';

    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => 2500,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit->value,
        'capture_method' => PaymentCaptureMethod::Keyed->value,
        'status' => PaymentCaptureAttemptStatus::Succeeded->value,
        'idempotency_key' => $captureKey,
        'provider' => 'forward',
        'provider_payment_id' => 'pi_stored_1',
        'ledger_entry_id' => $deposit->id,
        'initiated_at' => now(),
        'provider_refs' => [
            'account_id' => 'acct_test',
            'payment_id' => 'pmt_stored_1',
            'refunds' => [
                $refundKey => [
                    'status' => 'succeeded',
                    'amount_cents' => 2500,
                    'provider_refund_id' => null,
                    'external_refund_identity' => $externalIdentity,
                    'reason_code' => 'external_refund_reconciled',
                ],
            ],
        ],
    ]);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $operationId,
        ])
        ->assertRedirect();

    $refund = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->first();

    expect($refund)->not->toBeNull()
        ->and($refund->amount_cents)->toBe(2500)
        ->and($refund->reference)->toBe('processor-refund-external:'.$refundKey)
        ->and($refund->notes)->toContain($externalIdentity)
        ->and($deposit->fresh()->isVoided())->toBeFalse()
        ->and($repairOrder->fresh()->balanceDue()->unappliedDepositsCents)->toBe(0);

    // Same operation again: ledger-only replay, still a single refund entry.
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.ledger-entries.processor-refund', [$repairOrder, $deposit]), [
            'amount' => '25.00',
            'refund_operation_id' => $operationId,
        ])
        ->assertRedirect();

    expect(RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Refund->value)
        ->active()
        ->count())->toBe(1);
});
