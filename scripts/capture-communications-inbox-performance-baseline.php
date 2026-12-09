<?php

use App\Ark\Install\InstallationState;
use App\Ark\Operations\RepairOrders\RepairOrderReadCache;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Settings\ShopSettingsSchema;
use App\Ark\Operations\Workstations\WorkstationPresence;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Tests\Support\TestEnvironment;

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/tests/Support/CommunicationsInboxPerformanceBaseline.php';

TestEnvironment::initialize();
$app = require dirname(__DIR__).'/bootstrap/app.php';
TestEnvironment::configureApplication($app);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($kernel->call('migrate', ['--force' => true, '--quiet' => true]) !== 0) {
    fwrite(STDERR, "Isolated sqlite migrations failed.\n");
    exit(1);
}

$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true, '--quiet' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true, '--quiet' => true]);
InstallationState::markInstalled();
ShopSettings::forgetCurrent();
ShopSettingsSchema::flush();
RepairOrderReadCache::beginUnitOfWork();
$settings = ShopSettings::current();
$settingsUpdates = [
    'learn_training_gate_enabled' => false,
    'telephony_call_flow' => array_merge(
        ShopSettings::defaultTelephonyCallFlow(),
        ['comms_attention_gate_enabled' => false],
    ),
];
if (! filled($settings->shop_timezone)) {
    $settingsUpdates['shop_timezone'] = ShopSettings::INSTALL_DEFAULT_TIMEZONE;
}
$settings->update($settingsUpdates);
ShopDisplayTimezone::apply();
Http::fake();
session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);

$snapshot = captureCommunicationsInboxPerformanceBaseline();
$snapshot['environment'] = [
    'php_version' => PHP_VERSION,
    'db_connection' => config('database.default'),
    'db_database' => config('database.connections.'.config('database.default').'.database'),
    'app_env' => config('app.env'),
];
$snapshot['git_head'] = trim((string) shell_exec('git rev-parse HEAD'));

echo json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";