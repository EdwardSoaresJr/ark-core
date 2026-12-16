<?php

/**
 * Disposable MySQL helper for Phase 1a create-only review confirmation atomicity.
 * Invoked only through DisposableMySqlIntegration::run().
 */

use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\WorkTemplates\CannedJobCreateReview;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateSettingsController;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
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
ShopSettings::current()->update(['shop_timezone' => 'America/Denver']);
ShopDisplayTimezone::apply();

config(['session.driver' => 'database']);
app('session')->forgetDrivers();

$creator = User::factory()->create();
$creator->givePermissionTo([
    ArkCapability::OperationsAccess->value,
    ArkCapability::CannedJobsCreate->value,
]);
$creator = $creator->fresh();

$source = WorkTemplate::query()->create([
    'title' => 'Priced brakes',
    'description' => 'Pads',
    'position' => 1,
    'lock_version' => 1,
]);
$source->lines()->create([
    'type' => 'labor',
    'description' => 'Labor',
    'quantity' => '1.50',
    'unit_price_cents' => 18500,
    'position' => 1,
]);
$source->lines()->create([
    'type' => 'part',
    'description' => 'Pads',
    'quantity' => '1.00',
    'unit_price_cents' => 8999,
    'part_cost_cents' => 4250,
    'position' => 2,
]);
$source = $source->fresh('lines');

$reviewToken = static function (string $html): string {
    if (preg_match('/name="review_token" value="([a-f0-9]{64})"/', $html, $match) !== 1) {
        throw new RuntimeException('Review token missing from confirmation view.');
    }

    return $match[1];
};

$startSession = static function () use ($creator): Store {
    app('session')->forgetDrivers();
    $store = app('session')->driver('database');
    $store->setId(bin2hex(random_bytes(20)));
    $store->start();
    auth()->setUser($creator);

    return $store;
};

$issueRequest = static function (Store $store, array $input = []) use ($creator): Request {
    $request = Request::create('/operations/canned-jobs', 'POST', $input);
    $request->setLaravelSession($store);
    $request->setUserResolver(static fn () => $creator);

    return $request;
};

$controller = app(WorkTemplateSettingsController::class);
$worker = dirname(__FILE__).'/canned_jobs_phase_1a_review_mysql_worker.php';
$environment = getenv();
$sanitized = array_fill_keys(array_unique(array_merge(array_keys($environment), array_keys($_ENV), array_keys($_SERVER))), false);
$sanitized = array_merge($sanitized, DisposableMySqlIntegration::subprocessEnvironment((string) getenv('ARK_TEST_MYSQL_CONTEXT')));

$createPayload = [
    'title' => 'Concurrent create only',
    'description' => 'Review me',
    'recommendation_intent' => 'maintenance',
    'lines' => [
        ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00'],
    ],
];

$createSession = $startSession();
$createReview = $controller->store($issueRequest($createSession, $createPayload));
$createSession->save();
$createToken = $reviewToken($createReview->render());
$createConfirm = array_merge($createPayload, ['review_token' => $createToken]);
$createGate = sys_get_temp_dir().'/ark-canned-create-gate-'.bin2hex(random_bytes(8));

$createFirst = new Process([
    PHP_BINARY, $worker, 'confirm-create', $createSession->getId(), (string) $creator->id, $createGate, json_encode($createConfirm, JSON_THROW_ON_ERROR),
], dirname(__DIR__, 2), $sanitized);
$createSecond = new Process([
    PHP_BINARY, $worker, 'confirm-create', $createSession->getId(), (string) $creator->id, $createGate, json_encode($createConfirm, JSON_THROW_ON_ERROR),
], dirname(__DIR__, 2), $sanitized);
$createFirst->setTimeout(60);
$createSecond->setTimeout(60);
$createFirst->start();
$createSecond->start();
usleep(150_000);
file_put_contents($createGate, '1');
$createFirst->wait();
$createSecond->wait();
@unlink($createGate);

if (! $createFirst->isSuccessful() || ! $createSecond->isSuccessful()) {
    throw new RuntimeException('Simultaneous create confirmation failed: '.$createFirst->getErrorOutput().$createSecond->getErrorOutput());
}

$createConcurrency = [
    'first' => json_decode($createFirst->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'second' => json_decode($createSecond->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'created' => WorkTemplate::query()->where('title', 'Concurrent create only')->count(),
    'consumed' => DB::table(CannedJobCreateReview::TABLE)
        ->where('token_hash', hash('sha256', $createToken))
        ->whereNotNull('consumed_at')
        ->count(),
];

$duplicatePayload = [
    'title' => 'Priced brakes (copy)',
    'description' => 'Pads',
    'recommendation_intent' => 'maintenance',
    'recommendation_posture' => '',
    'lines' => [
        ['type' => 'labor', 'description' => 'Labor', 'quantity' => '1.50', 'unit_price' => '', 'part_cost' => ''],
        ['type' => 'part', 'description' => 'Pads', 'quantity' => '1.00', 'unit_price' => '', 'part_cost' => ''],
    ],
];

$duplicateSession = $startSession();
$duplicateReview = $controller->duplicate($issueRequest($duplicateSession), $source);
$duplicateSession->save();
$duplicateToken = $reviewToken($duplicateReview->render());
$duplicateConfirm = array_merge($duplicatePayload, ['review_token' => $duplicateToken]);
$duplicateGate = sys_get_temp_dir().'/ark-canned-dup-gate-'.bin2hex(random_bytes(8));

$duplicateFirst = new Process([
    PHP_BINARY, $worker, 'confirm-duplicate', $duplicateSession->getId(), (string) $creator->id, $duplicateGate, json_encode($duplicateConfirm, JSON_THROW_ON_ERROR), (string) $source->id,
], dirname(__DIR__, 2), $sanitized);
$duplicateSecond = new Process([
    PHP_BINARY, $worker, 'confirm-duplicate', $duplicateSession->getId(), (string) $creator->id, $duplicateGate, json_encode($duplicateConfirm, JSON_THROW_ON_ERROR), (string) $source->id,
], dirname(__DIR__, 2), $sanitized);
$duplicateFirst->setTimeout(60);
$duplicateSecond->setTimeout(60);
$duplicateFirst->start();
$duplicateSecond->start();
usleep(150_000);
file_put_contents($duplicateGate, '1');
$duplicateFirst->wait();
$duplicateSecond->wait();
@unlink($duplicateGate);

if (! $duplicateFirst->isSuccessful() || ! $duplicateSecond->isSuccessful()) {
    throw new RuntimeException('Simultaneous duplicate confirmation failed: '.$duplicateFirst->getErrorOutput().$duplicateSecond->getErrorOutput());
}

$duplicateConcurrency = [
    'first' => json_decode($duplicateFirst->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'second' => json_decode($duplicateSecond->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'copies' => WorkTemplate::query()->where('title', 'Priced brakes (copy)')->count(),
];

$interveningSession = $startSession();
$interveningReview = $controller->duplicate($issueRequest($interveningSession), $source->fresh());
$interveningSession->save();
$interveningToken = $reviewToken($interveningReview->render());
$interveningConfirm = array_merge($duplicatePayload, ['review_token' => $interveningToken]);
$heldFile = sys_get_temp_dir().'/ark-canned-held-'.bin2hex(random_bytes(8));
$releaseFile = sys_get_temp_dir().'/ark-canned-release-'.bin2hex(random_bytes(8));
$confirmGate = sys_get_temp_dir().'/ark-canned-intervening-gate-'.bin2hex(random_bytes(8));

$editor = new Process([
    PHP_BINARY, $worker, 'hold-source', (string) $source->id, $heldFile, $releaseFile,
], dirname(__DIR__, 2), $sanitized);
$confirmer = new Process([
    PHP_BINARY, $worker, 'confirm-duplicate', $interveningSession->getId(), (string) $creator->id, $confirmGate, json_encode($interveningConfirm, JSON_THROW_ON_ERROR), (string) $source->id,
], dirname(__DIR__, 2), $sanitized);
$editor->setTimeout(60);
$confirmer->setTimeout(60);
$editor->start();
$heldDeadline = microtime(true) + 20;
while (! is_file($heldFile)) {
    if (microtime(true) > $heldDeadline) {
        throw new RuntimeException('Source editor did not take the row lock: '.$editor->getErrorOutput());
    }
    usleep(10_000);
}
$confirmer->start();
usleep(150_000);
file_put_contents($confirmGate, '1');
usleep(250_000);
file_put_contents($releaseFile, '1');
$editor->wait();
$confirmer->wait();
@unlink($heldFile);
@unlink($releaseFile);
@unlink($confirmGate);

if (! $editor->isSuccessful() || ! $confirmer->isSuccessful()) {
    throw new RuntimeException('Intervening source edit confirmation failed: '.$editor->getErrorOutput().$confirmer->getErrorOutput());
}

$intervening = [
    'editor' => json_decode($editor->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'confirm' => json_decode($confirmer->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    'source_title' => $source->fresh()->title,
    'copies_of_intervening' => WorkTemplate::query()->where('title', 'Intervening source edit (copy)')->count(),
    'original_copies' => WorkTemplate::query()->where('title', 'Priced brakes (copy)')->count(),
];

echo json_encode([
    'driver' => config('database.default'),
    'database' => $mysql['database'],
    'session_driver' => config('session.driver'),
    'session_block' => config('session.block'),
    'create' => $createConcurrency,
    'duplicate' => $duplicateConcurrency,
    'intervening' => $intervening,
], JSON_THROW_ON_ERROR);
