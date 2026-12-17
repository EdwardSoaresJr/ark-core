<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$root = dirname(__DIR__, 2);
$prior = glob($root.'/database/migrations/*.php') ?: [];
sort($prior);
foreach ($prior as $path) {
    if (basename($path) >= '2026_12_16_240000_create_estimate_presentation_revisions.php') {
        continue;
    }
    if ($kernel->call('migrate', ['--force' => true, '--path' => 'database/migrations/'.basename($path)]) !== 0) {
        throw new RuntimeException('Prior MySQL migration failed: '.basename($path));
    }
}

$now = now();
$customerId = DB::table('customers')->insertGetId([
    'first_name' => 'Hist',
    'last_name' => 'Mysql',
    'phone' => '7195550199',
    'customer_type' => 'Retail',
    'created_at' => $now,
    'updated_at' => $now,
]);
$vehicleId = DB::table('vehicles')->insertGetId([
    'customer_id' => $customerId,
    'year' => 2015,
    'make' => 'Toyota',
    'model' => 'Yaris',
    'created_at' => $now,
    'updated_at' => $now,
]);
$makeRo = static function (int $number, string $status, ?string $closedAt = null) use ($customerId, $vehicleId, $now): int {
    return DB::table('repair_orders')->insertGetId([
        'repair_order_id' => $number,
        'customer_id' => $customerId,
        'vehicle_id' => $vehicleId,
        'status' => $status,
        'concern_summary' => $status.' visit',
        'closed_at' => $closedAt,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
};
$addConcern = static function (int $repairOrderId, string $summary, string $disposition, int $position = 1) use ($now): void {
    DB::table('repair_order_concerns')->insert([
        'repair_order_id' => $repairOrderId,
        'summary' => $summary,
        'disposition' => $disposition,
        'position' => $position,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
};

$recommended = $makeRo(201, 'waiting_approval');
$addConcern($recommended, 'Historical recommended pads', 'recommended');
DB::table('estimate_access_tokens')->insert([
    'repair_order_id' => $recommended,
    'token_hash' => hash('sha256', str_repeat('m', 64)),
    'created_at' => $now,
    'updated_at' => $now,
]);
$approved = $makeRo(202, 'approved');
$addConcern($approved, 'Historical approved pads', 'approved');
$draft = $makeRo(203, 'estimate');
$addConcern($draft, 'Historical draft title', 'draft');
$closed = $makeRo(204, 'closed', $now->toDateTimeString());
$addConcern($closed, 'Closed recommended pads', 'recommended');
$mixed = $makeRo(205, 'waiting_approval');
$addConcern($mixed, 'Approved history', 'approved');
$addConcern($mixed, 'Later recommended seal', 'recommended', 2);

if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('MySQL presentation migration failed.');
}

$classified = DB::table('repair_orders')->orderBy('id')->get(['repair_order_id', 'status', 'presentation_review_required', 'presentation_review_reason', 'current_presentation_revision_id'])
    ->map(fn ($row): array => [
        'repair_order_id' => $row->repair_order_id,
        'status' => $row->status,
        'review' => (bool) $row->presentation_review_required,
        'reason' => $row->presentation_review_reason,
        'revision' => $row->current_presentation_revision_id,
    ])->all();

$retry = $kernel->call('migrate', ['--force' => true]);
$rollback = $kernel->call('migrate:rollback', ['--step' => 1, '--force' => true]);
$afterRollback = [
    'table' => Schema::hasTable('estimate_presentation_revisions'),
    'review_column' => Schema::hasColumn('repair_orders', 'presentation_review_required'),
    'revoked_at' => Schema::hasColumn('estimate_access_tokens', 'revoked_at'),
];
$reapply = $kernel->call('migrate', ['--force' => true]);

echo json_encode([
    'driver' => 'mysql',
    'database' => $mysql['database'],
    'classified' => $classified,
    'presentation_rows' => DB::table('estimate_presentation_revisions')->count(),
    'retry_exit' => $retry,
    'rollback_exit' => $rollback,
    'rollback' => $afterRollback,
    'reapply_exit' => $reapply,
    'reapply_rows' => DB::table('estimate_presentation_revisions')->count(),
], JSON_THROW_ON_ERROR);
