<?php

/**
 * Disposable MySQL helper for Phase 1a authorization backfill atomicity.
 * Invoked only through DisposableMySqlIntegration::run().
 */

use App\Ark\Runtime\Authorization\AdditiveAuthorizationSynchronizer;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($kernel->call('migrate', ['--force' => true, '--quiet' => true]) !== 0) {
    throw new RuntimeException('Isolated MySQL migrations failed.');
}
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);

DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$isolation = (string) (DB::selectOne('select @@transaction_isolation as isolation')->isolation ?? '');

$resetIncomplete = static function (): void {
    DB::table('ark_authorization_backfills')->delete();
};

$author = static function (): User {
    $user = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $user->givePermissionTo(ArkCapability::SettingsManage->value);

    return $user->fresh();
};

$resetIncomplete();
$failedAuthor = $author();
$failedAuthor->can(ArkCapability::CannedJobsCreate->value);

$failureThrew = false;
try {
    app(CannedJobsAuthorizationBackfill::class)->run(function (): void {
        throw new RuntimeException('injected mysql backfill failure');
    });
} catch (RuntimeException $exception) {
    $failureThrew = $exception->getMessage() === 'injected mysql backfill failure';
}

$failure = [
    'threw' => $failureThrew,
    'marker' => DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->exists(),
    'claim' => DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::CLAIM)->exists(),
    'direct_create' => $failedAuthor->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value),
    'can_create' => $failedAuthor->fresh()->can(ArkCapability::CannedJobsCreate->value),
];

$retry = app(CannedJobsAuthorizationBackfill::class)->run();
$idempotent = app(CannedJobsAuthorizationBackfill::class)->run();

$failedAuthor->revokePermissionTo(ArkCapability::CannedJobsCreate->value);
$failedAuthor->revokePermissionTo(ArkCapability::CannedJobsManage->value);
$failedAuthor->revokePermissionTo(ArkCapability::CannedJobsPricing->value);
app(PermissionRegistrar::class)->forgetCachedPermissions();
$afterRevoke = app(CannedJobsAuthorizationBackfill::class)->run();
app(AdditiveAuthorizationSynchronizer::class)->sync();
$revokedCreate = $failedAuthor->fresh()->can(ArkCapability::CannedJobsCreate->value);

$adminRole = Role::findByName(ArkRole::Admin->value, 'web');
$adminRole->revokePermissionTo(ArkCapability::CannedJobsManage->value);
DB::table('ark_role_permission_denies')->updateOrInsert(
    [
        'role' => ArkRole::Admin->value,
        'permission' => ArkCapability::CannedJobsManage->value,
    ],
    [
        'reason' => 'shop removed manage',
        'created_at' => now(),
        'updated_at' => now(),
    ],
);
$plainAdvisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
$deniedAdmin = User::factory()->create()->assignRole(ArkRole::Admin->value);
$denySummary = app(AdditiveAuthorizationSynchronizer::class)->sync();
app(CannedJobsAuthorizationBackfill::class)->run();
$denySkipped = in_array(ArkRole::Admin->value.':'.ArkCapability::CannedJobsManage->value, $denySummary['grants_skipped_deny'], true);
$deniedRoleHasManage = $adminRole->fresh()->hasPermissionTo(ArkCapability::CannedJobsManage->value);
$deniedAdminManage = $deniedAdmin->fresh()->can(ArkCapability::CannedJobsManage->value);
$plainAdvisorManage = $plainAdvisor->fresh()->can(ArkCapability::CannedJobsManage->value);

$resetIncomplete();
$snapshotAuthor = $author();
$worker = dirname(__FILE__).'/canned_jobs_phase_1a_backfill_mysql_worker.php';
$environment = getenv();
$sanitized = array_fill_keys(array_unique(array_merge(array_keys($environment), array_keys($_ENV), array_keys($_SERVER))), false);
$sanitized = array_merge($sanitized, DisposableMySqlIntegration::subprocessEnvironment((string) getenv('ARK_TEST_MYSQL_CONTEXT')));

$readyFile = sys_get_temp_dir().'/ark-canned-rr-ready-'.bin2hex(random_bytes(8));
$doneFile = sys_get_temp_dir().'/ark-canned-rr-done-'.bin2hex(random_bytes(8));
$snapshot = new Process([PHP_BINARY, $worker, 'snapshot', $readyFile, $doneFile], dirname(__DIR__, 2), $sanitized);
$snapshot->setTimeout(60);
$snapshot->start();
$readyDeadline = microtime(true) + 20;
while (! is_file($readyFile)) {
    if (microtime(true) > $readyDeadline) {
        throw new RuntimeException('REPEATABLE READ snapshot waiter did not establish its snapshot: '.$snapshot->getErrorOutput());
    }
    usleep(20_000);
}
$snapshotWinner = app(CannedJobsAuthorizationBackfill::class)->run();
file_put_contents($doneFile, '1');
$snapshot->wait();
@unlink($readyFile);
@unlink($doneFile);
if (! $snapshot->isSuccessful()) {
    throw new RuntimeException('REPEATABLE READ snapshot waiter failed: '.$snapshot->getErrorOutput());
}
$snapshotResult = json_decode($snapshot->getOutput(), true, flags: JSON_THROW_ON_ERROR);

$resetIncomplete();
$raceAuthor = $author();
$first = new Process([PHP_BINARY, $worker, 'run', '800'], dirname(__DIR__, 2), $sanitized);
$second = new Process([PHP_BINARY, $worker, 'run', '0'], dirname(__DIR__, 2), $sanitized);
$first->setTimeout(90);
$second->setTimeout(90);
$first->start();
usleep(150_000);
$second->start();
$first->wait();
$second->wait();

if (! $first->isSuccessful() || ! $second->isSuccessful()) {
    throw new RuntimeException('Overlapping MySQL backfill workers failed: '.$first->getErrorOutput().$second->getErrorOutput());
}

$concurrency = [
    'first' => json_decode($first->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'second' => json_decode($second->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'marker_count' => DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->count(),
    'claim' => DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::CLAIM)->exists(),
    'race_author_create' => $raceAuthor->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value),
    'race_author_manage' => $raceAuthor->fresh()->hasDirectPermission(ArkCapability::CannedJobsManage->value),
    'race_author_pricing' => $raceAuthor->fresh()->hasDirectPermission(ArkCapability::CannedJobsPricing->value),
    'direct_grant_rows' => DB::table(config('permission.table_names.model_has_permissions'))
        ->where('model_type', User::class)
        ->where('model_id', $raceAuthor->id)
        ->whereIn('permission_id', DB::table(config('permission.table_names.permissions'))
            ->whereIn('name', [
                ArkCapability::CannedJobsCreate->value,
                ArkCapability::CannedJobsManage->value,
                ArkCapability::CannedJobsPricing->value,
            ])
            ->pluck('id'))
        ->count(),
];

echo json_encode([
    'driver' => config('database.default'),
    'database' => $mysql['database'],
    'isolation' => $isolation,
    'snapshot' => $snapshotResult,
    'snapshot_winner' => $snapshotWinner,
    'snapshot_author_create' => $snapshotAuthor->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value),
    'failure' => $failure,
    'retry' => $retry,
    'idempotent' => $idempotent,
    'revoked_create' => $revokedCreate,
    'after_revoke' => $afterRevoke,
    'deny_skipped' => $denySkipped,
    'denied_role_has_manage' => $deniedRoleHasManage,
    'denied_admin_manage' => $deniedAdminManage,
    'plain_advisor_manage' => $plainAdvisorManage,
    'concurrency' => $concurrency,
], JSON_THROW_ON_ERROR);
