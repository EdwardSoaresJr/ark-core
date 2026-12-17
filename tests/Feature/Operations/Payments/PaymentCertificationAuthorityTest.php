<?php

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard;
use App\Ark\Operations\Financial\RepairOrderFinancialPresenter;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
});

test('a paid invoice does not instruct staff to collect another payment', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    payRepairOrderInFull($repairOrder);

    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    );

    expect($presenter['canRecordPayment'])->toBeFalse()
        ->and($presenter['canTakePaymentCapture'])->toBeFalse()
        ->and($presenter['paymentWorkspaceLabel'])->toBe('')
        ->and($presenter['paymentBlockingReason'])->toBe('This invoice is paid in full.')
        ->and($presenter['depositBlockingReason'])->toBeNull();

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('This invoice is paid in full.')
        ->assertDontSee('Use Pay invoice for settlement, not deposits.')
        ->assertDontSee('data-payment-workspace-open', false);
});

test('a partially paid invoice keeps Pay invoice and caps the workspace at the settlement balance', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $due = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    app(RecordLedgerEntryAction::class)->recordPayment(
        $repairOrder->fresh(),
        (int) floor($due / 2),
        PaymentMethod::Cash,
    );

    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    );

    expect($presenter['canRecordPayment'])->toBeTrue()
        ->and($presenter['paymentWorkspaceLabel'])->toBe('Pay invoice')
        ->and($presenter['settlementBalanceDueDecimal'])->not->toBe('');

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('Pay invoice')
        ->assertSee('data-payment-workspace-max="'.$presenter['settlementBalanceDueDecimal'].'"', false);
});

test('covered authorized work hides Collect deposit when nothing remains to collect', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $guard = app(RepairOrderDepositRecordingGuard::class);
    $allowed = $guard->remainingAllowedDepositCents($repairOrder);

    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        $allowed,
        PaymentMethod::Cash,
    );

    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    );

    expect($guard->remainingAllowedDepositCents($repairOrder->fresh()))->toBe(0)
        ->and($presenter['canRecordManualDeposit'])->toBeFalse()
        ->and($presenter['canTakePaymentCapture'])->toBeFalse()
        ->and($presenter['paymentWorkspaceLabel'])->toBe('');

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('Deposit on file')
        ->assertDontSee('Collect deposit / advance');
});

test('satisfied suggested deposit still allows an additional advance toward authorized work', function () {
    $repairOrder = repairOrderWithSuggestedPartDeposit();
    $guard = app(RepairOrderDepositRecordingGuard::class);
    $suggested = $guard->remainingSuggestedDepositCents($repairOrder);

    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder,
        $suggested,
        PaymentMethod::Cash,
    );

    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    );

    expect($guard->remainingSuggestedDepositCents($repairOrder->fresh()))->toBe(0)
        ->and($guard->remainingAllowedDepositCents($repairOrder->fresh()))->toBeGreaterThan(0)
        ->and($presenter['canTakePaymentCapture'])->toBeTrue()
        ->and($presenter['paymentWorkspaceLabel'])->toBe('Collect deposit / advance');
});
