<?php

use App\Ark\Operations\WorkTemplates\CannedJobBulkCategoryController;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\Phase1bArchiveRace;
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
$archiveResult = $race[0];
$assignResult = $race[1];
$assignOrderAt = $assignResult['committed_at'] ?? $assignResult['finished_at'] ?? null;
$archiveOrderAt = $archiveResult['committed_at'] ?? $archiveResult['finished_at'] ?? null;
$archiveRace = Phase1bArchiveRace::evaluate([
    'assign_status' => (int) $assignResult['status'],
    'archive_status' => (int) $archiveResult['status'],
    'assign_committed_at' => $assignOrderAt !== null ? (float) $assignOrderAt : null,
    'archive_committed_at' => $archiveOrderAt !== null ? (float) $archiveOrderAt : null,
    'job_category_id' => $job->category_id !== null ? (int) $job->category_id : null,
    'archived_category_id' => (int) $brakes->id,
    'category_archived' => $brakes->isArchived(),
    'previous_category_id' => null,
]);
$newAssignmentOnArchived = $archiveRace['forbidden'] ? 1 : 0;

$first = WorkTemplate::query()->create(['title' => 'Bulk A', 'position' => 2, 'lock_version' => 1]);
$second = WorkTemplate::query()->create(['title' => 'Bulk B', 'position' => 3, 'lock_version' => 1]);
$maintenance = WorkTemplateCategory::query()->where('key', 'maintenance')->firstOrFail();

$bulkRequest = Request::create('/app/canned-jobs/bulk-category', 'POST', [
    'ids' => [$first->id, $second->id],
    'lock_versions' => [$first->id => 1, $second->id => 1],
    'category_id' => $maintenance->id,
    'confirmed' => '1',
]);
$bulkRequest->setUserResolver(static fn () => $manager);
app(CannedJobBulkCategoryController::class)($bulkRequest);

$staleFirst = $first->fresh();
$staleSecond = $second->fresh();
$stalePartial = 0;
try {
    $staleRequest = Request::create('/app/canned-jobs/bulk-category', 'POST', [
        'ids' => [$staleFirst->id, $staleSecond->id],
        'lock_versions' => [$staleFirst->id => 1, $staleSecond->id => (int) $staleSecond->lock_version],
        'category_id' => '',
        'confirmed' => '1',
    ]);
    $staleRequest->setUserResolver(static fn () => $manager);
    app(CannedJobBulkCategoryController::class)($staleRequest);
} catch (Throwable) {
    $stalePartial = ((int) $staleFirst->fresh()->category_id === (int) $maintenance->id
        && $staleSecond->fresh()->category_id === null) ? 1 : 0;
}

$keyRace = $runPair(
    'create-category',
    ['name' => 'Shop Bay Alpha'],
    'create-category',
    ['name' => 'Shop-Bay-Alpha'],
);
$keyRows = WorkTemplateCategory::query()->whereIn('name', ['Shop Bay Alpha', 'Shop-Bay-Alpha'])->get();
$keyCollisionSafe = $keyRows->count() === 2
    && $keyRows->pluck('key')->unique()->count() === 2
    && $keyRows->every(fn (WorkTemplateCategory $category): bool => strlen((string) $category->key) <= 64)
    && collect($keyRace)->every(fn (array $row): bool => (int) $row['status'] === 302);

$positionRace = $runPair(
    'create-category',
    ['name' => 'Concurrent position A'],
    'create-category',
    ['name' => 'Concurrent position B'],
);
$positionsUnique = WorkTemplateCategory::query()->pluck('position')->unique()->count() === WorkTemplateCategory::query()->count()
    && collect($positionRace)->every(fn (array $row): bool => (int) $row['status'] === 302);

$electrical = WorkTemplateCategory::query()->where('key', 'electrical')->firstOrFail();
$assignJob = WorkTemplate::query()->create([
    'title' => 'Reorder assign job',
    'position' => 4,
    'lock_version' => 1,
]);
$assignJob->lines()->create([
    'type' => 'labor',
    'description' => 'Inspect',
    'quantity' => '1.00',
    'position' => 1,
]);
$reorderAssign = $runPair(
    'reorder-category',
    ['category_id' => $electrical->id, 'direction' => 'up'],
    'assign-category',
    [
        'id' => $assignJob->id,
        'title' => 'Reorder assign job',
        'description' => null,
        'internal_note' => null,
        'recommendation_intent' => 'maintenance',
        'recommendation_priority' => null,
        'information_only' => false,
        'category_id' => $electrical->id,
        'updated_at' => $assignJob->fresh()->updated_at?->toJSON(),
        'lock_version' => (int) $assignJob->fresh()->lock_version,
        'lines' => [[
            'id' => $assignJob->lines()->first()->id,
            'type' => 'labor',
            'description' => 'Inspect',
            'quantity' => '1.00',
        ]],
    ],
);
$reorderAssignSafe = collect($reorderAssign)->every(fn (array $row): bool => in_array((int) $row['status'], [302, 409], true))
    && WorkTemplateCategory::query()->pluck('position')->unique()->count() === WorkTemplateCategory::query()->count()
    && (int) $assignJob->fresh()->category_id === (int) $electrical->id;

$heating = WorkTemplateCategory::query()->where('key', 'heating_ac')->firstOrFail();
$reorderArchive = $runPair(
    'reorder-category',
    ['category_id' => $heating->id, 'direction' => 'down'],
    'archive-category',
    ['category_id' => $heating->id],
);
$reorderArchiveSafe = collect($reorderArchive)->every(fn (array $row): bool => (int) $row['status'] === 302)
    && $heating->fresh()->isArchived()
    && WorkTemplateCategory::query()->pluck('position')->unique()->count() === WorkTemplateCategory::query()->count();

$cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();
$beforeCooling = (int) $cooling->fresh()->position;
$competingReorder = $runPair(
    'reorder-category',
    ['category_id' => $cooling->id, 'direction' => 'up'],
    'reorder-category',
    ['category_id' => $cooling->id, 'direction' => 'up'],
);
$competingSafe = collect($competingReorder)->every(fn (array $row): bool => (int) $row['status'] === 302)
    && WorkTemplateCategory::query()->pluck('position')->unique()->count() === WorkTemplateCategory::query()->count()
    && (int) $cooling->fresh()->position !== $beforeCooling;

$transmission = WorkTemplateCategory::query()->where('key', 'transmission_drivetrain')->firstOrFail();
$tires = WorkTemplateCategory::query()->where('key', 'tires_wheels')->firstOrFail();
$raceJob = WorkTemplate::query()->create([
    'title' => 'Recategorize race job',
    'position' => 5,
    'lock_version' => 1,
    'category_id' => $transmission->id,
]);
$raceLine = $raceJob->lines()->create([
    'type' => 'labor',
    'description' => 'Inspect',
    'quantity' => '1.00',
    'position' => 1,
]);
$racePayload = [
    'id' => $raceJob->id,
    'title' => 'Recategorize race job',
    'description' => null,
    'internal_note' => null,
    'recommendation_intent' => 'maintenance',
    'recommendation_priority' => null,
    'information_only' => false,
    'updated_at' => $raceJob->fresh()->updated_at?->toJSON(),
    'lock_version' => (int) $raceJob->fresh()->lock_version,
    'lines' => [[
        'id' => $raceLine->id,
        'type' => 'labor',
        'description' => 'Inspect',
        'quantity' => '1.00',
    ]],
];
$competingRecategorize = $runPair(
    'assign-category',
    [...$racePayload, 'category_id' => $tires->id],
    'assign-category',
    [...$racePayload, 'category_id' => $maintenance->id],
);
$raceJob->refresh();
$competingRecategorizeSafe = collect($competingRecategorize)->every(fn (array $row): bool => in_array((int) $row['status'], [302, 409], true))
    && collect($competingRecategorize)->contains(fn (array $row): bool => (int) $row['status'] === 302)
    && in_array((int) $raceJob->category_id, [(int) $tires->id, (int) $maintenance->id], true)
    && (int) $raceJob->lock_version === 2;

$duplicateSource = WorkTemplate::query()->create([
    'title' => 'Duplicate race source',
    'position' => 6,
    'lock_version' => 1,
    'category_id' => $transmission->id,
]);
$duplicateSource->lines()->create([
    'type' => 'labor',
    'description' => 'Inspect',
    'quantity' => '1.00',
    'position' => 1,
]);
$duplicateRace = $runPair(
    'assign-category',
    [
        'id' => $duplicateSource->id,
        'title' => 'Duplicate race source',
        'description' => null,
        'internal_note' => null,
        'recommendation_intent' => 'maintenance',
        'recommendation_priority' => null,
        'information_only' => false,
        'category_id' => $tires->id,
        'updated_at' => $duplicateSource->fresh()->updated_at?->toJSON(),
        'lock_version' => (int) $duplicateSource->fresh()->lock_version,
        'lines' => [[
            'id' => $duplicateSource->lines()->first()->id,
            'type' => 'labor',
            'description' => 'Inspect',
            'quantity' => '1.00',
        ]],
    ],
    'duplicate-category',
    [
        'id' => $duplicateSource->id,
        'category_id' => $maintenance->id,
        'lock_version' => (int) $duplicateSource->fresh()->lock_version,
        'updated_at' => $duplicateSource->fresh()->updated_at?->toJSON(),
    ],
);
$copies = WorkTemplate::query()->where('title', 'Duplicate race source (copy)')->get();
$duplicateRaceSafe = collect($duplicateRace)->every(fn (array $row): bool => in_array((int) $row['status'], [302, 403, 409], true))
    && $copies->count() <= 1
    && $copies->every(fn (WorkTemplate $copy): bool => in_array((int) $copy->category_id, [(int) $maintenance->id], true))
    && in_array((int) $duplicateSource->fresh()->category_id, [(int) $transmission->id, (int) $tires->id], true);

$exhaust = WorkTemplateCategory::query()->where('key', 'exhaust_emissions')->firstOrFail();
$archiveDuplicateSource = WorkTemplate::query()->create([
    'title' => 'Archive destination source',
    'position' => 7,
    'lock_version' => 1,
    'category_id' => $transmission->id,
]);
$archiveDuplicateSource->lines()->create([
    'type' => 'labor',
    'description' => 'Inspect',
    'quantity' => '1.00',
    'position' => 1,
]);
$archiveDuplicate = $runPair(
    'archive-category',
    ['category_id' => $exhaust->id],
    'duplicate-category',
    [
        'id' => $archiveDuplicateSource->id,
        'category_id' => $exhaust->id,
        'lock_version' => (int) $archiveDuplicateSource->fresh()->lock_version,
        'updated_at' => $archiveDuplicateSource->fresh()->updated_at?->toJSON(),
    ],
);
$archiveCopies = WorkTemplate::query()->where('title', 'Archive destination source (copy)')->get();
$archiveObservedAt = $archiveDuplicate[0]['committed_at'] ?? $archiveDuplicate[0]['finished_at'] ?? null;
$duplicateObservedAt = $archiveDuplicate[1]['committed_at'] ?? $archiveDuplicate[1]['finished_at'] ?? null;
$archiveBeforeDuplicate = is_numeric($archiveObservedAt) && is_numeric($duplicateObservedAt)
    && (float) $archiveObservedAt < (float) $duplicateObservedAt;
$duplicateBeforeArchive = is_numeric($archiveObservedAt) && is_numeric($duplicateObservedAt)
    && (float) $duplicateObservedAt < (float) $archiveObservedAt;
$archiveCommittedAt = $archiveDuplicate[0]['committed_at'] ?? null;
$duplicateCommittedAt = $archiveDuplicate[1]['committed_at'] ?? null;
$archiveDuplicateSafe = $exhaust->fresh()->isArchived()
    && $archiveCopies->count() <= 1
    && (
        ($archiveDuplicate[1]['status'] === 302 && $archiveCopies->count() === 1 && (int) $archiveCopies->first()->category_id === (int) $exhaust->id && $duplicateBeforeArchive)
        || ($archiveDuplicate[1]['status'] !== 302 && $archiveCopies->isEmpty() && $archiveBeforeDuplicate)
    );

$captureUnique = static function (callable $write): QueryException {
    try {
        $write();
    } catch (QueryException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected a unique constraint failure.');
};
$nameCollision = $captureUnique(static function (): void {
    WorkTemplateCategory::query()->create([
        'key' => 'review_name_probe',
        'name' => 'Brakes',
        'position' => ((int) WorkTemplateCategory::query()->max('position')) + 1,
        'is_system' => false,
    ]);
});
$keyCollision = $captureUnique(static function (): void {
    WorkTemplateCategory::query()->create([
        'key' => 'brakes',
        'name' => 'Review key probe',
        'position' => ((int) WorkTemplateCategory::query()->max('position')) + 1,
        'is_system' => false,
    ]);
});
$nameMessage = null;
$keyMessage = null;
try {
    WorkTemplateCategoryCatalog::rejectDuplicateName($nameCollision);
} catch (ValidationException $exception) {
    $nameMessage = $exception->errors()['name'][0] ?? null;
}
try {
    WorkTemplateCategoryCatalog::rejectDuplicateName($keyCollision);
} catch (ValidationException $exception) {
    $keyMessage = $exception->errors()['name'][0] ?? null;
}

$payload = [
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
        'order' => $archiveRace['order'],
        'forbidden' => $archiveRace['forbidden'],
        'preserved_existing' => $archiveRace['preserved_existing'],
        'rejected_new_assignment' => $archiveRace['rejected_new_assignment'],
        'new_assignment_on_archived' => $newAssignmentOnArchived,
        'assign_committed_at' => $assignResult['committed_at'] ?? null,
        'archive_committed_at' => $archiveResult['committed_at'] ?? null,
        'assign_finished_at' => $assignResult['finished_at'] ?? null,
        'archive_finished_at' => $archiveResult['finished_at'] ?? null,
        'assign_status' => (int) $assignResult['status'],
        'archive_status' => (int) $archiveResult['status'],
    ],
    'bulk' => [
        'assigned' => WorkTemplate::query()->whereIn('id', [$first->id, $second->id])->where('category_id', $maintenance->id)->count(),
        'stale_partial' => $stalePartial,
        'after_stale' => [
            $staleFirst->fresh()->category_id,
            $staleSecond->fresh()->category_id,
        ],
    ],
    'key_race' => [
        'safe' => $keyCollisionSafe,
        'statuses' => $keyRace,
        'keys' => $keyRows->pluck('key')->all(),
    ],
    'position_race' => [
        'safe' => $positionsUnique,
        'statuses' => $positionRace,
    ],
    'reorder_assign' => [
        'safe' => $reorderAssignSafe,
        'statuses' => $reorderAssign,
        'job_category_id' => $assignJob->fresh()->category_id,
    ],
    'reorder_archive' => [
        'safe' => $reorderArchiveSafe,
        'statuses' => $reorderArchive,
        'archived' => $heating->fresh()->isArchived(),
    ],
    'competing_reorder' => [
        'safe' => $competingSafe,
        'statuses' => $competingReorder,
        'position_before' => $beforeCooling,
        'position_after' => (int) $cooling->fresh()->position,
    ],
    'competing_recategorize' => [
        'safe' => $competingRecategorizeSafe,
        'statuses' => $competingRecategorize,
        'job_category_id' => $raceJob->fresh()->category_id,
        'lock_version' => (int) $raceJob->fresh()->lock_version,
    ],
    'duplicate_race' => [
        'safe' => $duplicateRaceSafe,
        'statuses' => $duplicateRace,
        'copy_count' => $copies->count(),
        'copy_category_id' => $copies->first()?->category_id,
        'source_category_id' => $duplicateSource->fresh()->category_id,
    ],
    'archive_duplicate' => [
        'safe' => $archiveDuplicateSafe,
        'statuses' => $archiveDuplicate,
        'copy_count' => $archiveCopies->count(),
        'archive_committed_at' => $archiveCommittedAt,
        'duplicate_committed_at' => $duplicateCommittedAt,
        'archive_observed_at' => $archiveObservedAt,
        'duplicate_observed_at' => $duplicateObservedAt,
        'archive_before_duplicate' => $archiveBeforeDuplicate,
        'duplicate_before_archive' => $duplicateBeforeArchive,
        'duplicate_finished_at' => $archiveDuplicate[1]['finished_at'] ?? null,
        'archive_finished_at' => $archiveDuplicate[0]['finished_at'] ?? null,
    ],
    'unique_messages' => [
        'name' => $nameMessage,
        'key' => $keyMessage,
        'name_is_key' => WorkTemplateCategoryCatalog::isKeyConstraint($nameCollision),
        'key_is_key' => WorkTemplateCategoryCatalog::isKeyConstraint($keyCollision),
    ],
];

$survivor = WorkTemplate::query()->create([
    'title' => 'Rollback survivor',
    'position' => 8,
    'lock_version' => 1,
    'category_id' => $brakes->id,
]);
$survivor->lines()->create([
    'type' => 'labor',
    'description' => 'Inspect',
    'quantity' => '1.00',
    'position' => 1,
    'unit_price_cents' => 4400,
]);
$recoveryMigration = require dirname(__DIR__, 2).'/database/migrations/2026_12_17_010000_canned_jobs_phase_1b_category_recovery.php';
$recoveryMigration->down();
$payload['rollback'] = [
    'recovery_down_preserved' => Schema::hasTable('work_template_categories')
        && Schema::hasColumn('work_templates', 'category_id')
        && (int) $survivor->fresh()->category_id === (int) $brakes->id
        && (int) $survivor->lines()->first()->unit_price_cents === 4400,
];
$originalMigration = require dirname(__DIR__, 2).'/database/migrations/2026_12_16_230000_canned_jobs_phase_1b_categories.php';
$originalMigration->down();
$payload['rollback']['original_down'] = [
    'categories_removed' => ! Schema::hasTable('work_template_categories'),
    'category_id_removed' => ! Schema::hasColumn('work_templates', 'category_id'),
    'template_survived' => WorkTemplate::query()->whereKey($survivor->id)->value('title') === 'Rollback survivor',
    'money_survived' => (int) $survivor->lines()->first()->unit_price_cents === 4400,
];

echo json_encode($payload, JSON_THROW_ON_ERROR);
