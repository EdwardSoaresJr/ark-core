<?php

/**
 * Expanded MySQL concurrency acceptance for the reservation candidate.
 * Uses the isolated proof database plus two separate tenant databases.
 */

use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Financial\VoidLedgerEntryAction;
use App\Ark\Operations\Payments\Capture\ApplyPaymentCaptureResultAction;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mysql') {
    fwrite(STDERR, "This proof requires MySQL.\n");
    exit(2);
}

require_once __DIR__.'/../Support/FinancialCloseout.php';

$ok = true;
$report = static function (array $row) use (&$ok): void {
    echo json_encode($row, JSON_THROW_ON_ERROR).PHP_EOL;
};

$beforeIsolation = (string) DB::selectOne('select @@transaction_isolation as iso')->iso;
app(RepairOrderCollectionReservation::class)->transaction(static fn () => true);
$afterIsolation = (string) DB::selectOne('select @@transaction_isolation as iso')->iso;
$report([
    'case' => 'read_committed_restored',
    'before' => $beforeIsolation,
    'after' => $afterIsolation,
]);
$ok = $ok && $beforeIsolation === $afterIsolation;

$penny = repairOrderWithSuggestedPartDeposit();
$pennyAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($penny);
app(RecordLedgerEntryAction::class)->recordDeposit($penny, $pennyAllowed - 1, PaymentMethod::Cash, reference: 'penny-base');
$pennyBarrier = sys_get_temp_dir().'/ark-pay-penny-'.getmypid();
@unlink($pennyBarrier);
DB::disconnect();
$pennyWorkers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        while (! is_file($pennyBarrier)) {
            usleep(1000);
        }
        try {
            app(RecordLedgerEntryAction::class)->recordDeposit(
                RepairOrder::query()->findOrFail($penny->id),
                1,
                PaymentMethod::Cash,
                reference: 'penny-'.$i,
            );
            file_put_contents($pennyBarrier.'.'.$i, 'ok');
        } catch (Throwable $exception) {
            file_put_contents($pennyBarrier.'.'.$i, 'rejected');
        }
        exit(0);
    }
    $pennyWorkers[] = $pid;
}
file_put_contents($pennyBarrier, 'go');
foreach ($pennyWorkers as $pid) {
    pcntl_waitpid($pid, $status);
}
$pennyResults = [
    trim((string) @file_get_contents($pennyBarrier.'.0')),
    trim((string) @file_get_contents($pennyBarrier.'.1')),
];
$pennyRecorded = (int) RepairOrder::query()->findOrFail($penny->id)->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents');
$pennySuccesses = count(array_filter($pennyResults, fn (string $result): bool => $result === 'ok'));
$report([
    'case' => 'penny_boundary_competing_collectors',
    'results' => $pennyResults,
    'successes' => $pennySuccesses,
    'recorded_cents' => $pennyRecorded,
    'allowed_cents' => $pennyAllowed,
]);
$ok = $ok && $pennySuccesses === 1 && $pennyRecorded === $pennyAllowed;

$split = repairOrderWithSuggestedPartDeposit();
$splitAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($split);
$firstPending = (int) floor($splitAllowed / 2);
$secondPending = $splitAllowed - $firstPending;
app(RepairOrderCollectionReservation::class)->transaction(function () use ($split, $firstPending): void {
    app(RepairOrderCollectionReservation::class)->lock(RepairOrder::query()->findOrFail($split->id));
    app(RepairOrderCollectionReservation::class)->assertAvailable(RepairOrder::query()->findOrFail($split->id), $firstPending, 'deposit');
    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) str()->uuid(),
        'repair_order_id' => $split->id,
        'customer_id' => $split->customer_id,
        'amount_cents' => $firstPending,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::Pending,
        'idempotency_key' => 'core-split-a-'.bin2hex(random_bytes(3)),
        'provider' => 'square',
        'initiated_at' => now(),
    ]);
});
$secondAccepted = true;
try {
    app(RepairOrderCollectionReservation::class)->transaction(function () use ($split, $secondPending): void {
        app(RepairOrderCollectionReservation::class)->lock(RepairOrder::query()->findOrFail($split->id));
        app(RepairOrderCollectionReservation::class)->assertAvailable(RepairOrder::query()->findOrFail($split->id), $secondPending, 'deposit');
        PaymentCaptureAttempt::query()->create([
            'public_id' => (string) str()->uuid(),
            'repair_order_id' => $split->id,
            'customer_id' => $split->customer_id,
            'amount_cents' => $secondPending,
            'currency' => 'USD',
            'context_kind' => PaymentCaptureContextKind::Deposit,
            'capture_method' => PaymentCaptureMethod::Keyed,
            'status' => PaymentCaptureAttemptStatus::Pending,
            'idempotency_key' => 'core-split-b-'.bin2hex(random_bytes(3)),
            'provider' => 'forward',
            'initiated_at' => now(),
        ]);
    });
} catch (Throwable) {
    $secondAccepted = false;
}
$overAccepted = true;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($split->fresh(), 1, PaymentMethod::Cash, reference: 'split-over');
} catch (Throwable) {
    $overAccepted = false;
}
$report([
    'case' => 'multiple_pending_different_amounts',
    'first_cents' => $firstPending,
    'second_cents' => $secondPending,
    'second_reserved' => $secondAccepted,
    'extra_cent_accepted' => $overAccepted,
    'reserved_cents' => app(RepairOrderCollectionReservation::class)->reservedCents($split->fresh()),
]);
$ok = $ok && $secondAccepted && ! $overAccepted
    && app(RepairOrderCollectionReservation::class)->reservedCents($split->fresh()) === $splitAllowed;

$invoicePending = repairOrderWithSuggestedPartDeposit();
$invoicePendingAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($invoicePending);
$pendingPublic = (string) str()->uuid();
PaymentCaptureAttempt::query()->create([
    'public_id' => $pendingPublic,
    'repair_order_id' => $invoicePending->id,
    'customer_id' => $invoicePending->customer_id,
    'amount_cents' => $invoicePendingAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$pendingPublic,
    'provider' => 'square',
    'initiated_at' => now(),
]);
issueFinalInvoiceFor($invoicePending);
$dueWhilePending = $invoicePending->fresh()->balanceDue()->balanceDueCents;
$invoiceCashBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordPayment(
        $invoicePending->fresh(),
        $invoicePending->fresh()->balanceDue()->balanceDueCents,
        PaymentMethod::Cash,
        reference: 'invoice-during-pending',
    );
} catch (Throwable) {
    $invoiceCashBlocked = true;
}
$settled = app(ApplyPaymentCaptureResultAction::class)->apply(
    PaymentCaptureAttempt::query()->where('public_id', $pendingPublic)->firstOrFail(),
    [
        'status' => 'succeeded',
        'provider' => 'square',
        'provider_payment_id' => 'sq_invoice_'.$pendingPublic,
        'amount_cents' => $invoicePendingAllowed,
    ],
);
$report([
    'case' => 'invoice_issued_during_pending_deposit',
    'cash_blocked_while_pending' => $invoiceCashBlocked,
    'invoice_due_while_pending_cents' => $dueWhilePending,
    'settlement_status' => $settled->status->value,
    'ledger_cents' => (int) $invoicePending->fresh()->ledgerEntries()->sum('amount_cents'),
    'invoice_due_cents' => $invoicePending->fresh()->balanceDue()->balanceDueCents,
]);
$ok = $ok && $invoiceCashBlocked && $settled->status === PaymentCaptureAttemptStatus::Succeeded
    && (int) $invoicePending->fresh()->ledgerEntries()->sum('amount_cents') === $invoicePendingAllowed;

$reduced = repairOrderWithSuggestedPartDeposit();
$reducedAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($reduced);
$reducedPublic = (string) str()->uuid();
PaymentCaptureAttempt::query()->create([
    'public_id' => $reducedPublic,
    'repair_order_id' => $reduced->id,
    'customer_id' => $reduced->customer_id,
    'amount_cents' => $reducedAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$reducedPublic,
    'provider' => 'square',
    'initiated_at' => now(),
]);
$line = RepairOrderLine::query()->where('repair_order_id', $reduced->id)->where('type', 'part')->firstOrFail();
$reducedCashBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($reduced->fresh(), 1, PaymentMethod::Cash, reference: 'reduced-cash');
} catch (Throwable) {
    $reducedCashBlocked = true;
}
$lineUpdateBlocked = false;
try {
    $actor = \App\Models\User::query()->first() ?? \App\Models\User::factory()->create();
    app(\App\Ark\Operations\RepairOrders\UpdateRepairOrderLine::class)->update($reduced->fresh(), $line->fresh(), [
        'repair_order_concern_id' => $line->repair_order_concern_id,
        'type' => $line->type->value,
        'description' => $line->description,
        'quantity' => $line->quantity,
        'part_cost' => number_format(((int) $line->part_cost_cents) / 100, 2, '.', ''),
        'unit_price' => '1.00',
    ], $actor);
} catch (Throwable) {
    $lineUpdateBlocked = true;
}
$line->forceFill(['unit_price_cents' => 100])->save();
app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->recalculateRepairOrder($reduced->fresh());
$reducedSettled = app(ApplyPaymentCaptureResultAction::class)->apply(
    PaymentCaptureAttempt::query()->where('public_id', $reducedPublic)->firstOrFail(),
    [
        'status' => 'succeeded',
        'provider' => 'square',
        'provider_payment_id' => 'sq_reduced_'.$reducedPublic,
        'amount_cents' => $reducedAllowed,
    ],
);
$report([
    'case' => 'authorized_balance_reduced_during_pending_capture',
    'cash_blocked_while_pending' => $reducedCashBlocked,
    'guarded_line_update_blocked' => $lineUpdateBlocked,
    'settlement_status' => $reducedSettled->status->value,
    'failure_reason' => $reducedSettled->failure_reason,
    'ledger_cents' => (int) $reduced->fresh()->ledgerEntries()->sum('amount_cents'),
    'provider_payment_id_present' => filled($reducedSettled->provider_payment_id),
    'remaining_allowed_after_reduction' => app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
        ->remainingAllowedDepositCents($reduced->fresh()),
]);
$ok = $ok && $reducedCashBlocked && $lineUpdateBlocked
    && $reducedSettled->status === PaymentCaptureAttemptStatus::ReconciliationRequired
    && (int) $reduced->fresh()->ledgerEntries()->sum('amount_cents') === 0
    && filled($reducedSettled->provider_payment_id);

$arOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($arOrder);
$arDue = $arOrder->fresh()->balanceDue()->balanceDueCents;
$invoice = app(\App\Ark\Operations\Financial\BalanceDueCalculator::class)->issuedInvoice($arOrder->fresh());
$arPublic = (string) str()->uuid();
PaymentCaptureAttempt::query()->create([
    'public_id' => $arPublic,
    'repair_order_id' => $arOrder->id,
    'customer_id' => $arOrder->customer_id,
    'amount_cents' => $arDue,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::AccountsReceivable,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$arPublic,
    'provider' => 'square',
    'initiated_at' => now(),
    'allocation_plan' => [
        'allocations' => [
            ['invoice_id' => $invoice->id, 'amount_cents' => $arDue],
        ],
    ],
]);
$roCashBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordPayment($arOrder->fresh(), $arDue, PaymentMethod::Cash, reference: 'ro-vs-ar');
} catch (Throwable) {
    $roCashBlocked = true;
}
$report([
    'case' => 'pending_ar_blocks_repair_order_collection',
    'cash_blocked' => $roCashBlocked,
    'due_cents' => $arDue,
    'reserved_cents' => app(RepairOrderCollectionReservation::class)->reservedCents($arOrder->fresh()),
]);
$ok = $ok && $roCashBlocked && app(RepairOrderCollectionReservation::class)->reservedCents($arOrder->fresh()) === $arDue;

$raceOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($raceOrder);
$raceDue = $raceOrder->fresh()->balanceDue()->balanceDueCents;
$paid = app(RecordLedgerEntryAction::class)->recordPayment($raceOrder->fresh(), $raceDue, PaymentMethod::Cash, reference: 'race-pay');
$entryId = $paid[0]->id;
$raceBarrier = sys_get_temp_dir().'/ark-pay-void-'.getmypid();
@unlink($raceBarrier);
DB::disconnect();
$raceWorkers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        while (! is_file($raceBarrier)) {
            usleep(1000);
        }
        try {
            if ($i === 0) {
                app(VoidLedgerEntryAction::class)->execute(
                    \App\Ark\Operations\Financial\RepairOrderLedgerEntry::query()->findOrFail($entryId),
                );
                file_put_contents($raceBarrier.'.'.$i, 'voided');
            } else {
                app(RecordLedgerEntryAction::class)->recordPayment(
                    RepairOrder::query()->findOrFail($raceOrder->id),
                    $raceDue,
                    PaymentMethod::Cash,
                    reference: 'race-recollect',
                );
                file_put_contents($raceBarrier.'.'.$i, 'collected');
            }
        } catch (Throwable $exception) {
            file_put_contents($raceBarrier.'.'.$i, 'rejected');
        }
        exit(0);
    }
    $raceWorkers[] = $pid;
}
file_put_contents($raceBarrier, 'go');
foreach ($raceWorkers as $pid) {
    pcntl_waitpid($pid, $status);
}
$raceResults = [
    trim((string) @file_get_contents($raceBarrier.'.0')),
    trim((string) @file_get_contents($raceBarrier.'.1')),
];
$liveCents = (int) RepairOrder::query()->findOrFail($raceOrder->id)
    ->ledgerEntries()
    ->whereNull('voided_at')
    ->whereIn('entry_type', ['payment', 'deposit'])
    ->sum('amount_cents');
$report([
    'case' => 'void_and_recollect_race',
    'results' => $raceResults,
    'live_collected_cents' => $liveCents,
    'due_cents' => $raceDue,
]);
$ok = $ok && $liveCents <= $raceDue;

$dup = repairOrderWithSuggestedPartDeposit();
$dupAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($dup);
$dupPublic = (string) str()->uuid();
$dupAttempt = PaymentCaptureAttempt::query()->create([
    'public_id' => $dupPublic,
    'repair_order_id' => $dup->id,
    'customer_id' => $dup->customer_id,
    'amount_cents' => $dupAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$dupPublic,
    'provider' => 'square',
    'initiated_at' => now(),
]);
$successPayload = [
    'status' => 'succeeded',
    'provider' => 'square',
    'provider_payment_id' => 'sq_dup_'.$dupPublic,
    'amount_cents' => $dupAllowed,
];
$firstApply = app(ApplyPaymentCaptureResultAction::class)->apply($dupAttempt->fresh(), $successPayload);
$secondApply = app(ApplyPaymentCaptureResultAction::class)->apply($firstApply->fresh(), $successPayload);
$lateFail = app(ApplyPaymentCaptureResultAction::class)->apply($secondApply->fresh(), [
    'status' => 'failed',
    'provider' => 'square',
    'reason_code' => 'declined',
]);
$report([
    'case' => 'duplicate_and_out_of_order_reconciliation',
    'first_status' => $firstApply->status->value,
    'second_status' => $secondApply->status->value,
    'late_failure_status' => $lateFail->status->value,
    'ledger_rows' => $dup->fresh()->ledgerEntries()->where('entry_type', 'deposit')->count(),
]);
$ok = $ok
    && $firstApply->status === PaymentCaptureAttemptStatus::Succeeded
    && $secondApply->status === PaymentCaptureAttemptStatus::Succeeded
    && $lateFail->status === PaymentCaptureAttemptStatus::Succeeded
    && $dup->fresh()->ledgerEntries()->where('entry_type', 'deposit')->count() === 1;

$crash = repairOrderWithSuggestedPartDeposit();
$crashAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($crash);
$crashPublic = (string) str()->uuid();
$crashFile = sys_get_temp_dir().'/ark-pay-crash-'.getmypid();
DB::disconnect();
$crashPid = pcntl_fork();
if ($crashPid === 0) {
    DB::purge();
    DB::reconnect();
    PaymentCaptureAttempt::query()->create([
        'public_id' => $crashPublic,
        'repair_order_id' => $crash->id,
        'customer_id' => $crash->customer_id,
        'amount_cents' => $crashAllowed,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Deposit,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::Succeeded,
        'idempotency_key' => 'core-'.$crashPublic,
        'provider' => 'square',
        'provider_payment_id' => 'sq_crash_'.$crashPublic,
        'initiated_at' => now(),
        'completed_at' => now(),
    ]);
    file_put_contents($crashFile, 'persisted-processor-success');
    exit(0);
}
pcntl_waitpid($crashPid, $status);
DB::purge();
DB::reconnect();
$crashCashBlocked = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit(
        RepairOrder::query()->findOrFail($crash->id),
        $crashAllowed,
        PaymentMethod::Cash,
        reference: 'crash-cash',
    );
} catch (Throwable) {
    $crashCashBlocked = true;
}
$recovered = app(ApplyPaymentCaptureResultAction::class)->apply(
    PaymentCaptureAttempt::query()->where('public_id', $crashPublic)->firstOrFail(),
    [
        'status' => 'succeeded',
        'provider' => 'square',
        'provider_payment_id' => 'sq_crash_'.$crashPublic,
        'amount_cents' => $crashAllowed,
    ],
);
$report([
    'case' => 'processor_success_persisted_before_ledger_then_worker_recovery',
    'worker_marker' => trim((string) @file_get_contents($crashFile)),
    'cash_blocked_before_recovery' => $crashCashBlocked,
    'recovered_status' => $recovered->status->value,
    'ledger_rows' => RepairOrder::query()->findOrFail($crash->id)->ledgerEntries()->where('entry_type', 'deposit')->count(),
]);
$ok = $ok && $crashCashBlocked && $recovered->status === PaymentCaptureAttemptStatus::Succeeded
    && RepairOrder::query()->findOrFail($crash->id)->ledgerEntries()->where('entry_type', 'deposit')->count() === 1;

$late = repairOrderWithSuggestedPartDeposit();
$lateAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($late);
$latePublic = (string) str()->uuid();
$lateAttempt = PaymentCaptureAttempt::query()->create([
    'public_id' => $latePublic,
    'repair_order_id' => $late->id,
    'customer_id' => $late->customer_id,
    'amount_cents' => $lateAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-'.$latePublic,
    'provider' => 'forward',
    'initiated_at' => now(),
]);
app(ApplyPaymentCaptureResultAction::class)->apply($lateAttempt->fresh(), [
    'status' => 'failed',
    'provider' => 'forward',
    'reason_code' => 'declined',
]);
app(RecordLedgerEntryAction::class)->recordDeposit($late->fresh(), $lateAllowed, PaymentMethod::Cash, reference: 'late-cash');
$lateSuccess = app(ApplyPaymentCaptureResultAction::class)->apply($lateAttempt->fresh(), [
    'status' => 'succeeded',
    'provider' => 'forward',
    'provider_payment_id' => 'fwd_late_'.$latePublic,
    'amount_cents' => $lateAllowed,
]);
$report([
    'case' => 'late_success_after_released_decline',
    'status' => $lateSuccess->status->value,
    'provider' => $lateSuccess->provider,
    'provider_payment_id_present' => filled($lateSuccess->provider_payment_id),
    'ledger_entry_id' => $lateSuccess->ledger_entry_id,
    'recorded_cents' => (int) $late->fresh()->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents'),
    'failure_reason' => $lateSuccess->failure_reason,
]);
$ok = $ok
    && $lateSuccess->status === PaymentCaptureAttemptStatus::ReconciliationRequired
    && $lateSuccess->ledger_entry_id === null
    && filled($lateSuccess->provider_payment_id)
    && (int) $late->fresh()->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents') === $lateAllowed;

$socket = (string) config('database.connections.mysql.unix_socket');
$database = (string) config('database.connections.mysql.database');
$host = (string) config('database.connections.mysql.host', '127.0.0.1');
$port = (string) config('database.connections.mysql.port', '3306');
$tenantPrep = static function (string $name) use ($socket, $database, $host, $port): void {
    $mysql = $socket !== ''
        ? 'mysql --socket='.escapeshellarg($socket).' -uroot'
        : 'mysql -h'.escapeshellarg($host).' -P'.escapeshellarg($port).' -uroot';
    $dump = $socket !== ''
        ? 'mysqldump --socket='.escapeshellarg($socket).' -uroot --no-data '
        : 'mysqldump -h'.escapeshellarg($host).' -P'.escapeshellarg($port).' -uroot --no-data ';
    exec($mysql.' -e '.escapeshellarg('DROP DATABASE IF EXISTS `'.$name.'`; CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'), $out, $code);
    if ($code !== 0) {
        throw new RuntimeException('Unable to create tenant database '.$name);
    }
    exec($dump.escapeshellarg($database).' | '.$mysql.' '.escapeshellarg($name), $dumpOut, $dumpCode);
    if ($dumpCode !== 0) {
        throw new RuntimeException('Unable to copy schema into '.$name);
    }
};
$tenantPrep('ark_core_pay_tenant_a');
$tenantPrep('ark_core_pay_tenant_b');

$useTenant = static function (string $name): void {
    config(['database.connections.mysql.database' => $name]);
    DB::purge('mysql');
    DB::reconnect('mysql');
};

$useTenant('ark_core_pay_tenant_a');
$tenantA = repairOrderWithSuggestedPartDeposit();
$tenantAAllowed = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->remainingAllowedDepositCents($tenantA);
PaymentCaptureAttempt::query()->create([
    'public_id' => (string) str()->uuid(),
    'repair_order_id' => $tenantA->id,
    'customer_id' => $tenantA->customer_id,
    'amount_cents' => $tenantAAllowed,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Deposit,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::Pending,
    'idempotency_key' => 'core-tenant-a',
    'provider' => 'square',
    'initiated_at' => now(),
]);

$useTenant('ark_core_pay_tenant_b');
$tenantB = repairOrderWithSuggestedPartDeposit();
$sameLocalId = (int) $tenantA->id === (int) $tenantB->id;
$tenantBRecorded = false;
try {
    app(RecordLedgerEntryAction::class)->recordDeposit($tenantB->fresh(), $tenantAAllowed, PaymentMethod::Cash, reference: 'tenant-b');
    $tenantBRecorded = true;
} catch (Throwable) {
    $tenantBRecorded = false;
}
$tenantBLedger = (int) $tenantB->fresh()->ledgerEntries()->where('entry_type', 'deposit')->sum('amount_cents');
$useTenant('ark_core_pay_tenant_a');
$tenantAReserved = app(RepairOrderCollectionReservation::class)->reservedCents(
    RepairOrder::query()->findOrFail($tenantA->id),
);
$report([
    'case' => 'separate_tenant_databases_overlapping_local_ids',
    'tenant_a_repair_order_id' => $tenantA->id,
    'tenant_b_repair_order_id' => $tenantB->id,
    'overlapping_local_ids' => $sameLocalId,
    'tenant_a_reserved_cents' => $tenantAReserved,
    'tenant_b_collected' => $tenantBRecorded,
    'tenant_b_ledger_cents' => $tenantBLedger,
]);
$ok = $ok && $sameLocalId && $tenantAReserved === $tenantAAllowed && $tenantBRecorded;

exit($ok ? 0 : 1);
