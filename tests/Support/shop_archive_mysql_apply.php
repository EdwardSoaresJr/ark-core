<?php

use App\Ark\Install\InstallationState;
use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchiveMysqlValueNormalizer;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\ShopArchiveFixtures;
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
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true, '--quiet' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true, '--quiet' => true]);
InstallationState::markInstalled();

$normalizer = new ShopArchiveMysqlValueNormalizer;
$normalizerErrors = [];
$expectations = [
    ['2026-12-01T12:00:00Z', '2026-12-01 12:00:00'],
    ['2026-02-28T23:59:59Z', '2026-02-28 23:59:59'],
    ['2024-02-29T12:00:00+00:00', '2024-02-29 12:00:00'],
    ['2026-06-15T10:30:00-06:00', '2026-06-15 16:30:00'],
    ['2026-06-15 10:30:00.123456', '2026-06-15 10:30:00'],
];
foreach ($expectations as [$input, $expected]) {
    $actual = $normalizer->normalize('customers', 'created_at', $input);
    if ($actual !== $expected) {
        $normalizerErrors[] = "{$input} expected {$expected}, got {$actual}";
    }
}
if ($normalizer->normalize('customers', 'created_at', null) !== null) {
    $normalizerErrors[] = 'null timestamp expected null';
}
try {
    $normalizer->normalize('customers', 'created_at', 'not-a-date');
    $normalizerErrors[] = 'invalid timestamp should throw';
} catch (ShopArchiveException) {
    // expected
}

$importer = new ShopArchiveStagedImporter;
$root = ShopArchiveFixtures::writeMinimalApplyDirectory(sys_get_temp_dir().'/psa-mysql-apply-'.bin2hex(random_bytes(6)));
$report = $importer->apply($root);

$created = (string) DB::table('customers')->value('created_at');
$autoIncrement = (int) (DB::selectOne("SHOW TABLE STATUS LIKE 'customers'")->Auto_increment ?? 0);

echo json_encode([
    'normalizer_errors' => $normalizerErrors,
    'stage' => $report['stage'] ?? null,
    'created_at' => $created,
    'expected_created_at' => '2026-12-01 12:00:00',
    'ledger_cents' => (int) DB::table('repair_order_ledger_entries')->sum('amount_cents'),
    'driver' => DB::connection()->getDriverName(),
    'sequence_auto_increment' => $autoIncrement,
], JSON_THROW_ON_ERROR);