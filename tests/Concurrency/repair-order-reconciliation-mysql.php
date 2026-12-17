<?php

/**
 * Real MySQL concurrency and idempotency proof for repair-order capture reconciliation.
 * Confirmed non-charge releases once. Unknown outcomes keep the reservation.
 */

use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\Capture\ReconcileRepairOrderCaptureAction;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Install\InstallationIdentity;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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

(new ArkAuthorizationSeeder)->run();
$actor = User::factory()->create()->assignRole(ArkRole::Admin->value);
InstallationIdentity::write((string) Str::uuid());
ShopSettings::current()->persistTrusted([
    'platform_status' => 'connected',
    'platform_credential' => 'test-platform-payments-credential',
    'platform_base_url' => 'https://cloud.test',
    'cloud_status' => 'connected',
    'cloud_base_url' => 'https://cloud.test',
    'cloud_credential' => 'test-credential-32-characters-min!!',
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
    'idempotency_key' => 'core-mysql-noncharge-'.Str::uuid(),
    'provider' => 'forward',
]);

Http::fake([
    'cloud.test/api/v1/services/payments/captures/'.$attempt->idempotency_key => Http::response([
        'ok' => true,
        'status' => 'failed',
        'provider' => 'forward',
        'reason_code' => 'declined',
    ], 200),
]);

$barrier = sys_get_temp_dir().'/ark-pay-recon-'.getmypid();
@unlink($barrier);
DB::disconnect();
$workers = [];
for ($i = 0; $i < 2; $i++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::purge();
        DB::reconnect();
        while (! is_file($barrier)) {
            usleep(1000);
        }
        try {
            $updated = app(ReconcileRepairOrderCaptureAction::class)->execute($attempt->fresh(), $actor);
            file_put_contents($barrier.'.'.$i, $updated->status->value);
            exit(0);
        } catch (Throwable $e) {
            file_put_contents($barrier.'.'.$i, 'error:'.$e->getMessage());
            exit(1);
        }
    }
    $workers[] = $pid;
}
file_put_contents($barrier, 'go');
foreach ($workers as $pid) {
    pcntl_waitpid($pid, $status);
}
DB::purge();
DB::reconnect();

$fresh = $attempt->fresh();
$available = app(RepairOrderCollectionReservation::class)->availableCents($repairOrder->fresh(), PaymentCaptureContextKind::Payment);
$report([
    'case' => 'concurrent_confirmed_non_charge',
    'status' => $fresh->status->value,
    'ledger' => $fresh->hasLedgerEntry(),
    'available_cents' => $available,
    'worker_0' => @file_get_contents($barrier.'.0'),
    'worker_1' => @file_get_contents($barrier.'.1'),
]);
$ok = $ok
    && $fresh->status === PaymentCaptureAttemptStatus::Failed
    && ! $fresh->hasLedgerEntry()
    && $available === $due;

$second = app(ReconcileRepairOrderCaptureAction::class)->execute($fresh, $actor);
$report([
    'case' => 'idempotent_confirmed_non_charge',
    'status' => $second->status->value,
    'available_cents' => app(RepairOrderCollectionReservation::class)->availableCents($repairOrder->fresh(), PaymentCaptureContextKind::Payment),
]);
$ok = $ok && $second->status === PaymentCaptureAttemptStatus::Failed;

$unknownOrder = financialCloseoutRepairOrder();
issueFinalInvoiceFor($unknownOrder);
$unknownDue = $unknownOrder->fresh()->balanceDue()->balanceDueCents;
$unknown = PaymentCaptureAttempt::query()->create([
    'public_id' => (string) Str::uuid(),
    'repair_order_id' => $unknownOrder->id,
    'customer_id' => $unknownOrder->customer_id,
    'amount_cents' => $unknownDue,
    'currency' => 'USD',
    'context_kind' => PaymentCaptureContextKind::Payment,
    'capture_method' => PaymentCaptureMethod::Keyed,
    'status' => PaymentCaptureAttemptStatus::ReconciliationRequired,
    'idempotency_key' => 'core-mysql-unknown-'.Str::uuid(),
    'provider' => 'forward',
]);
Http::fake([
    'cloud.test/api/v1/services/payments/captures/'.$unknown->idempotency_key => Http::response([
        'ok' => false,
        'reason_code' => 'cloud_unavailable',
    ], 503),
]);
$held = app(ReconcileRepairOrderCaptureAction::class)->execute($unknown, $actor);
$heldAgain = app(ReconcileRepairOrderCaptureAction::class)->execute($held->fresh(), $actor);
$report([
    'case' => 'unknown_outcome_keeps_reservation',
    'status' => $heldAgain->status->value,
    'available_cents' => app(RepairOrderCollectionReservation::class)->availableCents($unknownOrder->fresh(), PaymentCaptureContextKind::Payment),
]);
$ok = $ok
    && $heldAgain->status === PaymentCaptureAttemptStatus::ReconciliationRequired
    && app(RepairOrderCollectionReservation::class)->availableCents($unknownOrder->fresh(), PaymentCaptureContextKind::Payment) === 0;

exit($ok ? 0 : 1);
