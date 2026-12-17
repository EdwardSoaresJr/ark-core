<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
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
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLedgerDepositRecorder;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\RepairOrderWorkGroup;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
});

if (! function_exists('repairOrderForCustomerAuthorization')) {
    /**
     * @return array{0: RepairOrder, 1: RepairOrderConcern, 2: RepairOrderConcern}
     */
    function repairOrderForCustomerAuthorization(): array
    {
        $customer = Customer::query()->create([
            'first_name' => 'Morgan',
            'last_name' => 'Brown',
            'phone' => '555-0144',
            'customer_type' => 'Retail',
        ]);

        $vehicle = Vehicle::query()->create([
            'customer_id' => $customer->id,
            'year' => 2013,
            'make' => 'Chevrolet',
            'model' => 'Tahoe',
        ]);

        $repairOrder = RepairOrder::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => RepairOrderStatus::WaitingApproval,
            'concern_summary' => 'A/C not cold',
        ]);

        $recommendedConcern = RepairOrderConcern::query()->create([
            'repair_order_id' => $repairOrder->id,
            'summary' => 'A/C not cold',
            'disposition' => RepairOrderConcernDisposition::Recommended,
            'position' => 1,
        ]);

        $approvedConcern = RepairOrderConcern::query()->create([
            'repair_order_id' => $repairOrder->id,
            'summary' => 'Prior approved brake work',
            'disposition' => RepairOrderConcernDisposition::Approved,
            'position' => 2,
        ]);

        RepairOrderLine::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $recommendedConcern->id,
            'type' => RepairOrderLineType::Labor,
            'description' => 'A/C performance diagnostic',
            'quantity' => '1.00',
            'unit_price_cents' => 15593,
        ]);

        RepairOrderLine::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $approvedConcern->id,
            'type' => RepairOrderLineType::Labor,
            'description' => 'Brake inspection',
            'quantity' => '1.00',
            'unit_price_cents' => 9900,
        ]);

        return [$repairOrder->fresh(['customer', 'concerns.lines']), $recommendedConcern, $approvedConcern];
    }
}

if (! function_exists('moveScopeSourceRepairOrder')) {
    /**
     * @return array{0: RepairOrder, 1: RepairOrderConcern, 2: RepairOrderConcern, 3: RepairOrderLine}
     */
    function moveScopeSourceRepairOrder(
        RepairOrderStatus $status = RepairOrderStatus::WaitingApproval,
        RepairOrderConcernDisposition $movedDisposition = RepairOrderConcernDisposition::Recommended,
    ): array {
        $customer = Customer::query()->create([
            'first_name' => 'Scope',
            'last_name' => 'Move',
            'phone' => '555-0144',
        ]);

        $vehicle = Vehicle::query()->create([
            'customer_id' => $customer->id,
            'year' => 2020,
            'make' => 'Toyota',
            'model' => 'Camry',
        ]);

        $repairOrder = RepairOrder::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => $status,
            'concern_summary' => 'Brakes and oil',
            'opened_at' => now(),
            'estimate_version' => 1,
        ]);

        $keep = RepairOrderConcern::query()->create([
            'repair_order_id' => $repairOrder->id,
            'summary' => 'Oil change',
            'disposition' => RepairOrderConcernDisposition::Recommended,
            'position' => 1,
        ]);

        RepairOrderLine::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $keep->id,
            'type' => RepairOrderLineType::Labor,
            'description' => 'Oil service',
            'quantity' => '1.00',
            'unit_price_cents' => 7900,
            'subtotal_cents' => 7900,
            'total_cents' => 7900,
        ]);

        $move = RepairOrderConcern::query()->create([
            'repair_order_id' => $repairOrder->id,
            'summary' => 'Brake noise',
            'disposition' => $movedDisposition,
            'position' => 2,
        ]);

        $workGroup = RepairOrderWorkGroup::query()->create([
            'repair_order_concern_id' => $move->id,
            'title' => 'Replace pads',
            'position' => 1,
        ]);

        $movedLine = RepairOrderLine::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $move->id,
            'repair_order_work_group_id' => $workGroup->id,
            'type' => RepairOrderLineType::Labor,
            'description' => 'Brake pads',
            'quantity' => '1.00',
            'unit_price_cents' => 25000,
            'subtotal_cents' => 25000,
            'total_cents' => 25000,
        ]);

        app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

        return [$repairOrder->fresh(), $keep->fresh(), $move->fresh(), $movedLine->fresh()];
    }
}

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

test('revoking approved work is refused while a card payment is unresolved', function () {
    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();
    $recommendedConcern->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $repairOrder->update(['status' => \App\Ark\Operations\RepairOrders\RepairOrderStatus::Approved]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.authorization.store', $repairOrder), [
            'source' => ApprovalSource::Phone->value,
            'approved_by' => 'Jean-Luc Martin',
            'approved_amount' => '3784.80',
        ])
        ->assertRedirect();

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();
    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($repairOrder->fresh());
    expect($allowed)->toBeGreaterThan(0);
    reservationDepositAttempt($repairOrder, $allowed);

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.authorization.revoke', [$repairOrder, $approval]), [
            'source' => ApprovalSource::Phone->value,
            'revoked_by' => 'Jean-Luc Martin',
            'concern_ids' => [$recommendedConcern->id, $approvedConcern->id],
            'revert_disposition' => RepairOrderConcernDisposition::Recommended->value,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('authorization');

    expect($approval->fresh()->isRevoked())->toBeFalse()
        ->and($approvedConcern->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and(session('errors')->first('authorization'))->toContain('Open the payment panel');
});

test('moving an approved scope is refused while a card payment is unresolved', function () {
    [$source, $keep, $move] = moveScopeSourceRepairOrder(
        \App\Ark\Operations\RepairOrders\RepairOrderStatus::Approved,
        RepairOrderConcernDisposition::Approved,
    );
    $keep->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($source->fresh());

    $allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($source->fresh());
    expect($allowed)->toBeGreaterThan(0);
    reservationDepositAttempt($source, $allowed);

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value))
        ->from(route('operations.repair-orders.show', $source))
        ->post(route('operations.repair-orders.concerns.move-to-new-ro', [$source, $move]), [
            'opened_estimate_version' => $source->estimate_version,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('concern');

    expect($move->fresh()->repair_order_id)->toBe($source->id)
        ->and(session('errors')->first('concern'))->toContain('Open the payment panel');
});
