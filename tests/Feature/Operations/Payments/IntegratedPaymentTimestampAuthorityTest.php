<?php

use App\Ark\Install\InstallationIdentity;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\GenerateInvoiceSnapshotAction;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Payments\Capture\InitiatePaymentCaptureAction;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\Capture\PaymentCaptureReadinessProjection;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    PaymentCaptureReadinessProjection::resetMemo();
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->seed(ShopSettingsSeeder::class);
    InstallationIdentity::write((string) Str::uuid());
    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Timestamp Shop',
        'cloud_status' => 'connected',
        'cloud_base_url' => 'https://cloud.example.test',
        'cloud_shop_public_id' => (string) Str::uuid(),
        'cloud_credential' => 'test-credential-32-characters-min!!',
    ]);
});

test('HTTP capture endpoint discards client paid_at for live integrated payments', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-15 14:30:00', config('app.timezone')));

    $repairOrder = financialCloseoutRepairOrder();
    app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $amount = app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents;

    Http::fake(function (\Illuminate\Http\Client\Request $request) use ($amount) {
        $body = json_decode($request->body(), true) ?: [];
        if ($request->method() === 'POST' && str_contains($request->url(), '/payments/captures')) {
            return Http::response([
                'ok' => true,
                'status' => 'succeeded',
                'capture_id' => (string) Str::uuid(),
                'capture_attempt_public_id' => $body['capture_attempt_public_id'] ?? '',
                'idempotency_key' => $body['idempotency_key'] ?? '',
                'amount_cents' => $body['amount_cents'] ?? $amount,
                'currency' => 'USD',
                'context_kind' => 'payment',
                'provider' => 'stub',
                'provider_payment_id' => 'stub_pay_ts',
            ], 200);
        }

        if (str_contains($request->url(), '/payments/readiness')) {
            return Http::response([
                'ok' => true,
                'provider' => 'stub',
                'status' => 'connected',
                'supports_terminal' => true,
                'supports_keyed' => true,
                'available_devices' => [
                    ['device_ref' => 'stub-front-counter', 'label' => 'Front Counter', 'ready' => true],
                ],
            ], 200);
        }

        return Http::response(['ok' => false], 404);
    });

    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.payment-capture.store', $repairOrder), [
            'amount' => number_format($amount / 100, 2, '.', ''),
            'context_kind' => 'payment',
            'capture_method' => 'keyed',
            'source_token' => 'tok_ts',
            'paid_at' => '2026-01-01',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
        ])
        ->assertSuccessful();

    $attempt = PaymentCaptureAttempt::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->first();

    expect($attempt)->not->toBeNull()
        ->and($attempt->status)->toBe(PaymentCaptureAttemptStatus::Succeeded)
        ->and($attempt->paid_on)->toBe('2026-06-15')
        ->and($attempt->paid_on)->not->toBe('2026-01-01');

    $ledger = RepairOrderLedgerEntry::query()->find($attempt->ledger_entry_id);
    expect($ledger)->not->toBeNull()
        ->and($ledger->recorded_at?->toDateString())->toBe('2026-06-15')
        ->and($ledger->recorded_at?->toDateString())->not->toBe('2026-01-01');

    Carbon::setTestNow();
});

test('initiate action ignores paid_on for integrated capture and stamps confirmation time', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-04 09:15:00', config('app.timezone')));

    $repairOrder = financialCloseoutRepairOrder();
    app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $amount = app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents;

    Http::fake(function (\Illuminate\Http\Client\Request $request) use ($amount) {
        $body = json_decode($request->body(), true) ?: [];
        if ($request->method() === 'POST' && str_contains($request->url(), '/payments/captures')) {
            return Http::response([
                'ok' => true,
                'status' => 'succeeded',
                'capture_id' => (string) Str::uuid(),
                'capture_attempt_public_id' => $body['capture_attempt_public_id'] ?? '',
                'idempotency_key' => $body['idempotency_key'] ?? '',
                'amount_cents' => $body['amount_cents'] ?? $amount,
                'currency' => 'USD',
                'context_kind' => 'payment',
                'provider' => 'stub',
                'provider_payment_id' => 'stub_pay_ignore',
            ], 200);
        }

        return Http::response(['ok' => true, 'status' => 'connected', 'supports_terminal' => true, 'supports_keyed' => true, 'available_devices' => []], 200);
    });

    $result = app(InitiatePaymentCaptureAction::class)->execute($repairOrder, $advisor, [
        'amount_cents' => $amount,
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'source_token' => 'tok_ignore',
        'paid_on' => '2026-01-01',
    ]);

    $attempt = $result['attempt']->fresh();
    expect($attempt->status)->toBe(PaymentCaptureAttemptStatus::Succeeded)
        ->and($attempt->paid_on)->toBe('2026-07-04');

    $ledger = RepairOrderLedgerEntry::query()->find($attempt->ledger_entry_id);
    expect($ledger->recorded_at?->toDateString())->toBe('2026-07-04');

    Carbon::setTestNow();
});

test('verified processor_captured_at is authoritative over confirmation-received now()', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-16 00:15:00', config('app.timezone')));

    $repairOrder = financialCloseoutRepairOrder();
    app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $amount = app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents;
    $processorInstant = '2026-06-15T23:58:00-06:00';

    Http::fake(function (\Illuminate\Http\Client\Request $request) use ($amount, $processorInstant) {
        $body = json_decode($request->body(), true) ?: [];
        if ($request->method() === 'POST' && str_contains($request->url(), '/payments/captures')) {
            return Http::response([
                'ok' => true,
                'status' => 'succeeded',
                'capture_id' => (string) Str::uuid(),
                'capture_attempt_public_id' => $body['capture_attempt_public_id'] ?? '',
                'idempotency_key' => $body['idempotency_key'] ?? '',
                'amount_cents' => $body['amount_cents'] ?? $amount,
                'currency' => 'USD',
                'context_kind' => 'payment',
                'provider' => 'stub',
                'provider_payment_id' => 'stub_pay_proc_ts',
                'processor_captured_at' => $processorInstant,
            ], 200);
        }

        return Http::response([
            'ok' => true,
            'provider' => 'stub',
            'status' => 'connected',
            'supports_terminal' => true,
            'supports_keyed' => true,
            'available_devices' => [],
        ], 200);
    });

    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.payment-capture.store', $repairOrder), [
            'amount' => number_format($amount / 100, 2, '.', ''),
            'context_kind' => 'payment',
            'capture_method' => 'keyed',
            'source_token' => 'tok_proc_ts',
            'paid_at' => '2026-01-01',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
        ])
        ->assertSuccessful();

    $attempt = PaymentCaptureAttempt::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->first();

    expect($attempt)->not->toBeNull()
        // Shop-local calendar day of the processor transaction (Denver), not confirmation-received UTC day.
        ->and($attempt->paid_on)->toBe('2026-06-15')
        ->and($attempt->paid_on)->not->toBe('2026-06-16')
        ->and($attempt->paid_on)->not->toBe('2026-01-01');

    $ledger = RepairOrderLedgerEntry::query()->find($attempt->ledger_entry_id);
    expect($ledger)->not->toBeNull()
        ->and($ledger->recorded_at?->equalTo(Carbon::parse($processorInstant)))->toBeTrue();

    // Retrying apply must not move the original payment timestamp.
    $originalPaidOn = $attempt->paid_on;
    $originalRecordedAt = $ledger->recorded_at?->toIso8601String();
    app(\App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction::class)->apply($attempt, [
        'status' => 'succeeded',
        'capture_id' => $attempt->cloud_capture_id,
        'provider' => 'stub',
        'provider_payment_id' => 'stub_pay_proc_ts',
        'processor_captured_at' => '2026-06-20T12:00:00Z',
        'amount_cents' => $amount,
    ]);

    $attempt = $attempt->fresh();
    $ledger = RepairOrderLedgerEntry::query()->find($attempt->ledger_entry_id);
    expect($attempt->paid_on)->toBe($originalPaidOn)
        ->and($ledger->recorded_at?->toIso8601String())->toBe($originalRecordedAt);

    Carbon::setTestNow();
});

test('manual cash deposit still accepts an authorized paid_at date', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = financialCloseoutRepairOrder();

    $this->actingAs($advisor)
        ->patch(route('operations.repair-orders.deposit.update', $repairOrder), [
            'amount' => '25.00',
            'payment_method' => 'cash',
            'paid_at' => '2026-03-01',
            'deposit_confirmed' => '1',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
            \App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
        ])
        ->assertRedirect();

    $ledger = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->first();

    expect($ledger)->not->toBeNull()
        ->and($ledger->recorded_at?->toDateString())->toBe('2026-03-01');
});
