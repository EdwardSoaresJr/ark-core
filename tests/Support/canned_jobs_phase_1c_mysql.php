<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\AppliedCannedJobDuplicates;
use App\Ark\Operations\WorkTemplates\ResolveHistoricalWorkRecall;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\HistoricalWorkRecallController;
use App\Ark\Operations\WorkTemplates\WorkTemplateApplyFingerprint;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Operations\WorkTemplates\WorkTemplatePreviewController;
use App\Ark\Operations\WorkTemplates\WorkTemplateSearchController;
use Illuminate\Http\Request;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\AssertDisposableTestDatabase;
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
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);
WorkTemplateCategoryCatalog::seedDefaults();
ShopSettings::current()->update(['shop_fee_enabled' => false, 'tax_enabled' => false]);

$advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value)->fresh();
$manager = User::factory()->create();
$manager->givePermissionTo([
    ArkCapability::OperationsAccess->value,
    ArkCapability::CannedJobsManage->value,
    ArkCapability::CannedJobsCreate->value,
    ArkCapability::CannedJobsPricing->value,
]);
$manager = $manager->fresh();

$cachePath = TestEnvironment::root().'/phase1c-cache';
mkdir($cachePath, 0700, true);
config(['cache.default' => 'file', 'cache.stores.file.path' => $cachePath]);

$environment = getenv();
$sanitized = array_fill_keys(array_unique(array_merge(array_keys($environment), array_keys($_ENV), array_keys($_SERVER))), false);
$sanitized = array_merge($sanitized, DisposableMySqlIntegration::subprocessEnvironment((string) getenv('ARK_TEST_MYSQL_CONTEXT')));
$worker = dirname(__FILE__).'/canned_jobs_phase_1c_mysql_worker.php';

$brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
$cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();

$makeOrder = static function () {
    $customer = Customer::query()->create([
        'first_name' => 'Phase',
        'last_name' => 'Concurrency',
        'phone' => '555-0198',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Concurrency',
        'estimate_version' => 3,
    ]);
};

$makeJob = static function (string $title) use ($brakes): WorkTemplate {
    $template = WorkTemplate::query()->create([
        'title' => $title,
        'description' => 'Pads',
        'position' => 1,
        'category_id' => $brakes->id,
        'lock_version' => 1,
    ]);
    $template->lines()->create(['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.50', 'position' => 1]);
    $template->lines()->create(['type' => 'part', 'description' => 'Front pads', 'quantity' => '1.00', 'position' => 2]);
    $template->lines()->create(['type' => 'note', 'description' => 'Inspect hardware', 'quantity' => '1.00', 'position' => 3]);

    return $template->fresh(['lines', 'category']);
};

$groupsFor = static function (RepairOrder $repairOrder): int {
    return (int) DB::table('repair_order_work_groups')
        ->join('repair_order_concerns', 'repair_order_concerns.id', '=', 'repair_order_work_groups.repair_order_concern_id')
        ->where('repair_order_concerns.repair_order_id', $repairOrder->id)
        ->count();
};

$fieldsFor = static function (RepairOrder $repairOrder, WorkTemplate $template) use ($cachePath): array {
    $template = $template->fresh(['lines', 'category']);

    return [
        'work_template_id' => $template->id,
        'lock_version' => (int) $template->lock_version,
        'preview_fingerprint' => WorkTemplateApplyFingerprint::for($template),
        RepairOrderConcurrency::FIELD => (int) $repairOrder->estimate_version,
        'cache_path' => $cachePath,
    ];
};

$start = static function (string $action, int $userId, string $gate, array $payload) use ($worker, $sanitized): Process {
    $process = new Process(
        [PHP_BINARY, $worker, $action, (string) $userId, $gate, json_encode($payload, JSON_THROW_ON_ERROR)],
        dirname(__DIR__, 2),
        $sanitized,
    );
    $process->setTimeout(40);
    $process->start();

    return $process;
};

$waitMarker = static function (string $marker): void {
    $deadline = microtime(true) + 10;
    while (! is_file($marker) && microtime(true) < $deadline) {
        usleep(20_000);
    }
    if (! is_file($marker)) {
        throw new RuntimeException('Timed out waiting for lock marker '.$marker);
    }
};

$decode = static function (Process $process): array {
    $process->wait();
    if (! $process->isSuccessful()) {
        throw new RuntimeException('Worker failed: '.$process->getErrorOutput().$process->getOutput());
    }

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
};

$race = static function (string $holdAction, array $holdPayload, array $applyPayload, RepairOrder $repairOrder) use ($start, $waitMarker, $decode, $manager, $advisor, $groupsFor): array {
    $marker = sys_get_temp_dir().'/ark-p1c-marker-'.bin2hex(random_bytes(6));
    $gate = sys_get_temp_dir().'/ark-p1c-gate-'.bin2hex(random_bytes(6));
    $holdPayload['marker'] = $marker;
    $holdPayload['hold_us'] = 800_000;
    $holder = $start($holdAction, $manager->id, $gate, $holdPayload);
    file_put_contents($gate, '1');
    $waitMarker($marker);
    $applyGate = sys_get_temp_dir().'/ark-p1c-apply-'.bin2hex(random_bytes(6));
    $apply = $start('apply', $advisor->id, $applyGate, [
        'repair_order_id' => $repairOrder->id,
        'fields' => $applyPayload,
        'cache_path' => $applyPayload['cache_path'],
    ]);
    file_put_contents($applyGate, '1');
    $holderResult = $decode($holder);
    $applyResult = $decode($apply);
    @unlink($marker);
    @unlink($gate);
    @unlink($applyGate);

    return [
        'holder' => $holderResult,
        'apply' => $applyResult,
        'apply_waited' => ($applyResult['finished_at'] ?? 0) >= ($holderResult['released_at'] ?? PHP_FLOAT_MAX),
        'work_groups' => (int) $groupsFor($repairOrder),
        'lines' => (int) DB::table('repair_order_lines')->where('repair_order_id', $repairOrder->id)->count(),
    ];
};

$evidence = [
    'driver' => DB::connection()->getDriverName(),
    'database' => DB::connection()->getDatabaseName(),
    'isolation_default' => DB::selectOne('select @@transaction_isolation as isolation')->isolation,
];

$staleCases = [
    'catalog_edit' => 'hold-edit',
    'line_edit' => 'hold-edit',
    'retirement' => 'hold-retire',
    'category_rename' => 'hold-rename',
    'category_archive' => 'hold-archive',
    'category_reassign' => 'hold-reassign',
    'line_insert' => 'hold-insert-line',
    'line_delete' => 'hold-delete-line',
];

foreach ($staleCases as $name => $action) {
    $order = $makeOrder();
    $job = $makeJob('Stale '.$name);
    $fields = $fieldsFor($order, $job);
    $hold = ['template_id' => $job->id, 'category_id' => $cooling->id, 'quantity' => '2.25', 'title' => 'Edited '.$name];
    $evidence[$name] = $race($action, $hold, $fields, $order);
    $evidence[$name]['template_quantity'] = (string) $job->fresh()->lines()->where('type', 'labor')->value('quantity');
    $evidence[$name]['retired'] = $job->fresh()->retired_at !== null;
}

$freshOrder = $makeOrder();
$freshJob = $makeJob('Fresh locked content');
$freshFields = $fieldsFor($freshOrder, $freshJob);
$freshJob->lines()->where('type', 'labor')->update(['quantity' => '2.75']);
$freshJob->increment('lock_version');
$freshFields = $fieldsFor($freshOrder, $freshJob->fresh(['lines', 'category']));
$freshGate = sys_get_temp_dir().'/ark-p1c-fresh-'.bin2hex(random_bytes(4));
$freshApply = $start('apply', $advisor->id, $freshGate, [
    'repair_order_id' => $freshOrder->id,
    'fields' => $freshFields,
    'cache_path' => $cachePath,
]);
file_put_contents($freshGate, '1');
$evidence['fresh_locked_apply'] = $decode($freshApply);
$evidence['fresh_locked_apply']['written_hours'] = (string) DB::table('repair_order_lines')
    ->where('repair_order_id', $freshOrder->id)
    ->where('type', 'labor')
    ->value('quantity');
@unlink($freshGate);

$sameOrder = $makeOrder();
$sameJob = $makeJob('Same key');
$sameFields = $fieldsFor($sameOrder, $sameJob);
$sameFields[WorksheetMutationIdempotency::FIELD] = 'phase-1c-same-key';
$gateA = sys_get_temp_dir().'/ark-p1c-same-a-'.bin2hex(random_bytes(4));
$gateB = sys_get_temp_dir().'/ark-p1c-same-b-'.bin2hex(random_bytes(4));
$first = $start('apply', $advisor->id, $gateA, ['repair_order_id' => $sameOrder->id, 'fields' => $sameFields, 'cache_path' => $cachePath]);
$second = $start('apply', $advisor->id, $gateB, ['repair_order_id' => $sameOrder->id, 'fields' => $sameFields, 'cache_path' => $cachePath]);
file_put_contents($gateA, '1');
file_put_contents($gateB, '1');
$evidence['same_key'] = [
    'first' => $decode($first),
    'second' => $decode($second),
    'work_groups' => (int) $groupsFor($sameOrder),
];
@unlink($gateA);
@unlink($gateB);

$dupOrder = $makeOrder();
$dupJob = $makeJob('Different keys');
$dupFields = $fieldsFor($dupOrder, $dupJob);
$dupFields[WorksheetMutationIdempotency::FIELD] = 'phase-1c-key-a';
$dupFieldsB = $dupFields;
$dupFieldsB[WorksheetMutationIdempotency::FIELD] = 'phase-1c-key-b';
$gateA = sys_get_temp_dir().'/ark-p1c-dup-a-'.bin2hex(random_bytes(4));
$gateB = sys_get_temp_dir().'/ark-p1c-dup-b-'.bin2hex(random_bytes(4));
$first = $start('apply', $advisor->id, $gateA, ['repair_order_id' => $dupOrder->id, 'fields' => $dupFields, 'cache_path' => $cachePath]);
$second = $start('apply', $advisor->id, $gateB, ['repair_order_id' => $dupOrder->id, 'fields' => $dupFieldsB, 'cache_path' => $cachePath]);
file_put_contents($gateA, '1');
file_put_contents($gateB, '1');
$evidence['different_keys'] = [
    'first' => $decode($first),
    'second' => $decode($second),
    'work_groups' => (int) $groupsFor($dupOrder),
];
@unlink($gateA);
@unlink($gateB);

$intentOrder = $makeOrder();
$intentJob = $makeJob('Intentional duplicate');
$intentFields = $fieldsFor($intentOrder, $intentJob);
$intentFields['confirm_duplicate'] = '1';
$intentFields[WorksheetMutationIdempotency::FIELD] = 'phase-1c-intent-a';
$intentFieldsB = $intentFields;
$intentFieldsB[WorksheetMutationIdempotency::FIELD] = 'phase-1c-intent-b';
$gateA = sys_get_temp_dir().'/ark-p1c-int-a-'.bin2hex(random_bytes(4));
$gateB = sys_get_temp_dir().'/ark-p1c-int-b-'.bin2hex(random_bytes(4));
$first = $start('apply', $advisor->id, $gateA, ['repair_order_id' => $intentOrder->id, 'fields' => $intentFields, 'cache_path' => $cachePath]);
$second = $start('apply', $advisor->id, $gateB, ['repair_order_id' => $intentOrder->id, 'fields' => $intentFieldsB, 'cache_path' => $cachePath]);
file_put_contents($gateA, '1');
file_put_contents($gateB, '1');
$evidence['intentional_duplicate'] = [
    'first' => $decode($first),
    'second' => $decode($second),
    'work_groups' => (int) $groupsFor($intentOrder),
];
@unlink($gateA);
@unlink($gateB);

$roOrder = $makeOrder();
$roJob = $makeJob('RO version');
$roFields = $fieldsFor($roOrder, $roJob);
$marker = sys_get_temp_dir().'/ark-p1c-ro-'.bin2hex(random_bytes(4));
$gate = sys_get_temp_dir().'/ark-p1c-ro-gate-'.bin2hex(random_bytes(4));
$holder = $start('bump-ro', $advisor->id, $gate, [
    'repair_order_id' => $roOrder->id,
    'opened_estimate_version' => (int) $roOrder->estimate_version,
    'marker' => $marker,
    'hold_us' => 800_000,
    'cache_path' => $cachePath,
]);
file_put_contents($gate, '1');
$waitMarker($marker);
$applyGate = sys_get_temp_dir().'/ark-p1c-ro-apply-'.bin2hex(random_bytes(4));
$apply = $start('apply', $advisor->id, $applyGate, [
    'repair_order_id' => $roOrder->id,
    'fields' => $roFields,
    'cache_path' => $cachePath,
]);
file_put_contents($applyGate, '1');
$evidence['repair_order_conflict'] = [
    'holder' => $decode($holder),
    'apply' => $decode($apply),
    'work_groups' => (int) $groupsFor($roOrder),
    'estimate_version' => (int) $roOrder->fresh()->estimate_version,
];
@unlink($marker);
@unlink($gate);
@unlink($applyGate);

$failOrder = $makeOrder();
$failJob = $makeJob('Forced failure');
$failFields = $fieldsFor($failOrder, $failJob);
$failFields[WorksheetMutationIdempotency::FIELD] = 'phase-1c-forced-failure';
DB::statement('SET FOREIGN_KEY_CHECKS=0');
DB::statement('RENAME TABLE repair_order_lines TO repair_order_lines_held');
DB::statement('SET FOREIGN_KEY_CHECKS=1');
$failGate = sys_get_temp_dir().'/ark-p1c-fail-'.bin2hex(random_bytes(4));
$failed = $start('apply', $advisor->id, $failGate, [
    'repair_order_id' => $failOrder->id,
    'fields' => $failFields,
    'cache_path' => $cachePath,
]);
file_put_contents($failGate, '1');
$failedResult = $decode($failed);
DB::statement('SET FOREIGN_KEY_CHECKS=0');
DB::statement('RENAME TABLE repair_order_lines_held TO repair_order_lines');
DB::statement('SET FOREIGN_KEY_CHECKS=1');
$evidence['forced_failure'] = [
    'failed' => $failedResult,
    'work_groups_after_failure' => (int) $groupsFor($failOrder),
    'lines_after_failure' => (int) DB::table('repair_order_lines')->where('repair_order_id', $failOrder->id)->count(),
];
$retryGate = sys_get_temp_dir().'/ark-p1c-retry-'.bin2hex(random_bytes(4));
$retry = $start('apply', $advisor->id, $retryGate, [
    'repair_order_id' => $failOrder->id,
    'fields' => $failFields,
    'cache_path' => $cachePath,
]);
file_put_contents($retryGate, '1');
$evidence['forced_failure']['retry'] = $decode($retry);
$evidence['forced_failure']['work_groups_after_retry'] = (int) $groupsFor($failOrder);
@unlink($failGate);
@unlink($retryGate);

$lockOrder = [];
for ($i = 0; $i < 4; $i++) {
    $order = $makeOrder();
    $job = $makeJob('Lock order '.$i);
    $fields = $fieldsFor($order, $job);
    $raceResult = $race('hold-edit', [
        'template_id' => $job->id,
        'quantity' => '3.00',
        'cache_path' => $cachePath,
    ], $fields, $order);
    $raceResult['quantity'] = (string) $job->fresh()->lines()->where('type', 'labor')->value('quantity');
    $lockOrder[] = $raceResult;
}
$evidence['unordered_catalog_vs_apply'] = $lockOrder;

$follow = static function (RepairOrder $repairOrder, WorkTemplate $job, array $extra) use ($start, $decode, $advisor, $fieldsFor, $cachePath): array {
    $fields = array_merge($fieldsFor($repairOrder->fresh(), $job->fresh(['lines', 'category'])), $extra);
    $gate = sys_get_temp_dir().'/ark-p1c-follow-'.bin2hex(random_bytes(4));
    $process = $start('apply', $advisor->id, $gate, [
        'repair_order_id' => $repairOrder->id,
        'fields' => $fields,
        'cache_path' => $cachePath,
    ]);
    file_put_contents($gate, '1');
    $result = $decode($process);
    @unlink($gate);

    return $result;
};

$cacheFiles = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cachePath, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    $cacheFiles[] = substr($file->getPathname(), strlen($cachePath) + 1);
}
$evidence['same_key']['cache_files'] = $cacheFiles;
$evidence['same_key']['cache_path'] = $cachePath;
$evidence['same_key']['retry'] = $follow($sameOrder, $sameJob, [
    WorksheetMutationIdempotency::FIELD => 'phase-1c-same-key',
]);
$evidence['same_key']['work_groups_after_retry'] = $groupsFor($sameOrder);

$evidence['different_keys']['unconfirmed_retry'] = $follow($dupOrder, $dupJob, [
    WorksheetMutationIdempotency::FIELD => 'phase-1c-key-c',
]);
$evidence['different_keys']['work_groups_after_unconfirmed_retry'] = $groupsFor($dupOrder);

$evidence['intentional_duplicate']['confirmed_retry'] = $follow($intentOrder, $intentJob, [
    WorksheetMutationIdempotency::FIELD => 'phase-1c-intent-c',
    'confirm_duplicate' => '1',
]);
$evidence['intentional_duplicate']['work_groups_after_confirmed_retry'] = $groupsFor($intentOrder);

$second = $mysql['database'].'b';
AssertDisposableTestDatabase::abortUnlessSafe('testing', 'mysql', $second, 'mysql');
$pdo = DB::connection()->getPdo();
$pdo->exec('CREATE DATABASE `'.$second.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $pdo->exec('CREATE TABLE `'.$second.'`.`'.$table.'` LIKE `'.$mysql['database'].'`.`'.$table.'`');
    }
    $pdo->exec('INSERT INTO `'.$second.'`.`work_templates` (id, title, description, position, lock_version, recommendation_intent, information_only, created_at, updated_at) VALUES (1, \'Other shop job\', \'Hidden\', 1, 1, \'maintenance\', 0, NOW(), NOW())');
    $pdo->exec('INSERT INTO `'.$second.'`.`work_template_lines` (id, work_template_id, type, description, quantity, position, created_at, updated_at) VALUES (1, 1, \'labor\', \'Other shop labor\', 9.25, 1, NOW(), NOW())');
    $categoryTable = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ".$pdo->quote($second)." AND table_name = 'work_template_categories'")->fetchColumn();
    if ((int) $categoryTable === 1) {
        $pdo->exec('INSERT INTO `'.$second.'`.`work_template_categories` (id, `key`, name, name_normalized, position, created_at, updated_at) VALUES (1, \'other-shop\', \'Other shop category\', \'other shop category\', 1, NOW(), NOW())');
    }
    $pdo->exec('INSERT INTO `'.$second.'`.`customers` (id, first_name, last_name, phone, created_at, updated_at) VALUES (1, \'OtherShopRecall\', \'Hidden\', \'555-0101\', NOW(), NOW())');
    $pdo->exec('INSERT INTO `'.$second.'`.`vehicles` (id, customer_id, year, make, model, created_at, updated_at) VALUES (1, 1, 2018, \'Honda\', \'Civic\', NOW(), NOW())');
    $pdo->exec('INSERT INTO `'.$second.'`.`repair_orders` (id, customer_id, vehicle_id, status, concern_summary, estimate_version, created_at, updated_at) VALUES (1, 1, 1, \'closed\', \'Other shop concern\', 1, NOW(), NOW())');
    $pdo->exec('INSERT INTO `'.$second.'`.`repair_order_concerns` (id, repair_order_id, summary, disposition, position, created_at, updated_at) VALUES (1, 1, \'Other shop concern\', \'approved\', 1, NOW(), NOW())');
    $pdo->exec('INSERT INTO `'.$second.'`.`repair_order_work_groups` (id, repair_order_concern_id, title, position, created_from_template_id, created_at, updated_at) VALUES (1, 1, \'Other shop action\', 1, 1, NOW(), NOW())');
    $pdo->exec('INSERT INTO `'.$second.'`.`repair_order_lines` (id, repair_order_id, repair_order_concern_id, repair_order_work_group_id, type, description, quantity, unit_price_cents, labor_entered_hours, labor_billed_hours, subtotal_cents, total_cents, created_at, updated_at) VALUES (1, 1, 1, 1, \'labor\', \'Other shop labor\', 9.25, 10000, 9.25, 9.25, 92500, 92500, NOW(), NOW())');

    $localOrder = $freshOrder->fresh();
    $localTemplate = WorkTemplate::query()->whereKey(1)->firstOrFail();
    $searchRequest = Request::create('/app/work-templates/search', 'GET', ['q' => 'Other shop job']);
    $searchPayload = app(WorkTemplateSearchController::class)($searchRequest)->getData(true);
    $previewRequest = Request::create('/preview', 'GET');
    $previewPayload = app(WorkTemplatePreviewController::class)(
        $previewRequest,
        $localOrder,
        $localTemplate,
        app(AppliedCannedJobDuplicates::class),
    )->getData(true);
    $recallRequest = Request::create('/recall', 'GET');
    $recallPayload = app(HistoricalWorkRecallController::class)(
        $recallRequest,
        $localOrder,
        $localTemplate,
        app(ResolveHistoricalWorkRecall::class),
    )->getData(true);
    $foreignApply = $start('apply', $advisor->id, '', [
        'repair_order_id' => $localOrder->id,
        'fields' => [
            'work_template_id' => 1,
            'lock_version' => 1,
            'preview_fingerprint' => str_repeat('a', 64),
            RepairOrderConcurrency::FIELD => (int) $localOrder->estimate_version,
        ],
        'cache_path' => $cachePath,
    ]);
    $foreignApplyResult = $decode($foreignApply);
    $encoded = json_encode([$searchPayload, $previewPayload, $recallPayload], JSON_THROW_ON_ERROR);

    $visible = WorkTemplate::query()->whereKey(1)->value('title');
    $searchHit = WorkTemplate::query()->where('title', 'Other shop job')->exists();
    $evidence['tenant'] = [
        'other_database' => $second,
        'other_title' => $pdo->query('SELECT title FROM `'.$second.'`.`work_templates` WHERE id = 1')->fetchColumn(),
        'other_category' => $pdo->query('SELECT name FROM `'.$second.'`.`work_template_categories` WHERE id = 1')->fetchColumn(),
        'other_concern' => $pdo->query('SELECT summary FROM `'.$second.'`.`repair_order_concerns` WHERE id = 1')->fetchColumn(),
        'local_title_for_id_1' => $visible,
        'local_search_saw_other_shop' => $searchHit || collect($searchPayload['templates'] ?? [])->contains(fn ($row) => ($row['title'] ?? '') === 'Other shop job'),
        'preview_title' => $previewPayload['preview']['title'] ?? null,
        'preview_saw_other_shop' => str_contains(json_encode($previewPayload), 'Other shop'),
        'recall_saw_other_shop' => str_contains(json_encode($recallPayload), 'OtherShopRecall') || str_contains(json_encode($recallPayload), '9.25'),
        'duplicate_saw_other_shop' => str_contains(json_encode($previewPayload['duplicates'] ?? []), 'Other shop'),
        'foreign_fingerprint_status' => $foreignApplyResult['status'] ?? null,
        'local_groups_after_foreign_fingerprint' => (int) $groupsFor($localOrder),
        'other_work_groups' => (int) $pdo->query('SELECT COUNT(*) FROM `'.$second.'`.`repair_order_work_groups`')->fetchColumn(),
        'payload_mentions_other_shop' => str_contains($encoded, 'Other shop') || str_contains($encoded, 'OtherShopRecall'),
    ];
} finally {
    $pdo->exec('DROP DATABASE `'.$second.'`');
}

$evidence['lock_wait_probe'] = DB::select('select @@innodb_lock_wait_timeout as timeout');

echo json_encode($evidence, JSON_THROW_ON_ERROR);
