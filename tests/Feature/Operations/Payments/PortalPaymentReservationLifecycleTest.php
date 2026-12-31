<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Payments\PaymentCaptureSurface;
use App\Ark\Operations\Payments\PaymentGateway;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\PortalPaymentAttemptClassifier;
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
use Illuminate\Support\Carbon;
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
function portalReservationRepairOrder(int $unitPriceCents = 63878): array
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
        'vin' => '2HGFC2F59JH000188',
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
    $plain = str_repeat('d', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    return [$repairOrder->fresh(['customer', 'vehicle', 'concerns.lines']), $concern, $plain];
}

test('opening or approving a portal estimate does not reserve a payment', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalReservationRepairOrder();

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();
    expect(PaymentGatewayAttempt::query()->count())->toBe(0);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields(),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();
    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();

    expect(PaymentGatewayAttempt::query()->count())->toBe(0)
        ->and(app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh()))->toBe(0);

    $this->get(route('operations.repair-orders.portal-preview', $repairOrder->fresh()))->assertOk();
    expect(PaymentGatewayAttempt::query()->count())->toBe(0);
});

test('opening a portal invoice pay page does not reserve a payment', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalReservationRepairOrder(55378);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields(),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    issueFinalInvoiceFor($repairOrder->fresh());

    $token = app(\App\Ark\Operations\Payments\CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;

    $this->get(route('portal.invoice-pay.show', ['token' => $token]))->assertOk();
    $this->get(route('portal.invoice-pay.show', ['token' => $token]))->assertOk();

    expect(PaymentGatewayAttempt::query()->count())->toBe(0);
});

test('ro 1880 viewing without paying leaves the later invoice collectible', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalReservationRepairOrder(63878);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields(),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertOk();
    expect(PaymentGatewayAttempt::query()->count())->toBe(0);

    RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->update(['unit_price_cents' => 55378]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    Carbon::setTestNow(now()->addDays(9));

    $repairOrder->refresh();
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    issueFinalInvoiceFor($repairOrder->fresh());

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-payment-workspace-open', false)
        ->assertSee('>External Card</button>', false);

    $due = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    expect($due)->toBe(55378);

    $this->patch(route('operations.repair-orders.payment.update', $repairOrder->fresh()), [
        'amount' => '553.78',
        'payment_method' => 'card',
        'reference' => 'Square independently',
        'worksheet_idempotency_key' => (string) Str::uuid(),
        'lock_version' => $repairOrder->fresh()->lock_version,
    ])->assertRedirect();

    expect($repairOrder->fresh()->balanceDue()->balanceDueCents)->toBe(0)
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->where('entry_type', LedgerEntryType::Payment)->count())->toBe(1)
        ->and(PaymentGatewayAttempt::query()->count())->toBe(0);

    Carbon::setTestNow();
});

test('explicit portal deposit submission reserves once and resumes the same attempt', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $concern, $plain] = portalReservationRepairOrder();

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields(),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    $approval = ApprovalEvent::query()->sole();

    $first = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $second = $this->postJson(route('portal.estimates.deposits.store', ['token' => $plain]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    expect($second->json('attempt.id'))->toBe($first->json('attempt.id'))
        ->and(PaymentGatewayAttempt::query()->count())->toBe(1)
        ->and(PaymentGatewayAttempt::query()->sole()->status)->toBe(PaymentGatewayAttemptStatus::Pending);
});

test('legacy recovery is dry-run by default and preserves uncertain provider attempts', function () {
    [$repairOrder] = portalReservationRepairOrder();

    $unsubmitted = PaymentGatewayAttempt::query()->create([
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

    $uncertain = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Square,
        'capture_surface' => PaymentCaptureSurface::Portal,
        'amount_cents' => 1000,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'square_payment_id' => 'pay_uncertain',
        'initiated_at' => now()->subDays(9),
    ]);

    $this->artisan('payments:recover-unsubmitted-portal-attempts')
        ->assertSuccessful();

    expect($unsubmitted->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and($uncertain->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending);

    $this->artisan('payments:recover-unsubmitted-portal-attempts', ['--execute' => true])
        ->assertFailed();

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $unsubmitted->id,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'submission_state=initiated and submitted_at is empty',
        '--reason' => 'Released unsubmitted portal reservation after explicit recovery.',
    ])->assertSuccessful();

    expect($unsubmitted->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Canceled)
        ->and($unsubmitted->fresh()->recovery_previous_status)->toBe(PaymentGatewayAttemptStatus::Pending->value)
        ->and($unsubmitted->fresh()->recovery_resulting_status)->toBe(PaymentGatewayAttemptStatus::Canceled->value)
        ->and($unsubmitted->fresh()->recovered_by)->toBe(auth()->id())
        ->and($unsubmitted->fresh()->recovery_evidence)->toBe('submission_state=initiated and submitted_at is empty')
        ->and($uncertain->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending)
        ->and(app(PortalPaymentAttemptClassifier::class)->classify($uncertain->fresh())['releasable'])->toBeFalse();

    $this->artisan('payments:recover-unsubmitted-portal-attempts', [
        '--execute' => true,
        '--attempt' => $unsubmitted->id,
        '--actor' => (string) auth()->id(),
        '--evidence' => 'submission_state=initiated and submitted_at is empty',
        '--reason' => 'Released unsubmitted portal reservation after explicit recovery.',
    ])->assertSuccessful();

    expect($unsubmitted->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Canceled);
});

test('staff recovery requires confirmation and cannot release an uncertain attempt', function () {
    [$repairOrder] = portalReservationRepairOrder();

    $unsubmitted = PaymentGatewayAttempt::query()->create([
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

    $uncertain = PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Square,
        'capture_surface' => PaymentCaptureSurface::Portal,
        'amount_cents' => 2500,
        'currency' => 'USD',
        'public_id' => (string) Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'square_checkout_id' => 'chk_uncertain',
        'initiated_at' => now(),
    ]);

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('data-payment-reservation', false)
        ->assertSee('Payment in progress or pending verification');

    $this->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
        'attempt_id' => $unsubmitted->id,
    ])->assertSessionHasErrors(['recovery_evidence', 'recovery_reason']);

    $this->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
        'attempt_id' => $uncertain->id,
        'recovery_evidence' => 'staff confirmation only',
        'recovery_reason' => 'Attempted recovery of an uncertain hold.',
    ])->assertStatus(422);

    $this->post(route('operations.repair-orders.portal-payment-recovery', $repairOrder), [
        'attempt_id' => $unsubmitted->id,
        'recovery_evidence' => 'submission_state=initiated and submitted_at is empty',
        'recovery_reason' => 'Released unsubmitted portal reservation after staff review.',
    ])->assertRedirect();

    expect($unsubmitted->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Canceled)
        ->and($uncertain->fresh()->status)->toBe(PaymentGatewayAttemptStatus::Pending);
});
