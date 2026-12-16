<?php

/**
 * Disposable MySQL worker for overlapping canned-job authorization backfill.
 * Invoked only from tests/Support/canned_jobs_phase_1a_backfill_mysql.php.
 */

use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use Illuminate\Contracts\Console\Kernel;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$holdMs = isset($argv[1]) ? max(0, (int) $argv[1]) : 0;

$result = app(CannedJobsAuthorizationBackfill::class)->run(function () use ($holdMs): void {
    if ($holdMs > 0) {
        usleep($holdMs * 1000);
    }
});

echo json_encode($result, JSON_THROW_ON_ERROR);
