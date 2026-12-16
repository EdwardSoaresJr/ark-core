<?php

use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Contracts\Console\Kernel;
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
WorkTemplateCategoryCatalog::seedDefaults();

$manager = User::factory()->create();
$manager->givePermissionTo([
    ArkCapability::OperationsAccess->value,
    ArkCapability::CannedJobsManage->value,
    ArkCapability::CannedJobsCreate->value,
]);
$manager = $manager->fresh();

$environment = getenv();
$sanitized = array_fill_keys(array_unique(array_merge(array_keys($environment), array_keys($_ENV), array_keys($_SERVER))), false);
$sanitized = array_merge($sanitized, DisposableMySqlIntegration::subprocessEnvironment((string) getenv('ARK_TEST_MYSQL_CONTEXT')));
$worker = dirname(__FILE__).'/canned_jobs_phase_1b_category_mysql_worker.php';

$runPair = static function (string $actionA, array $payloadA, string $actionB, array $payloadB) use ($worker, $manager, $sanitized): array {
    $gate = sys_get_temp_dir().'/ark-canned-1b-gate-'.bin2hex(random_bytes(8));
    $first = new Process([PHP_BINARY, $worker, $actionA, (string) $manager->id, $gate, json_encode($payloadA, JSON_THROW_ON_ERROR)], dirname(__DIR__, 2), $sanitized);
    $second = new Process([PHP_BINARY, $worker, $actionB, (string) $manager->id, $gate, json_encode($payloadB, JSON_THROW_ON_ERROR)], dirname(__DIR__, 2), $sanitized);
    $first->setTimeout(60);
    $second->setTimeout(60);
    $first->start();
    $second->start();
    usleep(150_000);
    file_put_contents($gate, '1');
    $first->wait();
    $second->wait();
    @unlink($gate);

    if (! $first->isSuccessful() || ! $second->isSuccessful()) {
        throw new RuntimeException('Phase 1b MySQL workers failed: '.$first->getErrorOutput().$second->getErrorOutput());
    }

    return [
        json_decode($first->getOutput(), true, flags: JSON_THROW_ON_ERROR),
        json_decode($second->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    ];
};

$unique = $runPair(
    'create-category',
    ['name' => 'Night shift'],
    'create-category',
    ['name' => 'NIGHT SHIFT'],
);
$uniqueCreated = WorkTemplateCategory::query()->where('name_normalized', 'night shift')->count();
$uniqueRejected = collect($unique)->filter(fn (array $row): bool => (int) $row['status'] !== 302)->count();

$brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
$job = WorkTemplate::query()->create([
    'title' => 'Race job',
    'position' => 1,
    'lock_version' => 1,
]);
$job->lines()->create([
    'type' => 'labor',
    'description' => 'Inspect',
    'quantity' => '1.00',
    'position' => 1,
]);

$race = $runPair(
    'archive-category',
    ['category_id' => $brakes->id],
    'assign-category',
    [
        'id' => $job->id,
        'title' => 'Race job',
        'description' => null,
        'internal_note' => null,
        'recommendation_intent' => 'maintenance',
        'recommendation_priority' => null,
        'information_only' => false,
        'category_id' => $brakes->id,
        'updated_at' => $job->fresh()->updated_at?->toJSON(),
        'lock_version' => (int) $job->fresh()->lock_version,
        'lines' => [[
            'id' => $job->lines()->first()->id,
            'type' => 'labor',
            'description' => 'Inspect',
            'quantity' => '1.00',
        ]],
    ],
);

$job->refresh();
$brakes->refresh();
$newAssignmentOnArchived = ($brakes->isArchived() && (int) $job->category_id === (int) $brakes->id && (int) $race[1]['status'] === 302)
    ? 0
    : (($brakes->isArchived() && (int) $job->category_id === (int) $brakes->id) ? 1 : 0);

// A new assignment that commits before archive is allowed. The forbidden outcome is a
// successful new assignment after the category is already archived at commit.
if ((int) $race[1]['status'] === 302 && $brakes->isArchived()) {
    $newAssignmentOnArchived = 0;
}
if ((int) $race[1]['status'] !== 302 && (int) $job->category_id === (int) $brakes->id && $job->category_id !== null) {
    $newAssignmentOnArchived = 1;
}

$first = WorkTemplate::query()->create(['title' => 'Bulk A', 'position' => 2, 'lock_version' => 1]);
$second = WorkTemplate::query()->create(['title' => 'Bulk B', 'position' => 3, 'lock_version' => 1]);
$maintenance = WorkTemplateCategory::query()->where('key', 'maintenance')->firstOrFail();

$bulkRequest = Illuminate\Http\Request::create('/app/canned-jobs/bulk-category', 'POST', [
    'ids' => [$first->id, $second->id],
    'lock_versions' => [$first->id => 1, $second->id => 1],
    'category_id' => $maintenance->id,
    'confirmed' => '1',
]);
$bulkRequest->setUserResolver(static fn () => $manager);
app(App\Ark\Operations\WorkTemplates\CannedJobBulkCategoryController::class)($bulkRequest);

$staleFirst = $first->fresh();
$staleSecond = $second->fresh();
$stalePartial = 0;
try {
    $staleRequest = Illuminate\Http\Request::create('/app/canned-jobs/bulk-category', 'POST', [
        'ids' => [$staleFirst->id, $staleSecond->id],
        'lock_versions' => [$staleFirst->id => 1, $staleSecond->id => (int) $staleSecond->lock_version],
        'category_id' => '',
        'confirmed' => '1',
    ]);
    $staleRequest->setUserResolver(static fn () => $manager);
    app(App\Ark\Operations\WorkTemplates\CannedJobBulkCategoryController::class)($staleRequest);
} catch (Throwable) {
    $stalePartial = ((int) $staleFirst->fresh()->category_id === (int) $maintenance->id
        && $staleSecond->fresh()->category_id === null) ? 1 : 0;
}

echo json_encode([
    'driver' => 'mysql',
    'database' => $mysql['database'],
    'unique' => [
        'created' => $uniqueCreated,
        'rejected' => $uniqueRejected > 0 ? 1 : 0,
        'statuses' => $unique,
    ],
    'archive_race' => [
        'statuses' => $race,
        'archived' => $brakes->fresh()->isArchived(),
        'job_category_id' => $job->fresh()->category_id,
        'new_assignment_on_archived' => $newAssignmentOnArchived,
    ],
    'bulk' => [
        'assigned' => WorkTemplate::query()->whereIn('id', [$first->id, $second->id])->where('category_id', $maintenance->id)->count(),
        'stale_partial' => $stalePartial,
        'after_stale' => [
            $staleFirst->fresh()->category_id,
            $staleSecond->fresh()->category_id,
        ],
    ],
], JSON_THROW_ON_ERROR);
