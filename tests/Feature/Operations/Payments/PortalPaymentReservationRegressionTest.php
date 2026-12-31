<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\FinancialSubmissionIntentGate;
use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordRepairOrderCustomerPaymentReceiptAction;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Payments\ApplyPaymentGatewayCaptureResultAction;
use App\Ark\Operations\Payments\CreateCustomerPayTokenAction;
use App\Ark\Operations\Payments\PaymentCaptureSurface;
use App\Ark\Operations\Payments\PaymentGateway;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\PortalPaymentAttemptClassifier;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update([
        'portal_signature_required' => false,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => true,
        'shop_fee_enabled' => false,
        'tax_enabled' => false,
    ]);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
});

/**
 * @return array{0: RepairOrder, 1: RepairOrderConcern, 2: string}
 */
function portalRegressionRepairOrder(int $unitPriceCents = 63878, string $tokenChar = 'e'): array
{
    $customer = Customer::query()->create([
        'first_name' => 'Morgan',
        'last_name' => 'Brown',
        'phone' => '555-0188',
        'email' => 'customer@example.test',
        'customer_type' => 'Retail',
    ]);

    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
        'vin' => '2HGFC2F59JH'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
    ]);

    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::WaitingApproval,
        'concern_summary' => 'Brake inspection',
    ]);

    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Brake inspection',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);

    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Approved brake work',
        'quantity' => '1.00',
        'unit_price_cents' => $unitPriceCents,
    ]);

    presentCustomerEstimate($repairOrder->fresh());
    $plain = str_repeat($tokenChar, 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    return [$repairOrder->fresh(['customer', 'vehicle', 'concerns.lines']), $concern, $plain];
}

function portalRegressionApprove(RepairOrder $repairOrder, RepairOrderConcern $concern, string $plain): ApprovalEvent
{
    test()->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields($repairOrder),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    return ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();
}

function portalRegressionForgetCommittedRepairOrder(RepairOrder $repairOrder): void
{
    $repairOrderId = $repairOrder->id;
    $customerId = $repairOrder->customer_id;
    $vehicleId = $repairOrder->vehicle_id;
    $driver = DB::connection()->getDriverName();

    if ($driver === 'mysql') {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
    } elseif ($driver === 'pgsql') {
        DB::statement('SET session_replication_role = replica');
    }

    try {
        foreach (Schema::getTableListing() as $table) {
            $name = str_contains((string) $table, '.') ? substr((string) $table, strrpos((string) $table, '.') + 1) : (string) $table;
            if (Schema::hasColumn($name, 'repair_order_id')) {
                DB::table($name)->where('repair_order_id', $repairOrderId)->delete();
            }
            if ($name === 'approval_events' && Schema::hasColumn($name, 'visit_id')) {
                DB::table($name)->where('visit_id', $repairOrderId)->delete();
            }
        }
        DB::table('repair_orders')->where('id', $repairOrderId)->delete();
        if ($vehicleId) {
            DB::table('vehicles')->where('id', $vehicleId)->delete();
        }
        if ($customerId) {
            DB::table('customers')->where('id', $customerId)->delete();
        }
    } finally {
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        } elseif ($driver === 'pgsql') {
            DB::statement('SET session_replication_role = origin');
        }
    }
}

function fakePortalCaptureResponder(callable $capture): void
{
    enableHostedPlatformPayments();

    Http::fake(function (Request $request) use ($capture) {
        if (str_contains($request->url(), '/readiness')) {
            return Http::response(platformPaymentReadinessPayload(), 200);
        }

        if ($request->method() === 'POST' && str_contains($request->url(), '/captures')) {
            return $capture($request);
        }

        if (str_contains($request->url(), '/api/v1/status')) {
            return Http::response([
                'ok' => true,
                'services' => [
                    ['key' => 'voice', 'label' => 'ARK Voice', 'status' => 'not_enabled', 'status_label' => 'Not enabled', 'detail' => null, 'runtime_owner' => 'core'],
                ],
            ], 200);
        }

        return Http::response(['ok' => false], 500);
    });
}

test('repeated portal refreshes and staff preview do not reserve a payment', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    portalRegressionApprove($repairOrder, $concern, $plain);

    foreach (range(1, 5) as $ignored) {
        $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();
    }

    $this->get(route('operations.repair-orders.portal-preview', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('Card deposit is disabled in staff preview');

    expect(PaymentGatewayAttempt::query()->count())->toBe(0)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(0);
});

test('multiple tabs and devices viewing the portal do not reserve until explicit submit', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $secondPlain = str_repeat('f', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $secondPlain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();
    $this->get(route('portal.estimates.show', ['token' => $secondPlain]))->assertOk();
    expect(PaymentGatewayAttempt::query()->count())->toBe(0);

    $first = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $secondTab = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => $secondPlain]), [
        'approval_id' => $approval->id,
    ])->assertStatus(422);

    expect($secondTab->json('attempt.id'))->toBe($first->json('attempt.id'))
        ->and(PaymentGatewayAttempt::query()->count())->toBe(1);
});

test('explicit portal deposit submission captures once and a double complete stays idempotent', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);

    $initiate = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $attemptId = $initiate->json('attempt.id');

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $plain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:portal-deposit',
    ])->assertOk()
        ->assertJsonPath('attempt.status', PaymentGatewayAttemptStatus::Completed->value);

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $plain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:portal-deposit',
    ])->assertOk()
        ->assertJsonPath('attempt.status', PaymentGatewayAttemptStatus::Completed->value);

    expect(RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Deposit)
        ->count())->toBe(1)
        ->and(PaymentGatewayAttempt::query()->where('status', PaymentGatewayAttemptStatus::Completed)->count())->toBe(1);
});

test('a pending portal reservation blocks concurrent counter and manual collection', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);

    $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $this->from(route('operations.repair-orders.show', $repairOrder))
        ->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
            'amount' => '638.78',
            'payment_method' => 'card',
            'reference' => 'Counter card',
            'deposit_confirmed' => '1',
            FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors();

    expect(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(63878);

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-payment-workspace-open', false)
        ->assertSee('data-payment-reservation', false)
        ->assertSee('Payment in progress or pending verification');
});

test('concurrent manual cash and external card payments cannot overcollect an invoice', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder(55378);
    portalRegressionApprove($repairOrder, $concern, $plain);
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    issueFinalInvoiceFor($repairOrder->fresh());

    $opened = $repairOrder->fresh()->estimate_version;

    $this->patch(route('operations.repair-orders.payment.update', $repairOrder->fresh()), [
        'amount' => '553.78',
        'payment_method' => PaymentMethod::Cash->value,
        FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
        'opened_estimate_version' => $opened,
    ])->assertRedirect();

    $this->from(route('operations.repair-orders.show', $repairOrder))
        ->patch(route('operations.repair-orders.payment.update', $repairOrder->fresh()), [
            'amount' => '553.78',
            'payment_method' => 'card',
            'reference' => 'Counter card',
            FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        ])
        ->assertStatus(422);

    expect($repairOrder->fresh()->balanceDue()->balanceDueCents)->toBe(0)
        ->and(RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('entry_type', LedgerEntryType::Payment)
            ->count())->toBe(1);
});

test('a recorded partial deposit reduces the later portal charge', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
        'amount' => '100.00',
        'payment_method' => PaymentMethod::Cash->value,
        'deposit_confirmed' => '1',
        FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertRedirect();

    $initiate = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    expect((int) $initiate->json('attempt.amount_cents'))->toBe(53878);
});

test('an estimate revision before submission uses the current approved amount', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder(63878);
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();
    expect(PaymentGatewayAttempt::query()->count())->toBe(0);

    RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->update(['unit_price_cents' => 55378]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    $fresh = $repairOrder->fresh();
    $guard = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class);
    $historicalCap = $guard->portalChargeCents($fresh, (int) $approval->approved_amount_cents);
    $collectible = $guard->portalCollectibleCents($fresh, (int) $approval->approved_amount_cents);

    expect($historicalCap)->toBe((int) $approval->approved_amount_cents)
        ->and($collectible)->toBe(55378)
        ->and($historicalCap)->toBeGreaterThan($collectible);

    $initiate = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    expect((int) $initiate->json('attempt.amount_cents'))->toBe(55378);
});

test('a definitive decline or cancellation releases the portal reservation', function (string $status) {
    fakePortalCaptureResponder(function (Request $request) use ($status) {
        $json = $request->data();

        return Http::response([
            'ok' => true,
            'status' => $status,
            'capture_id' => (string) Str::uuid(),
            'capture_attempt_public_id' => $json['capture_attempt_public_id'],
            'idempotency_key' => $json['idempotency_key'],
            'amount_cents' => $json['amount_cents'],
            'currency' => 'USD',
            'provider' => 'square',
            'provider_payment_id' => null,
            'reason_code' => $status === 'failed' ? 'declined' : 'canceled',
            'message' => $status === 'failed' ? 'Card declined.' : 'Card capture canceled.',
        ], 200);
    });

    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    $complete = $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $plain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:declined',
    ]);

    expect($complete->status())->toBeIn([200, 422]);

    $attempt = PaymentGatewayAttempt::query()->findOrFail($attemptId);
    expect($attempt->status->isTerminal())->toBeTrue()
        ->and($attempt->status)->not->toBe(PaymentGatewayAttemptStatus::Completed)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(0)
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
        'amount' => '638.78',
        'payment_method' => 'card',
        'deposit_confirmed' => '1',
        FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertRedirect();

    expect(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(1);
})->with(['failed', 'canceled']);

test('a network timeout after submission keeps the reservation until reconciliation', function () {
    fakePortalCaptureResponder(function () {
        return Http::response([
            'ok' => false,
            'reason_code' => 'timeout',
            'message' => 'Card processing timed out.',
        ], 504);
    });

    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $plain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:timeout',
    ])->assertStatus(422);

    $attempt = PaymentGatewayAttempt::query()->findOrFail($attemptId);
    expect($attempt->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(63878);

    $this->from(route('operations.repair-orders.show', $repairOrder))
        ->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
            'amount' => '638.78',
            'payment_method' => 'card',
            'deposit_confirmed' => '1',
            FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors();
});

test('delayed and duplicate capture webhooks settle a portal payment exactly once', function () {
    fakePortalCaptureResponder(function (Request $request) {
        $json = $request->data();

        return Http::response([
            'ok' => true,
            'status' => 'pending',
            'capture_id' => (string) Str::uuid(),
            'capture_attempt_public_id' => $json['capture_attempt_public_id'],
            'idempotency_key' => $json['idempotency_key'],
            'amount_cents' => $json['amount_cents'],
            'currency' => 'USD',
            'provider' => 'square',
            'provider_payment_id' => null,
        ], 200);
    });

    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $plain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:pending',
    ])->assertOk();

    $attempt = PaymentGatewayAttempt::query()->findOrFail($attemptId);
    expect($attempt->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);

    $payload = [
        'capture_attempt_public_id' => $attempt->public_id,
        'idempotency_key' => $attempt->idempotency_key,
        'status' => 'succeeded',
        'amount_cents' => $attempt->amount_cents,
        'provider_payment_id' => 'pay_delayed_1',
        'provider' => 'square',
    ];

    postSignedFabricEvent('payments.capture.updated', $payload)->assertOk()->assertJsonPath('applied', true);
    postSignedFabricEvent('payments.capture.updated', $payload)->assertOk()->assertJsonPath('applied', true);

    expect($attempt->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Completed)
        ->and(RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('entry_type', LedgerEntryType::Deposit)
            ->count())->toBe(1);
});

test('provider success before ledger persistence can be retried without a second payment', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');
    $attempt = PaymentGatewayAttempt::query()->findOrFail($attemptId);

    $failed = false;
    DB::listen(function ($query) use (&$failed): void {
        $sql = strtolower($query->sql);
        if (! $failed && str_contains($sql, 'insert into') && str_contains($sql, 'ledger')) {
            $failed = true;
            throw new RuntimeException('ledger persistence failed');
        }
    });

    try {
        app(ApplyPaymentGatewayCaptureResultAction::class)->apply($attempt, [
            'status' => 'succeeded',
            'amount_cents' => $attempt->amount_cents,
            'provider_payment_id' => 'pay_ledger_retry',
            'provider' => 'square',
        ]);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('ledger persistence failed');
    }

    expect($failed)->toBeTrue()
        ->and($attempt->fresh()->status)->not->toBe(PaymentGatewayAttemptStatus::Completed)
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);

    app(ApplyPaymentGatewayCaptureResultAction::class)->apply($attempt->fresh(), [
        'status' => 'succeeded',
        'amount_cents' => $attempt->amount_cents,
        'provider_payment_id' => 'pay_ledger_retry',
        'provider' => 'square',
    ]);

    app(ApplyPaymentGatewayCaptureResultAction::class)->apply($attempt->fresh(), [
        'status' => 'succeeded',
        'amount_cents' => $attempt->amount_cents,
        'provider_payment_id' => 'pay_ledger_retry',
        'provider' => 'square',
    ]);

    expect($attempt->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Completed)
        ->and(RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('entry_type', LedgerEntryType::Deposit)
            ->count())->toBe(1);
});

test('reconciliation retry is idempotent and ambiguous provider holds stay reserved', function () {
    [$repairOrder] = portalRegressionRepairOrder();

    $uncertain = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Managed,
        'capture_surface' => PaymentCaptureSurface::PortalEstimateDeposit,
        'amount_cents' => 63878,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'square_payment_id' => 'pay_ambiguous',
        'initiated_at' => now()->subDays(9),
    ]);

    expect(app(PortalPaymentAttemptClassifier::class)->classify($uncertain)['releasable'])->toBeFalse()
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(63878);

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $uncertain->id,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'provider payment id is present',
        '--reason' => 'Attempted recovery of an uncertain hold.',
    ])->assertSuccessful();
    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $uncertain->id,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'provider payment id is present',
        '--reason' => 'Attempted recovery of an uncertain hold.',
    ])->assertSuccessful();

    expect($uncertain->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(63878);
});

test('portal tokens cannot complete another repair order payment and reservations stay isolated', function () {
    fakeHostedPlatformPaymentCapture();
    [$first, $firstConcern, $firstPlain] = portalRegressionRepairOrder(63878, 'a');
    [$second, $secondConcern, $secondPlain] = portalRegressionRepairOrder(22000, 'b');
    $firstApproval = portalRegressionApprove($first, $firstConcern, $firstPlain);
    portalRegressionApprove($second, $secondConcern, $secondPlain);

    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $firstPlain]), [
        'approval_id' => $firstApproval->id,
    ])->assertOk()->json('attempt.id');

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $secondPlain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:stolen',
    ])->assertNotFound();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => $secondPlain]), [
        'approval_id' => $firstApproval->id,
    ])->assertStatus(422);

    expect(PaymentGatewayAttempt::query()->where('repair_order_id', $second->id)->count())->toBe(0)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($second->fresh()))->toBe(0)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($first->fresh()))->toBe(63878);
});

test('invoice pay viewing does not reserve and explicit invoice submit settles once', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder(55378);
    portalRegressionApprove($repairOrder, $concern, $plain);
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    issueFinalInvoiceFor($repairOrder->fresh());

    $token = app(CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;

    $this->get(route('portal.invoice-pay.show', ['token' => $token]))->assertOk();
    $this->get(route('portal.invoice-pay.show', ['token' => $token]))->assertOk();
    expect(PaymentGatewayAttempt::query()->count())->toBe(0);

    $first = $this->postJson(route('portal.invoice-pay.attempts.store', ['token' => $token]))->assertOk();
    $second = $this->postJson(route('portal.invoice-pay.attempts.store', ['token' => $token]))->assertOk();
    expect($second->json('attempt.id'))->toBe($first->json('attempt.id'));

    $this->postJson(route('portal.invoice-pay.attempts.complete', [
        'token' => $token,
        'attempt' => $first->json('attempt.id'),
    ]), [
        'source_id' => 'cnon:invoice',
    ])->assertOk();

    $this->postJson(route('portal.invoice-pay.attempts.complete', [
        'token' => $token,
        'attempt' => $first->json('attempt.id'),
    ]), [
        'source_id' => 'cnon:invoice',
    ])->assertOk();

    expect(RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', LedgerEntryType::Payment)
        ->count())->toBe(1)
        ->and($repairOrder->fresh()->balanceDue()->balanceDueCents)->toBe(0);
});

test('a provider timeout without a provider id keeps the reservation', function () {
    fakePortalCaptureResponder(function () {
        return Http::response([
            'ok' => false,
            'reason_code' => 'timeout',
            'message' => 'Card processing timed out.',
        ], 504);
    });

    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => $plain,
        'attempt' => $attemptId,
    ]), [
        'source_id' => 'cnon:timeout-no-id',
    ])->assertStatus(422);

    $attempt = PaymentGatewayAttempt::query()->findOrFail($attemptId);
    expect($attempt->square_payment_id)->toBeNull()
        ->and($attempt->submitted_at)->not->toBeNull()
        ->and($attempt->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and(app(PortalPaymentAttemptClassifier::class)->classify($attempt)['releasable'])->toBeFalse()
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(63878);

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $attemptId,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'staff confirmation only',
        '--reason' => 'Attempted recovery after timeout.',
        '--confirm-unsubmitted' => true,
    ])->assertSuccessful();

    expect(PaymentGatewayAttempt::query()->findOrFail($attemptId)->status)->toBe(PaymentGatewayAttemptStatus::Pending);

    $payload = [
        'capture_attempt_public_id' => $attempt->public_id,
        'idempotency_key' => $attempt->idempotency_key,
        'status' => 'succeeded',
        'amount_cents' => $attempt->amount_cents,
        'provider_payment_id' => 'pay_timeout_delayed_1',
        'provider' => 'square',
    ];
    postSignedFabricEvent('payments.capture.updated', $payload)->assertOk();
    postSignedFabricEvent('payments.capture.updated', $payload)->assertOk();

    expect($attempt->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Completed)
        ->and(RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('entry_type', LedgerEntryType::Deposit)
            ->count())->toBe(1);
});

test('two coordinated connections cannot release an attempt as submission starts', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Two coordinated connections require MySQL or PostgreSQL.');
    }

    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    DB::commit();

    try {
        $default = DB::getDefaultConnection();
        $config = config('database.connections.'.$default);
        $dsn = $default === 'pgsql'
            ? sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database'])
            : sprintf('mysql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database']);
        $recovery = new PDO($dsn, $config['username'], $config['password']);
        $submission = new PDO($dsn, $config['username'], $config['password']);
        $recovery->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $submission->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $submission->beginTransaction();
        $lock = $submission->prepare('SELECT id FROM payment_gateway_attempts WHERE id = ? FOR UPDATE');
        $lock->execute([$attemptId]);
        $markSubmitted = $submission->prepare("UPDATE payment_gateway_attempts SET submitted_at = CURRENT_TIMESTAMP, submission_state = 'submitted' WHERE id = ? AND status = 'pending' AND submission_state = 'initiated' AND submitted_at IS NULL");
        $markSubmitted->execute([$attemptId]);
        expect($markSubmitted->rowCount())->toBe(1);
        $submission->commit();

        $release = $recovery->prepare("UPDATE payment_gateway_attempts SET status = 'canceled', recovered_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'pending' AND submission_state = 'initiated' AND submitted_at IS NULL AND square_payment_id IS NULL AND square_checkout_id IS NULL");
        $release->execute([$attemptId]);
        expect($release->rowCount())->toBe(0)
            ->and(PaymentGatewayAttempt::query()->findOrFail($attemptId)->status)->toBe(PaymentGatewayAttemptStatus::Pending)
            ->and(PaymentGatewayAttempt::query()->findOrFail($attemptId)->submission_state)->toBe('submitted');

        PaymentGatewayAttempt::query()->whereKey($attemptId)->update([
            'submitted_at' => null,
            'submission_state' => 'initiated',
            'status' => PaymentGatewayAttemptStatus::Pending,
            'recovered_at' => null,
        ]);

        $recovery->beginTransaction();
        $lock = $recovery->prepare('SELECT id FROM payment_gateway_attempts WHERE id = ? FOR UPDATE');
        $lock->execute([$attemptId]);
        $release = $recovery->prepare("UPDATE payment_gateway_attempts SET status = 'canceled', recovered_at = CURRENT_TIMESTAMP, submission_state = 'initiated' WHERE id = ? AND status = 'pending' AND submission_state = 'initiated' AND submitted_at IS NULL AND square_payment_id IS NULL AND square_checkout_id IS NULL");
        $release->execute([$attemptId]);
        expect($release->rowCount())->toBe(1);
        $recovery->commit();

        $markSubmitted = $submission->prepare("UPDATE payment_gateway_attempts SET submitted_at = CURRENT_TIMESTAMP, submission_state = 'submitted' WHERE id = ? AND status = 'pending' AND recovered_at IS NULL");
        $markSubmitted->execute([$attemptId]);
        expect($markSubmitted->rowCount())->toBe(0)
            ->and(PaymentGatewayAttempt::query()->findOrFail($attemptId)->status)->toBe(PaymentGatewayAttemptStatus::Canceled);

        $this->postJson(route('portal.estimates.deposits.complete', ['token' => $plain, 'attempt' => $attemptId]), [
            'source_id' => 'cnon:card-nonce-ok',
        ])->assertStatus(422);

        expect(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
    } finally {
        portalRegressionForgetCommittedRepairOrder($repairOrder);
        DB::beginTransaction();
    }
});

test('recovery during an active submission cannot release the reservation', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    PaymentGatewayAttempt::query()->whereKey($attemptId)->update([
        'submitted_at' => now(),
        'submission_state' => 'submitted',
    ]);

    $this->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
        'attempt_id' => $attemptId,
        'recovery_evidence' => 'staff confirmation only',
        'recovery_reason' => 'Attempted recovery during submission.',
    ])->assertStatus(422);

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $attemptId,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'staff confirmation only',
        '--reason' => 'Attempted recovery during submission.',
        '--confirm-unsubmitted' => true,
    ])->assertSuccessful();

    expect(PaymentGatewayAttempt::query()->findOrFail($attemptId)->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(63878);
});

test('a zero approved amount after an estimate revision cannot collect the earlier authorization', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder(63878);
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);

    RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->update(['unit_price_cents' => 0]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertStatus(422);

    expect(PaymentGatewayAttempt::query()->count())->toBe(0)
        ->and(app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(0);
});

test('unauthorized and cross repair order recovery cannot release a reservation', function () {
    [$repairOrder] = portalRegressionRepairOrder();
    [$other] = portalRegressionRepairOrder(22000, 'b');

    $attempt = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Square,
        'capture_surface' => PaymentCaptureSurface::PortalEstimateDeposit,
        'amount_cents' => 63878,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'submission_state' => 'initiated',
        'initiated_at' => now()->subDays(9),
    ]);

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Technician->value))
        ->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
            'attempt_id' => $attempt->id,
            'recovery_evidence' => 'submission_state=initiated and submitted_at is empty',
            'recovery_reason' => 'Unauthorized recovery attempt.',
        ])
        ->assertForbidden();

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value))
        ->post(route('operations.repair-orders.portal-payment-recovery', $other), [
            'attempt_id' => $attempt->id,
            'recovery_evidence' => 'submission_state=initiated and submitted_at is empty',
            'recovery_reason' => 'Cross repair order recovery attempt.',
        ])
        ->assertNotFound();

    expect($attempt->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending);
});

test('external card recording after recovery does not create a duplicate capture', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder(55378);
    portalRegressionApprove($repairOrder, $concern, $plain);
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    issueFinalInvoiceFor($repairOrder->fresh());

    $attempt = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Square,
        'capture_surface' => PaymentCaptureSurface::Portal,
        'amount_cents' => 55378,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'submission_state' => 'initiated',
        'initiated_at' => now()->subDays(9),
    ]);

    $this->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
        'attempt_id' => $attempt->id,
        'recovery_evidence' => 'submission_state=initiated and submitted_at is empty',
        'recovery_reason' => 'Released unsubmitted portal reservation after staff review.',
    ])->assertRedirect();

    $intent = (string) Str::uuid();
    $payload = [
        'amount' => '553.78',
        'payment_method' => 'card',
        'reference' => 'Square independently',
        FinancialSubmissionIntentGate::FIELD => $intent,
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ];

    $this->patch(route('operations.repair-orders.payment.update', $repairOrder->fresh()), $payload)
        ->assertRedirect();
    $this->patch(route('operations.repair-orders.payment.update', $repairOrder->fresh()), $payload)
        ->assertRedirect();

    expect($repairOrder->fresh()->balanceDue()->balanceDueCents)->toBe(0)
        ->and(RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('entry_type', LedgerEntryType::Payment)
            ->count())->toBe(1)
        ->and(PaymentGatewayAttempt::query()->where('status', PaymentGatewayAttemptStatus::Completed)->count())->toBe(0);
});

test('legacy recovery without submission evidence stays held even after staff confirmation', function () {
    [$repairOrder] = portalRegressionRepairOrder();

    $legacy = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Square,
        'capture_surface' => PaymentCaptureSurface::PortalEstimateDeposit,
        'amount_cents' => 63878,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'initiated_at' => now()->subDays(9),
    ]);

    expect(app(PortalPaymentAttemptClassifier::class)->classify($legacy)['classification'])
        ->toBe(PortalPaymentAttemptClassifier::AmbiguousLegacy)
        ->and(app(PortalPaymentAttemptClassifier::class)->classify($legacy)['releasable'])->toBeFalse()
        ->and(app(PortalPaymentAttemptClassifier::class)->canReleaseWithConfirmation($legacy))->toBeFalse();

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $legacy->id,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'staff confirmation only',
        '--reason' => 'Attempted legacy recovery without submission evidence.',
        '--confirm-unsubmitted' => true,
    ])->assertSuccessful();

    expect($legacy->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending);

    $this->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
        'attempt_id' => $legacy->id,
        'recovery_evidence' => 'staff confirmation only',
        'recovery_reason' => 'Attempted legacy recovery without submission evidence.',
    ])->assertStatus(422);

    expect($legacy->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and($legacy->fresh()->recovered_at)->toBeNull();
});

test('recovery execution rejects invalid attempt identifiers before any write', function (mixed $attempt) {
    [$repairOrder] = portalRegressionRepairOrder();
    $initiated = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Square,
        'capture_surface' => PaymentCaptureSurface::PortalEstimateDeposit,
        'amount_cents' => 63878,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'submission_state' => 'initiated',
        'initiated_at' => now()->subDays(9),
    ]);

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $attempt,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'submission_state=initiated and submitted_at is empty',
        '--reason' => 'Invalid target must not recover.',
    ])->assertFailed();

    expect($initiated->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending);
})->with([
    'missing' => null,
    'fractional' => '1.5',
    'exponent' => '1e2',
    'zero' => '0',
    'text' => 'abc',
]);

test('recovery cannot release an initiated attempt after submission starts', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalRegressionRepairOrder();
    $approval = portalRegressionApprove($repairOrder, $concern, $plain);
    $attemptId = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk()->json('attempt.id');

    PaymentGatewayAttempt::query()->whereKey($attemptId)->update([
        'submitted_at' => now(),
        'submission_state' => 'submitted',
    ]);

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $attemptId,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'submission_state=initiated and submitted_at is empty',
        '--reason' => 'Attempted recovery after submission.',
    ])->assertSuccessful();

    expect(PaymentGatewayAttempt::query()->findOrFail($attemptId)->status)->toBe(PaymentGatewayAttemptStatus::Pending);

    PaymentGatewayAttempt::query()->whereKey($attemptId)->update([
        'status' => PaymentGatewayAttemptStatus::Canceled,
        'recovered_at' => now(),
        'submission_state' => 'initiated',
        'submitted_at' => null,
    ]);

    $this->postJson(route('portal.estimates.deposits.complete', ['token' => $plain, 'attempt' => $attemptId]), [
        'source_id' => 'cnon:card-nonce-ok',
    ])->assertStatus(422);

    expect(PaymentGatewayAttempt::query()->findOrFail($attemptId)->status)->toBe(PaymentGatewayAttemptStatus::Canceled)
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});
