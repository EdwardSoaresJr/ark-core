<?php

use App\Ark\Install\InstallationIdentity;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Financial\RepairOrderFinancialPresenter;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\Capture\PaymentCaptureReadinessProjection;
use App\Ark\Operations\Payments\CreateCustomerPayTokenAction;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    PaymentCaptureReadinessProjection::resetMemo();
    $this->seed(ArkAuthorizationSeeder::class);
    InstallationIdentity::write((string) Str::uuid());
    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Integrity Shop',
        'cloud_status' => 'connected',
        'cloud_base_url' => 'https://cloud.example.test',
        'cloud_shop_public_id' => (string) Str::uuid(),
        'cloud_credential' => 'test-credential-32-characters-min!!',
    ]);
    enableHostedPlatformPayments();
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
});

function integrityCloudReady(array $overrides = []): void
{
    Http::fake([
        'cloud.test/api/v1/services/payments/readiness' => Http::response(array_merge([
            'ok' => true,
            'provider' => 'forward',
            'status' => 'connected',
            'supports_terminal' => false,
            'supports_keyed' => true,
            'supports_portal' => true,
            'available_devices' => [],
            'public_config' => [
                'elements_sdk_url' => 'https://elements.example.test/sdk.js',
                'public_key' => 'pk_test_public',
                'elements_session_url' => 'https://cloud.test/elements',
            ],
            'processor_choices' => [
                ['id' => 'ark_pay', 'label' => 'ARK Pay', 'available' => true, 'recommended' => true],
                ['id' => 'square', 'label' => 'Square', 'available' => true, 'recommended' => false],
            ],
            'preferred_processor' => 'ark_pay',
        ], $overrides), 200),
        'cloud.test/api/v1/services/payments/devices' => Http::response(['ok' => true, 'devices' => []], 200),
        'cloud.test/*' => Http::response(['ok' => true], 200),
    ]);
}

test('a paid invoice refuses another card capture before a token is required', function () {
    integrityCloudReady();
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    payRepairOrderInFull($repairOrder);

    $this->getJson(route('operations.repair-orders.payment-balance.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertJsonPath('collectible_cents', 0)
        ->assertJsonPath('paid_in_full', true);

    $this->postJson(route('operations.repair-orders.payment-capture.store', $repairOrder->fresh()), [
        'amount' => '10.00',
        'context_kind' => 'payment',
        'capture_method' => 'keyed',
        'source_token' => 'tok_should_not_be_needed',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertStatus(422);

    expect(PaymentCaptureAttempt::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('preferred processor recovery keeps the remaining ready processor visible', function () {
    integrityCloudReady([
        'ok' => false,
        'status' => 'unavailable',
        'supports_keyed' => false,
        'processor_choices' => [
            ['id' => 'square', 'label' => 'Square', 'available' => false, 'recommended' => false],
            ['id' => 'ark_pay', 'label' => 'ARK Pay', 'available' => true, 'recommended' => true, 'public_config' => [
                'elements_sdk_url' => 'https://elements.example.test/sdk.js',
                'public_key' => 'pk_test_public',
                'elements_session_url' => 'https://cloud.test/elements',
            ]],
        ],
        'preferred_processor' => 'square',
        'message' => 'The preferred card processor is not ready.',
    ]);

    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    PaymentCaptureReadinessProjection::resetMemo();

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-processor-recovery', false)
        ->assertSee('Square is unavailable. ARK Pay is still available for this payment.')
        ->assertDontSee('data-processor-preference-recovery', false);

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));
    PaymentCaptureReadinessProjection::resetMemo();

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-processor-preference-recovery', false)
        ->assertSee('Use ARK Pay For Future Payments');
});

test('ARK Pay unavailable recovery keeps Square visible without changing preference', function () {
    integrityCloudReady([
        'ok' => false,
        'status' => 'unavailable',
        'supports_keyed' => false,
        'processor_choices' => [
            ['id' => 'ark_pay', 'label' => 'ARK Pay', 'available' => false, 'recommended' => true],
            ['id' => 'square', 'label' => 'Square', 'available' => true, 'recommended' => false, 'public_config' => [
                'application_id' => 'sandbox-sq0idb-public',
                'location_id' => 'LOC_PUBLIC',
                'environment' => 'sandbox',
                'web_payments_sdk_url' => 'https://sandbox.web.squarecdn.com/v1/square.js',
            ]],
        ],
        'preferred_processor' => 'ark_pay',
        'message' => 'The preferred card processor is not ready.',
    ]);

    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    PaymentCaptureReadinessProjection::resetMemo();

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('ARK Pay is unavailable. Square is still available for this payment.')
        ->assertSee('Use Square For Future Payments');
});

test('neither processor ready keeps card collection closed', function () {
    integrityCloudReady([
        'ok' => false,
        'status' => 'unavailable',
        'supports_keyed' => false,
        'processor_choices' => [
            ['id' => 'square', 'label' => 'Square', 'available' => false, 'recommended' => false],
            ['id' => 'ark_pay', 'label' => 'ARK Pay', 'available' => false, 'recommended' => true],
        ],
        'preferred_processor' => 'square',
        'message' => 'Card processing is temporarily unavailable.',
    ]);

    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    PaymentCaptureReadinessProjection::resetMemo();

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertDontSee('data-processor-recovery', false)
        ->assertSee('Card processing is temporarily unavailable.');
});

test('both processors ready does not present recovery switching', function () {
    integrityCloudReady();
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    PaymentCaptureReadinessProjection::resetMemo();

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertDontSee('data-processor-recovery', false);
});

test('integrated ARK Pay captures are labeled ARK Pay rather than External Card', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $due = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    app(RecordLedgerEntryAction::class)->recordPayment($repairOrder->fresh(), $due, PaymentMethod::Card);
    $entry = $repairOrder->fresh()->ledgerEntries()->latest('id')->first();
    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => $due,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::Succeeded,
        'idempotency_key' => 'core-'.Str::uuid(),
        'provider' => 'forward',
        'provider_payment_id' => 'fwd_pay_label',
        'ledger_entry_id' => $entry->id,
    ]);

    $history = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    )['ledgerEntries'];

    expect($history->first()['method'])->toBe('ARK Pay · Card')
        ->and($history->first()['typeLabel'])->toBe('Payment');
});

test('a portal ARK Pay settlement is labeled ARK Pay on the receipt and staff history', function () {
    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        if (str_contains($request->url(), '/readiness')) {
            return Http::response([
                'ok' => true,
                'provider' => 'forward',
                'status' => 'connected',
                'supports_terminal' => false,
                'supports_keyed' => true,
                'supports_portal' => true,
                'available_devices' => [],
                'public_config' => [
                    'elements_sdk_url' => 'https://elements.example.test/sdk.js',
                    'public_key' => 'pk_test_public',
                    'elements_session_url' => 'https://cloud.test/elements',
                ],
            ], 200);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/captures')) {
            $json = $request->data();

            return Http::response(platformCaptureKeyedSucceededPayload(
                $json['idempotency_key'],
                $json['capture_attempt_public_id'],
                $json['amount_cents'],
                ['provider' => 'forward', 'provider_payment_id' => 'fwd_portal_label'],
            ), 200);
        }

        return Http::response(['ok' => true], 200);
    });

    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $token = app(CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;
    $attemptId = $this->postJson(route('portal.invoice-pay.attempts.store', ['token' => $token]))
        ->assertOk()
        ->json('attempt.id');

    $this->postJson(route('portal.invoice-pay.attempts.complete', [
        'token' => $token,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:portal-label',
    ])->assertOk();

    $history = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    )['ledgerEntries'];

    expect($history->first()['method'])->toBe('ARK Pay · Card');

    $this->get(route('portal.invoice-pay.receipt', ['token' => $token]))
        ->assertOk()
        ->assertSee('ARK Pay · Card')
        ->assertDontSee('External Card');
});

test('a settled customer payment link shows paid confirmation and the existing receipt', function () {
    integrityCloudReady([
        'public_config' => [
            'application_id' => 'sandbox-sq0idb-public',
            'location_id' => 'LOC_PUBLIC',
            'environment' => 'sandbox',
            'web_payments_sdk_url' => 'https://sandbox.web.squarecdn.com/v1/square.js',
        ],
        'supports_portal' => true,
        'supports_keyed' => true,
        'status' => 'connected',
    ]);
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $token = app(CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;

    $this->get(route('portal.invoice-pay.show', ['token' => $token]))->assertOk();

    app(\App\Ark\Operations\Financial\RecordRepairOrderCustomerPaymentReceiptAction::class)->execute(
        $repairOrder->fresh(),
        $repairOrder->fresh()->balanceDue()->balanceDueCents,
        PaymentMethod::Card,
        (string) Str::uuid(),
        'payment',
    );

    Http::fake([
        'cloud.test/api/v1/services/payments/readiness' => Http::response([
            'ok' => false,
            'status' => 'unavailable',
        ], 200),
    ]);

    $this->get(route('portal.invoice-pay.show', ['token' => $token]))
        ->assertOk()
        ->assertSee('Paid in full')
        ->assertSee('View receipt');

    $this->get(route('portal.invoice-pay.receipt', ['token' => $token]))
        ->assertOk()
        ->assertSee('Payment receipt');

    $this->get(route('portal.invoice-pay.show', ['token' => str_repeat('b', 64)]))->assertNotFound();
    $this->get(route('portal.invoice-pay.receipt', ['token' => str_repeat('b', 64)]))->assertNotFound();
});

test('a reloaded portal pay link resumes the pending attempt for that token', function () {
    integrityCloudReady();
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $token = app(CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;

    $first = $this->postJson(route('portal.invoice-pay.attempts.store', ['token' => $token]))
        ->assertOk()
        ->json('attempt.id');
    $second = $this->postJson(route('portal.invoice-pay.attempts.store', ['token' => $token]))
        ->assertOk()
        ->json('attempt.id');

    expect($second)->toBe($first)
        ->and(PaymentGatewayAttempt::query()->where('repair_order_id', $repairOrder->id)->where('status', PaymentGatewayAttemptStatus::Pending)->count())->toBe(1);
});

test('a portal pay token cannot complete another link payment or open its receipt', function () {
    integrityCloudReady();
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $token = app(CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;
    $other = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($other);
    $otherToken = app(CreateCustomerPayTokenAction::class)
        ->execute($other->fresh(), $other->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;

    $attemptId = $this->postJson(route('portal.invoice-pay.attempts.store', ['token' => $token]))
        ->assertOk()
        ->json('attempt.id');

    $this->postJson(route('portal.invoice-pay.attempts.complete', [
        'token' => $otherToken,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:foreign-token',
    ])->assertNotFound();

    $this->get(route('portal.invoice-pay.receipt', ['token' => $otherToken]))->assertNotFound();
    $this->get(route('portal.invoice-pay.show', ['token' => str_repeat('c', 64)]))->assertNotFound();
});

test('unknown capture reconciliation keeps the reservation and does not collect again', function () {
    integrityCloudReady();
    Http::fake([
        'cloud.test/api/v1/services/payments/readiness' => Http::response([
            'ok' => true,
            'status' => 'connected',
            'supports_keyed' => true,
            'supports_terminal' => false,
            'public_config' => null,
        ], 200),
        'cloud.test/api/v1/services/payments/captures/*' => Http::response([
            'ok' => false,
            'reason_code' => 'cloud_unavailable',
        ], 503),
        'cloud.test/*' => Http::response(['ok' => true], 200),
    ]);

    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $due = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => $due,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::ReconciliationRequired,
        'idempotency_key' => 'core-'.Str::uuid(),
        'provider' => 'forward',
    ]);

    $this->post(route('operations.repair-orders.payment-capture.reconcile', [$repairOrder, $attempt]))
        ->assertRedirect();

    expect($attempt->fresh()->status)->toBe(PaymentCaptureAttemptStatus::ReconciliationRequired)
        ->and($attempt->fresh()->hasLedgerEntry())->toBeFalse();

    $this->postJson(route('operations.repair-orders.payment-capture.store', $repairOrder->fresh()), [
        'amount' => number_format($due / 100, 2, '.', ''),
        'context_kind' => 'payment',
        'capture_method' => 'keyed',
        'source_token' => 'tok_second',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertStatus(422);
});

test('confirmed non-charge reconciliation releases the reservation once', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $due = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => $due,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::ReconciliationRequired,
        'idempotency_key' => 'core-noncharge',
        'provider' => 'forward',
    ]);

    Http::fake([
        'cloud.test/api/v1/services/payments/captures/core-noncharge' => Http::response([
            'ok' => true,
            'status' => 'failed',
            'provider' => 'forward',
            'reason_code' => 'declined',
        ], 200),
        'cloud.test/*' => Http::response(['ok' => true], 200),
    ]);

    $this->post(route('operations.repair-orders.payment-capture.reconcile', [$repairOrder, $attempt]))
        ->assertRedirect();
    $this->post(route('operations.repair-orders.payment-capture.reconcile', [$repairOrder, $attempt->fresh()]))
        ->assertRedirect();

    expect($attempt->fresh()->status)->toBe(PaymentCaptureAttemptStatus::Failed)
        ->and($attempt->fresh()->hasLedgerEntry())->toBeFalse()
        ->and(app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->availableCents($repairOrder->fresh(), PaymentCaptureContextKind::Payment))->toBe($due);
});
