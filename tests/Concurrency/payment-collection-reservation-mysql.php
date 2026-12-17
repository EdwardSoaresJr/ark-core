<?php

/**
 * Real concurrent MySQL proof for shared collectible-amount reservation.
 * Run from the Core remediation worktree after the isolated database exists.
 */

use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\PaymentGateway;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mysql') {
    fwrite(STDERR, "This proof requires MySQL.\n");
    exit(2);
}

require_once __DIR__.'/../Support/FinancialCloseout.php';

$repairOrder = repairOrderWithSuggestedPartDeposit();
$allowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($repairOrder);
if ($allowed < 2) {
    fwrite(STDERR, "Fixture has no collectible deposit.\n");
    exit(2);
}

$barrier = sys_get_temp_dir().'/ark-pay-reservation-'.getmypid();
@unlink($barrier);
DB::disconnect();

$workers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === -1) {
        fwrite(STDERR, "Unable to fork.\n");
        exit(2);
    }
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        file_put_contents($barrier.'.conn.'.$i, (string) DB::selectOne('select connection_id() as id')->id);
        while (! is_file($barrier)) {
            usleep(1000);
        }
        try {
            $seen = DB::transaction(function () use ($repairOrder): int {
                app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->lock(
                    RepairOrder::query()->findOrFail($repairOrder->id),
                );

                return app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
                    ->remainingAllowedDepositCents(RepairOrder::query()->findOrFail($repairOrder->id));
            });
            file_put_contents($barrier.'.seen.'.$i, (string) $seen);
            app(RecordLedgerEntryAction::class)->recordDeposit(
                RepairOrder::query()->findOrFail($repairOrder->id),
                $allowed,
                PaymentMethod::Cash,
                reference: 'concurrent-'.$i,
            );
            file_put_contents($barrier.'.'.$i, 'ok');
        } catch (Throwable $exception) {
            file_put_contents($barrier.'.'.$i, 'rejected '.$exception->getMessage());
        }
        exit(0);
    }
    $workers[] = $pid;
}

file_put_contents($barrier, 'go');
foreach ($workers as $pid) {
    pcntl_waitpid($pid, $status);
}

$results = [
    trim((string) @file_get_contents($barrier.'.0')),
    trim((string) @file_get_contents($barrier.'.1')),
];
$recorded = (int) $repairOrder->fresh()->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents');
$successes = count(array_filter($results, fn (string $result): bool => $result === 'ok'));

echo 'connections '.trim((string) @file_get_contents($barrier.'.conn.0')).' '.trim((string) @file_get_contents($barrier.'.conn.1')).PHP_EOL;
echo 'seen '.trim((string) @file_get_contents($barrier.'.seen.0')).' '.trim((string) @file_get_contents($barrier.'.seen.1')).PHP_EOL;
echo json_encode([
    'case' => 'same_amount_cash_deposits',
    'allowed_cents' => $allowed,
    'results' => $results,
    'successes' => $successes,
    'recorded_cents' => $recorded,
], JSON_THROW_ON_ERROR).PHP_EOL;

$ok = $successes === 1 && $recorded === $allowed;

$invoiceOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($invoiceOrder);
$due = $invoiceOrder->fresh()->balanceDue()->balanceDueCents;
$invoiceBarrier = $barrier.'-invoice';
DB::disconnect();
$invoiceWorkers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        while (! is_file($invoiceBarrier)) {
            usleep(1000);
        }
        try {
            app(RecordLedgerEntryAction::class)->recordPayment(
                RepairOrder::query()->findOrFail($invoiceOrder->id),
                $due,
                PaymentMethod::Cash,
                reference: 'invoice-'.$i,
            );
            file_put_contents($invoiceBarrier.'.'.$i, 'ok');
        } catch (Throwable $exception) {
            file_put_contents($invoiceBarrier.'.'.$i, 'rejected '.$exception->getMessage());
        }
        exit(0);
    }
    $invoiceWorkers[] = $pid;
}
file_put_contents($invoiceBarrier, 'go');
foreach ($invoiceWorkers as $pid) {
    pcntl_waitpid($pid, $status);
}
$invoiceResults = [
    trim((string) @file_get_contents($invoiceBarrier.'.0')),
    trim((string) @file_get_contents($invoiceBarrier.'.1')),
];
$invoiceRecorded = (int) $invoiceOrder->fresh()->ledgerEntries()->where('entry_type', 'payment')->sum('amount_cents');
$invoiceSuccesses = count(array_filter($invoiceResults, fn (string $result): bool => $result === 'ok'));
echo json_encode([
    'case' => 'same_amount_invoice_payments',
    'due_cents' => $due,
    'results' => $invoiceResults,
    'successes' => $invoiceSuccesses,
    'recorded_cents' => $invoiceRecorded,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $invoiceSuccesses === 1 && $invoiceRecorded === $due;

$cardOrder = repairOrderWithSuggestedPartDeposit();
$cardAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($cardOrder);
PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $cardOrder->id,
    'customer_id' => $cardOrder->customer_id,
    'amount_cents' => $cardAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.str()->uuid(),
    'provider' => 'square',
    'initiated_at' => now(),
]);
$cashRejected = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($cardOrder->fresh(), $cardAllowed, PaymentMethod::Cash);
} catch (Throwable) {
    $cashRejected = true;
}
echo json_encode([
    'case' => 'pending_square_blocks_cash',
    'cash_rejected' => $cashRejected,
    'recorded_cents' => (int) $cardOrder->fresh()->ledgerEntries()->sum('amount_cents'),
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $cashRejected && (int) $cardOrder->fresh()->ledgerEntries()->sum('amount_cents') === 0;

$portalOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($portalOrder);
$portalDue = $portalOrder->fresh()->balanceDue()->balanceDueCents;
PaymentGatewayAttempt::query()->create([
    'repair_order_id' => $portalOrder->id,
    'customer_id' => $portalOrder->customer_id,
    'gateway' => PaymentGateway::Managed,
    'capture_surface' => \App\Ark\Operations\Payments\PaymentCaptureSurface::Portal,
    'amount_cents' => $portalDue,
    'currency' => 'USD',
    'public_id' => (string) str()->uuid(),
    'idempotency_key' => (string) str()->uuid(),
    'status' => PaymentGatewayAttemptStatus::Pending,
    'initiated_at' => now(),
]);
$staffRejected = false;
try {
    app(RecordLedgerEntryAction::class)->recordPayment($portalOrder->fresh(), $portalDue, PaymentMethod::Cash);
} catch (Throwable) {
    $staffRejected = true;
}
echo json_encode([
    'case' => 'pending_portal_blocks_staff_cash',
    'staff_rejected' => $staffRejected,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $staffRejected;

$pairOrder = repairOrderWithSuggestedPartDeposit();
$pairAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($pairOrder);
$pairBarrier = $barrier.'-pair';
DB::disconnect();
$pairWorkers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        while (! is_file($pairBarrier)) {
            usleep(1000);
        }
        try {
            app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->transaction(function () use ($pairOrder, $pairAllowed, $i): void {
                app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->lock(
                    RepairOrder::query()->findOrFail($pairOrder->id),
                );
                app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->assertAvailable(
                    RepairOrder::query()->findOrFail($pairOrder->id),
                    $pairAllowed,
                    'deposit',
                );
                PaymentCaptureAttempt::query()->create([
                    'public_id' => (string) str()->uuid(),
                    'repair_order_id' => $pairOrder->id,
                    'customer_id' => $pairOrder->customer_id,
                    'amount_cents' => $pairAllowed,
                    'currency' => 'USD',
                    'context_kind' => PaymentCaptureContextKind::Deposit,
                    'capture_method' => PaymentCaptureMethod::Keyed,
                    'status' => PaymentCaptureAttemptStatus::Pending,
                    'idempotency_key' => 'core-'.str()->uuid(),
                    'provider' => $i === 0 ? 'square' : 'forward',
                    'initiated_at' => now(),
                ]);
            });
            file_put_contents($pairBarrier.'.'.$i, 'ok');
        } catch (Throwable $exception) {
            file_put_contents($pairBarrier.'.'.$i, 'rejected '.$exception->getMessage());
        }
        exit(0);
    }
    $pairWorkers[] = $pid;
}
file_put_contents($pairBarrier, 'go');
foreach ($pairWorkers as $pid) {
    pcntl_waitpid($pid, $status);
}
$pairResults = [
    trim((string) @file_get_contents($pairBarrier.'.0')),
    trim((string) @file_get_contents($pairBarrier.'.1')),
];
$pairSuccesses = count(array_filter($pairResults, fn (string $result): bool => $result === 'ok'));
$pairReserved = PaymentCaptureAttempt::query()->where('repair_order_id', $pairOrder->id)->count();
echo json_encode([
    'case' => 'square_and_forward_competing_reservations',
    'results' => $pairResults,
    'successes' => $pairSuccesses,
    'attempts' => $pairReserved,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $pairSuccesses === 1 && $pairReserved === 1;

$replay = repairOrderWithSuggestedPartDeposit();
$replayAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($replay);
$replayKey = 'core-'.str()->uuid();
PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $replay->id,
    'customer_id' => $replay->customer_id,
    'amount_cents' => $replayAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => $replayKey,
    'provider' => 'square',
    'initiated_at' => now(),
]);
$replayRejected = false;
try {
    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) str()->uuid(),
        'repair_order_id' => $replay->id,
        'customer_id' => $replay->customer_id,
        'amount_cents' => $replayAllowed,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::Pending,
        'idempotency_key' => $replayKey,
        'provider' => 'square',
        'initiated_at' => now(),
    ]);
} catch (Throwable) {
    $replayRejected = true;
}
echo json_encode([
    'case' => 'same_idempotency_key_replay',
    'duplicate_rejected' => $replayRejected,
    'attempts' => PaymentCaptureAttempt::query()->where('repair_order_id', $replay->id)->count(),
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $replayRejected && PaymentCaptureAttempt::query()->where('repair_order_id', $replay->id)->count() === 1;

$uncertain = repairOrderWithSuggestedPartDeposit();
$uncertainAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($uncertain);
PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $uncertain->id,
    'customer_id' => $uncertain->customer_id,
    'amount_cents' => $uncertainAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::ReconciliationRequired,
    'idempotency_key' => 'core-'.str()->uuid(),
    'provider' => 'forward',
    'initiated_at' => now(),
]);
$uncertainRejected = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($uncertain->fresh(), $uncertainAllowed, PaymentMethod::Cash);
} catch (Throwable) {
    $uncertainRejected = true;
}
echo json_encode([
    'case' => 'uncertain_forward_holds_capacity',
    'cash_rejected' => $uncertainRejected,
    'recorded_cents' => (int) $uncertain->fresh()->ledgerEntries()->sum('amount_cents'),
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $uncertainRejected;

$declined = repairOrderWithSuggestedPartDeposit();
$declinedAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($declined);
$declinedAttempt = PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $declined->id,
    'customer_id' => $declined->customer_id,
    'amount_cents' => $declinedAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Failed,
    'idempotency_key' => 'core-'.str()->uuid(),
    'provider' => 'square',
    'initiated_at' => now(),
    'completed_at' => now(),
]);
$retry = app(RecordLedgerEntryAction::class)->recordDeposit($declined->fresh(), $declinedAllowed, PaymentMethod::Cash);
echo json_encode([
    'case' => 'definitive_decline_then_retry',
    'recorded_cents' => $retry->amount_cents,
    'attempt' => $declinedAttempt->status->value,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $retry->amount_cents === $declinedAllowed;

$refundOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($refundOrder);
$refundDue = $refundOrder->fresh()->balanceDue()->balanceDueCents;
app(RecordLedgerEntryAction::class)->recordPayment($refundOrder->fresh(), $refundDue, PaymentMethod::Cash);
app(RecordLedgerEntryAction::class)->recordRefund($refundOrder->fresh(), $refundDue);
$restored = $refundOrder->fresh()->balanceDue()->balanceDueCents;
$again = app(RecordLedgerEntryAction::class)->recordPayment($refundOrder->fresh(), $restored, PaymentMethod::Cash);
echo json_encode([
    'case' => 'refund_restores_invoice_collection',
    'restored_due_cents' => $restored,
    'recollected_cents' => $again[0]->amount_cents,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $restored === $refundDue && $again[0]->amount_cents === $refundDue;

$voidOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($voidOrder);
$voidDue = $voidOrder->fresh()->balanceDue()->balanceDueCents;
$voidEntries = app(RecordLedgerEntryAction::class)->recordPayment($voidOrder->fresh(), $voidDue, PaymentMethod::Cash);
app(\App\Ark\Operations\Financial\VoidLedgerEntryAction::class)->execute($voidEntries[0]);
$voidRestored = $voidOrder->fresh()->balanceDue()->balanceDueCents;
echo json_encode([
    'case' => 'void_restores_invoice_collection',
    'restored_due_cents' => $voidRestored,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $voidRestored === $voidDue;

$firstShop = repairOrderWithSuggestedPartDeposit();
$secondShop = repairOrderWithSuggestedPartDeposit();
$overlapAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($firstShop);
PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $firstShop->id,
    'customer_id' => $firstShop->customer_id,
    'amount_cents' => $overlapAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-shared-local-'.bin2hex(random_bytes(4)),
    'provider' => 'square',
    'initiated_at' => now(),
]);
$other = app(RecordLedgerEntryAction::class)->recordDeposit($secondShop->fresh(), min(200, $overlapAllowed), PaymentMethod::Cash);
echo json_encode([
    'case' => 'reservation_stays_on_owning_repair_order',
    'other_recorded_cents' => $other->amount_cents,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $other->repair_order_id === $secondShop->id;

$timeoutOrder = repairOrderWithSuggestedPartDeposit();
$timeoutAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($timeoutOrder);
$timeoutPublicId = (string) str()->uuid();
$timeoutAttempt = PaymentCaptureAttempt::query()->create([
    'public_id' => $timeoutPublicId,
    'repair_order_id' => $timeoutOrder->id,
    'customer_id' => $timeoutOrder->customer_id,
    'amount_cents' => $timeoutAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$timeoutPublicId,
    'provider' => 'forward',
    'initiated_at' => now(),
]);
$timeoutBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($timeoutOrder->fresh(), $timeoutAllowed, PaymentMethod::Cash);
} catch (Throwable) {
    $timeoutBlocked = true;
}
$timeoutAttempt->forceFill([
    'status' => PaymentCaptureAttemptStatus::ReconciliationRequired,
    'failure_reason' => 'processor_timeout',
])->save();
$timeoutStillBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($timeoutOrder->fresh(), $timeoutAllowed, PaymentMethod::Cash);
} catch (Throwable) {
    $timeoutStillBlocked = true;
}
$timeoutSettled = app(\App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction::class)->apply($timeoutAttempt->fresh(), [
    'status' => 'succeeded',
    'capture_id' => (string) str()->uuid(),
    'provider' => 'forward',
    'provider_payment_id' => 'fwd_timeout_later_'.$timeoutPublicId,
    'amount_cents' => $timeoutAllowed,
]);
app(\App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction::class)->apply($timeoutSettled->fresh(), [
    'status' => 'succeeded',
    'capture_id' => $timeoutSettled->cloud_capture_id,
    'provider' => 'forward',
    'provider_payment_id' => 'fwd_timeout_later_'.$timeoutPublicId,
    'amount_cents' => $timeoutAllowed,
]);
$timeoutLedger = (int) $timeoutOrder->fresh()->ledgerEntries()->where('entry_type', 'deposit')->count();
$timeoutRecorded = (int) $timeoutOrder->fresh()->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents');
echo json_encode([
    'case' => 'processor_timeout_then_eventual_success',
    'blocked_while_pending' => $timeoutBlocked,
    'blocked_while_uncertain' => $timeoutStillBlocked,
    'status' => $timeoutSettled->fresh()->status->value,
    'ledger_rows' => $timeoutLedger,
    'recorded_cents' => $timeoutRecorded,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $timeoutBlocked && $timeoutStillBlocked && $timeoutLedger === 1 && $timeoutRecorded === $timeoutAllowed;

$persistOrder = repairOrderWithSuggestedPartDeposit();
$persistAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($persistOrder);
PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $persistOrder->id,
    'customer_id' => $persistOrder->customer_id,
    'amount_cents' => $persistAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Succeeded,
    'idempotency_key' => 'core-'.str()->uuid(),
    'provider' => 'square',
    'provider_payment_id' => 'sq_unposted_'.bin2hex(random_bytes(3)),
    'initiated_at' => now(),
]);
$persistBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($persistOrder->fresh(), $persistAllowed, PaymentMethod::Cash);
} catch (Throwable) {
    $persistBlocked = true;
}
echo json_encode([
    'case' => 'processor_success_before_local_persistence',
    'cash_rejected' => $persistBlocked,
    'recorded_cents' => (int) $persistOrder->fresh()->ledgerEntries()->sum('amount_cents'),
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $persistBlocked && (int) $persistOrder->fresh()->ledgerEntries()->sum('amount_cents') === 0;

$orderMismatch = repairOrderWithSuggestedPartDeposit();
$orderAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($orderMismatch);
$orderPublicId = (string) str()->uuid();
$orderAttempt = PaymentCaptureAttempt::query()->create([
    'public_id' => $orderPublicId,
    'repair_order_id' => $orderMismatch->id,
    'customer_id' => $orderMismatch->customer_id,
    'amount_cents' => $orderAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$orderPublicId,
    'provider' => 'square',
    'initiated_at' => now(),
]);
$lateFailure = app(\App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction::class)->apply($orderAttempt->fresh(), [
    'status' => 'failed',
    'provider' => 'square',
    'reason_code' => 'declined',
]);
$afterFailure = app(RecordLedgerEntryAction::class)->recordDeposit($orderMismatch->fresh(), $orderAllowed, PaymentMethod::Cash);
$lateSuccess = app(\App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction::class)->apply($lateFailure->fresh(), [
    'status' => 'succeeded',
    'capture_id' => (string) str()->uuid(),
    'provider' => 'square',
    'provider_payment_id' => 'sq_late_'.$orderPublicId,
    'amount_cents' => $orderAllowed,
]);
$lateLedger = (int) $orderMismatch->fresh()->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents');
echo json_encode([
    'case' => 'out_of_order_failure_then_late_success',
    'status_after_failure' => $lateFailure->status->value,
    'cash_after_failure_cents' => $afterFailure->amount_cents,
    'status_after_late_success' => $lateSuccess->status->value,
    'recorded_cents' => $lateLedger,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok
    && $lateFailure->status === PaymentCaptureAttemptStatus::Failed
    && $lateSuccess->status === PaymentCaptureAttemptStatus::ReconciliationRequired
    && $lateSuccess->ledger_entry_id === null
    && $lateLedger === $orderAllowed;

$differentKeys = repairOrderWithSuggestedPartDeposit();
$differentAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($differentKeys);
$differentBarrier = $barrier.'-keys';
DB::disconnect();
$differentWorkers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        while (! is_file($differentBarrier)) {
            usleep(1000);
        }
        try {
            app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->transaction(function () use ($differentKeys, $differentAllowed, $i): void {
                app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->lock(
                    RepairOrder::query()->findOrFail($differentKeys->id),
                );
                app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->assertAvailable(
                    RepairOrder::query()->findOrFail($differentKeys->id),
                    $differentAllowed,
                    'deposit',
                );
                PaymentCaptureAttempt::query()->create([
                    'public_id' => (string) str()->uuid(),
                    'repair_order_id' => $differentKeys->id,
                    'customer_id' => $differentKeys->customer_id,
                    'amount_cents' => $differentAllowed,
                    'currency' => 'USD',
                    'context_kind' => PaymentCaptureContextKind::Deposit,
                    'capture_method' => PaymentCaptureMethod::Keyed,
                    'status' => PaymentCaptureAttemptStatus::Pending,
                    'idempotency_key' => 'core-distinct-'.$i.'-'.bin2hex(random_bytes(4)),
                    'provider' => 'square',
                    'initiated_at' => now(),
                ]);
            });
            file_put_contents($differentBarrier.'.'.$i, 'ok');
        } catch (Throwable $exception) {
            file_put_contents($differentBarrier.'.'.$i, 'rejected '.$exception->getMessage());
        }
        exit(0);
    }
    $differentWorkers[] = $pid;
}
file_put_contents($differentBarrier, 'go');
foreach ($differentWorkers as $pid) {
    pcntl_waitpid($pid, $status);
}
$differentResults = [
    trim((string) @file_get_contents($differentBarrier.'.0')),
    trim((string) @file_get_contents($differentBarrier.'.1')),
];
$differentSuccesses = count(array_filter($differentResults, fn (string $result): bool => $result === 'ok'));
$differentAttempts = PaymentCaptureAttempt::query()->where('repair_order_id', $differentKeys->id)->count();
echo json_encode([
    'case' => 'different_idempotency_keys_same_provider',
    'results' => $differentResults,
    'successes' => $differentSuccesses,
    'attempts' => $differentAttempts,
], JSON_THROW_ON_ERROR).PHP_EOL;
$ok = $ok && $differentSuccesses === 1 && $differentAttempts === 1;

exit($ok ? 0 : 1);
