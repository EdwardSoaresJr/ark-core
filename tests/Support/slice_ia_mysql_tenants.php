<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\InspectionAccessToken;
use App\Ark\Operations\Portal\RepairOrderPortalAccess;
use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertDisposableTestDatabase;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$role = $argv[1] ?? 'parent';
if ($role !== 'parent') {
    throw new RuntimeException('Tenant helper is parent-only.');
}

$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config(['app.display_timezone' => 'America/Denver']);

if ($kernel->call('migrate', ['--force' => true, '--quiet' => true]) !== 0) {
    throw new RuntimeException('Tenant shop A migrations failed.');
}
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);
\App\Ark\Operations\Settings\ShopSettings::current()->update([
    'shop_timezone' => 'America/Denver',
    'portal_signature_required' => false,
    'tax_enabled' => true,
]);

$advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
$customer = Customer::query()->create([
    'first_name' => 'Tenant',
    'last_name' => 'ShopA',
    'phone' => '7195558801',
    'customer_type' => 'Retail',
]);
$vehicle = Vehicle::query()->create([
    'customer_id' => $customer->id,
    'year' => 2018,
    'make' => 'Honda',
    'model' => 'Civic',
]);
$repairOrder = RepairOrder::query()->create([
    'customer_id' => $customer->id,
    'vehicle_id' => $vehicle->id,
    'status' => RepairOrderStatus::WaitingApproval,
    'concern_summary' => 'Shop A noise',
]);
$concern = RepairOrderConcern::query()->create([
    'repair_order_id' => $repairOrder->id,
    'summary' => 'Shop A pads',
    'disposition' => RepairOrderConcernDisposition::Recommended,
    'position' => 1,
]);
RepairOrderLine::query()->create([
    'repair_order_id' => $repairOrder->id,
    'repair_order_concern_id' => $concern->id,
    'type' => RepairOrderLineType::Labor,
    'description' => 'Shop A labor',
    'quantity' => '1.00',
    'unit_price_cents' => 15000,
    'subtotal_cents' => 15000,
    'total_cents' => 15000,
]);
$revision = app(PresentEstimateAction::class)->execute($repairOrder->fresh(), $advisor);
EstimateAccessToken::createForPlainToken($repairOrder, str_repeat('a', 64));
InspectionAccessToken::query()->create([
    'repair_order_id' => $repairOrder->id,
    'token_hash' => InspectionAccessToken::hashPlainToken(str_repeat('i', 64)),
]);
RepairOrderPortalAccess::query()->create([
    'repair_order_id' => $repairOrder->id,
    'public_code' => 'SHOPAA',
    'token_hash' => RepairOrderPortalAccess::hashPlainToken('SHOPAA'),
]);

$shopA = [
    'database' => $mysql['database'],
    'repair_order_id' => $repairOrder->id,
    'revision_id' => $revision->id,
    'pdf_path' => $revision->pdf_path,
    'token_hash' => EstimateAccessToken::hashPlainToken(str_repeat('a', 64)),
    'token_count' => EstimateAccessToken::query()->count(),
    'inspection_count' => InspectionAccessToken::query()->count(),
    'hub_count' => RepairOrderPortalAccess::query()->count(),
    'approval_count' => DB::table('approval_events')->count(),
    'revision_summary' => data_get($revision->snapshot_json, 'concerns.0.summary'),
];

$contextPath = getenv('ARK_TEST_MYSQL_CONTEXT');
$context = json_decode((string) file_get_contents($contextPath), true, flags: JSON_THROW_ON_ERROR);
$shopBName = $mysql['database_prefix'].'_b'.substr((string) $context['nonce'], 0, 12);
AssertDisposableTestDatabase::abortUnlessSafe('testing', 'mysql', $shopBName, 'mysql');

$pdo = new PDO(
    'mysql:host='.$mysql['host'].';port='.$mysql['port'].';charset=utf8mb4',
    $mysql['username'],
    $mysql['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$pdo->exec('CREATE DATABASE `'.$shopBName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

try {
    $tables = $pdo->query('SHOW TABLES FROM `'.$mysql['database'].'`')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $pdo->exec('CREATE TABLE `'.$shopBName.'`.`'.$table.'` LIKE `'.$mysql['database'].'`.`'.$table.'`');
        $columns = $pdo->query('SHOW COLUMNS FROM `'.$mysql['database'].'`.`'.$table.'`')->fetchAll(PDO::FETCH_ASSOC);
        $writable = [];
        foreach ($columns as $column) {
            if (! str_contains(strtolower((string) ($column['Extra'] ?? '')), 'generated')) {
                $writable[] = '`'.$column['Field'].'`';
            }
        }
        $columnSql = implode(', ', $writable);
        $pdo->exec('INSERT INTO `'.$shopBName.'`.`'.$table.'` ('.$columnSql.') SELECT '.$columnSql.' FROM `'.$mysql['database'].'`.`'.$table.'`');
    }

    $shopBToken = EstimateAccessToken::hashPlainToken(str_repeat('b', 64));
    $snapshot = json_decode((string) $pdo->query(
        'SELECT snapshot_json FROM `'.$shopBName.'`.estimate_presentation_revisions WHERE id = '.(int) $shopA['revision_id']
    )->fetchColumn(), true, flags: JSON_THROW_ON_ERROR);
    $snapshot['concerns'][0]['summary'] = 'Shop B pads';
    $update = $pdo->prepare(
        'UPDATE `'.$shopBName.'`.estimate_presentation_revisions SET snapshot_json = ? WHERE id = ?'
    );
    $update->execute([json_encode($snapshot, JSON_THROW_ON_ERROR), $shopA['revision_id']]);
    $pdo->prepare('UPDATE `'.$shopBName.'`.repair_order_concerns SET summary = ? WHERE id = ?')
        ->execute(['Shop B pads', $concern->id]);
    $pdo->exec('DELETE FROM `'.$shopBName.'`.estimate_access_tokens');
    $pdo->prepare(
        'INSERT INTO `'.$shopBName.'`.estimate_access_tokens (repair_order_id, token_hash, created_at, updated_at) VALUES (?, ?, NOW(), NOW())'
    )->execute([$shopA['repair_order_id'], $shopBToken]);

    $shopBSummary = json_decode((string) $pdo->query(
        'SELECT snapshot_json FROM `'.$shopBName.'`.estimate_presentation_revisions WHERE id = '.(int) $shopA['revision_id']
    )->fetchColumn(), true, flags: JSON_THROW_ON_ERROR)['concerns'][0]['summary'] ?? null;
    $shopBTokenCount = (int) $pdo->query('SELECT COUNT(*) FROM `'.$shopBName.'`.estimate_access_tokens')->fetchColumn();
    $shopBHasShopAToken = (int) $pdo->query(
        'SELECT COUNT(*) FROM `'.$shopBName.'`.estimate_access_tokens WHERE token_hash = '.$pdo->quote($shopA['token_hash'])
    )->fetchColumn();
    $shopAHasShopBToken = EstimateAccessToken::query()->where('token_hash', $shopBToken)->exists();
    $shopASummary = data_get(
        \App\Ark\Operations\Presentation\EstimatePresentationRevision::query()->find($shopA['revision_id'])?->snapshot_json,
        'concerns.0.summary',
    );

    $shopB = [
        'database' => $shopBName,
        'repair_order_id' => (int) $pdo->query('SELECT id FROM `'.$shopBName.'`.repair_orders ORDER BY id LIMIT 1')->fetchColumn(),
        'revision_id' => (int) $pdo->query('SELECT id FROM `'.$shopBName.'`.estimate_presentation_revisions ORDER BY id LIMIT 1')->fetchColumn(),
        'same_repair_order_id' => true,
        'same_revision_id' => true,
        'shop_b_revision_summary' => $shopBSummary,
        'looked_up_revision_summary' => $shopASummary,
        'token_count' => $shopBTokenCount,
        'shop_b_has_shop_a_token' => $shopBHasShopAToken > 0,
        'shop_a_has_shop_b_token' => $shopAHasShopBToken,
        'inspection_count' => (int) $pdo->query('SELECT COUNT(*) FROM `'.$shopBName.'`.inspection_access_tokens')->fetchColumn(),
        'hub_count' => (int) $pdo->query('SELECT COUNT(*) FROM `'.$shopBName.'`.repair_order_portal_accesses')->fetchColumn(),
        'approval_count' => (int) $pdo->query('SELECT COUNT(*) FROM `'.$shopBName.'`.approval_events')->fetchColumn(),
        'pdf_path' => (string) $pdo->query(
            'SELECT pdf_path FROM `'.$shopBName.'`.estimate_presentation_revisions WHERE id = '.(int) $shopA['revision_id']
        )->fetchColumn(),
        'connection_guard' => 'Laravel stayed on the runner-owned shop A database. Shop B was read through a separate PDO connection.',
    ];
    $shopB['same_repair_order_id'] = $shopB['repair_order_id'] === (int) $shopA['repair_order_id'];
    $shopB['same_revision_id'] = $shopB['revision_id'] === (int) $shopA['revision_id'];
} finally {
    $pdo->exec('DROP DATABASE `'.$shopBName.'`');
}

echo json_encode([
    'driver' => 'mysql',
    'shop_a' => $shopA,
    'shop_b' => $shopB,
    'isolated' => ($shopA['revision_summary'] ?? null) === 'Shop A pads'
        && ($shopB['shop_b_revision_summary'] ?? null) === 'Shop B pads'
        && ($shopB['looked_up_revision_summary'] ?? null) === 'Shop A pads'
        && ($shopB['shop_b_has_shop_a_token'] ?? true) === false
        && ($shopB['shop_a_has_shop_b_token'] ?? true) === false,
    'pdf_paths_collide' => ($shopA['pdf_path'] ?? null) === ($shopB['pdf_path'] ?? null),
], JSON_THROW_ON_ERROR);
