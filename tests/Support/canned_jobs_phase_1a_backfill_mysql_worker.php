<?php

/**
 * Disposable MySQL worker for overlapping canned-job authorization backfill.
 * Invoked only from tests/Support/canned_jobs_phase_1a_backfill_mysql.php.
 */

use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$isolation = (string) (DB::selectOne('select @@transaction_isolation as isolation')->isolation ?? '');

$role = $argv[1] ?? 'run';

if ($role === 'snapshot') {
    $readyFile = $argv[2] ?? '';
    $doneFile = $argv[3] ?? '';
    DB::beginTransaction();
    $snapshotMissing = ! DB::table('ark_authorization_backfills')
        ->where('key', CannedJobsAuthorizationBackfill::MARKER)
        ->exists();
    file_put_contents($readyFile, '1');
    $deadline = microtime(true) + 20;
    while (! is_file($doneFile)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Snapshot waiter timed out before the winner finished.');
        }
        usleep(20_000);
    }
    $staleMissing = ! DB::table('ark_authorization_backfills')
        ->where('key', CannedJobsAuthorizationBackfill::MARKER)
        ->exists();
    $currentPresent = DB::table('ark_authorization_backfills')
        ->where('key', CannedJobsAuthorizationBackfill::MARKER)
        ->lockForUpdate()
        ->value('key') !== null;
    DB::rollBack();

    echo json_encode([
        'isolation' => $isolation,
        'snapshot_missing' => $snapshotMissing,
        'stale_missing' => $staleMissing,
        'current_present' => $currentPresent,
    ], JSON_THROW_ON_ERROR);

    return;
}

$holdMs = isset($argv[2]) ? max(0, (int) $argv[2]) : max(0, (int) ($argv[1] ?? 0));
if ($role === 'run' || ctype_digit((string) $role)) {
    $holdMs = ctype_digit((string) $role) ? max(0, (int) $role) : $holdMs;
}

$result = app(CannedJobsAuthorizationBackfill::class)->run(function () use ($holdMs): void {
    if ($holdMs > 0) {
        usleep($holdMs * 1000);
    }
});
$result['isolation'] = $isolation;

echo json_encode($result, JSON_THROW_ON_ERROR);
