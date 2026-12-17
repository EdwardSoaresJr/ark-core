<?php

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\CreateCustomerPayTokenAction;
use App\Ark\Operations\Financial\RepairOrderFinancialPresenter;
use App\Ark\Operations\Payments\PaymentGateway;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\RepairOrderLedgerDepositRecorder;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
});

function reservationDepositAttempt($repairOrder, int $amountCents, PaymentCaptureAttemptStatus $status = PaymentCaptureAttemptStatus::Pending): PaymentCaptureAttempt
{
    return PaymentCaptureAttempt::query()->create([
        'public_id' => (string) str()->uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => $amountCents,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => $status,
        'idempotency_key' => 'core-'.str()->uuid(),
        'initiated_at' => now(),
    ]);
}

test('an in-flight capture reserves deposit capacity from a later cash collection', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder);
    expect($allowed)->toBeGreaterThan(0);

    reservationDepositAttempt($repairOrder, $allowed);

    expect(fn () => app(RepairOrderLedgerDepositRecorder::class)->record(
        $repairOrder->fresh(),
        $allowed,
        PaymentMethod::Cash,
    ))->toThrow(RuntimeException::class);

    expect($repairOrder->fresh()->ledgerEntries()->count())->toBe(0);
});

test('a definitive decline releases the reservation for a retry', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder);
    $attempt = reservationDepositAttempt($repairOrder, $allowed);
    $attempt->forceFill([
        'status' => PaymentCaptureAttemptStatus::Failed,
        'completed_at' => now(),
    ])->save();

    $entry = app(RepairOrderLedgerDepositRecorder::class)->record(
        $repairOrder->fresh(),
        min(200, $allowed),
        PaymentMethod::Cash,
    );

    expect($entry->amount_cents)->toBe(min(200, $allowed));
});

test('an uncertain capture keeps the reservation', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder);
    reservationDepositAttempt($repairOrder, $allowed, PaymentCaptureAttemptStatus::ReconciliationRequired);

    expect(app(RepairOrderCollectionReservation::class)->availableCents($repairOrder, 'deposit'))->toBe(0);
});

test('reservations stay on the repair order that owns them', function () {
    $first = repairOrderWithSuggestedPartDeposit();
    $second = repairOrderWithSuggestedPartDeposit();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($first);
    reservationDepositAttempt($first, $allowed);

    $entry = app(RepairOrderLedgerDepositRecorder::class)->record(
        $second->fresh(),
        min(200, $allowed),
        PaymentMethod::Cash,
    );

    expect($entry->repair_order_id)->toBe($second->id);
});

test('a pending portal attempt blocks a second invoice collection', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $due = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    expect($due)->toBeGreaterThan(0);

    PaymentGatewayAttempt::query()->create([
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'gateway' => PaymentGateway::Managed,
        'capture_surface' => \App\Ark\Operations\Payments\PaymentCaptureSurface::Portal,
        'amount_cents' => $due,
        'currency' => 'USD',
        'public_id' => (string) str()->uuid(),
        'idempotency_key' => (string) str()->uuid(),
        'status' => PaymentGatewayAttemptStatus::Pending,
        'initiated_at' => now(),
    ]);

    expect(fn () => app(RecordLedgerEntryAction::class)->recordPayment(
        $repairOrder->fresh(),
        $due,
        PaymentMethod::Cash,
    ))->toThrow(RuntimeException::class);
});

test('an in-flight reservation hides collection and caps the displayed limit', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder);
    reservationDepositAttempt($repairOrder, $allowed);

    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    );

    expect($presenter['canRecordManualDeposit'])->toBeFalse()
        ->and($presenter['canTakePaymentCapture'])->toBeFalse()
        ->and($presenter['depositBlockingReason'])->toBe('A payment is already in progress.');
});

test('reducing a line while a card payment is unresolved is refused with review guidance', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $line = $repairOrder->lines()->where('type', 'part')->firstOrFail();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder);
    reservationDepositAttempt($repairOrder, $allowed);
    $manager = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($manager)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $line->repair_order_concern_id,
            'type' => $line->type->value,
            'description' => $line->description,
            'quantity' => '1.00',
            'unit_price' => '1.00',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('line');

    expect((int) $line->fresh()->unit_price_cents)->toBe(10000)
        ->and(session('errors')->first('line'))->toContain('Open the payment panel');
});

test('a line description can change while a card payment is unresolved', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $line = $repairOrder->lines()->where('type', 'part')->firstOrFail();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder);
    reservationDepositAttempt($repairOrder, $allowed);

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value))
        ->patch(route('operations.repair-orders.lines.update', [$repairOrder, $line]), [
            'repair_order_concern_id' => $line->repair_order_concern_id,
            'type' => $line->type->value,
            'description' => 'Brake pads, noted',
            'quantity' => '1.00',
            'unit_price' => '100.00',
        ])
        ->assertRedirect();

    expect($line->fresh()->description)->toBe('Brake pads, noted');
});

test('a customer receipt is available only after the payment is persisted', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $token = app(CreateCustomerPayTokenAction::class)
        ->execute($repairOrder->fresh(), $repairOrder->fresh()->estimateDocuments()->latest('id')->first())
        ->plainToken;

    $this->get(route('portal.invoice-pay.receipt', ['token' => $token]))->assertNotFound();

    app(\App\Ark\Operations\Financial\RecordRepairOrderCustomerPaymentReceiptAction::class)->execute(
        $repairOrder->fresh(),
        $repairOrder->fresh()->balanceDue()->balanceDueCents,
        PaymentMethod::Card,
        (string) str()->uuid(),
        'payment',
    );

    $this->get(route('portal.invoice-pay.receipt', ['token' => $token]))
        ->assertOk()
        ->assertSee('Payment receipt')
        ->assertSee('Repair order #'.$repairOrder->repair_order_id);
});
