<?php

/**
 * Disposable MySQL worker for overlapping create-only review confirmation.
 * Invoked only from tests/Support/canned_jobs_phase_1a_review_mysql.php.
 */

use App\Ark\Operations\WorkTemplates\CannedJobCreateReview;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateSettingsController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config(['session.driver' => 'database']);
app('session')->forgetDrivers();

$role = $argv[1] ?? '';

$bindSession = static function (string $sessionId, User $user): Request {
    $store = app('session')->driver('database');
    $store->setId($sessionId);
    $store->start();

    $request = Request::create('/operations/canned-jobs', 'POST');
    $request->setLaravelSession($store);
    $request->setUserResolver(static fn () => $user);
    auth()->setUser($user);

    return $request;
};

$waitFor = static function (string $path, int $seconds = 20): void {
    $deadline = microtime(true) + $seconds;
    while (! is_file($path)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Timed out waiting for '.$path);
        }
        usleep(10_000);
    }
};

if ($role === 'hold-source') {
    $templateId = (int) ($argv[2] ?? 0);
    $heldFile = (string) ($argv[3] ?? '');
    $releaseFile = (string) ($argv[4] ?? '');

    DB::beginTransaction();
    $template = WorkTemplate::query()->whereKey($templateId)->lockForUpdate()->firstOrFail();
    $template->title = 'Intervening source edit';
    $template->lock_version = ((int) $template->lock_version) + 1;
    $template->save();
    file_put_contents($heldFile, '1');
    $waitFor($releaseFile);
    DB::commit();

    echo json_encode([
        'title' => $template->fresh()->title,
        'lock_version' => (int) $template->fresh()->lock_version,
    ], JSON_THROW_ON_ERROR);

    return;
}

$sessionId = (string) ($argv[2] ?? '');
$userId = (int) ($argv[3] ?? 0);
$gateFile = (string) ($argv[4] ?? '');
$payload = json_decode((string) ($argv[5] ?? '{}'), true, flags: JSON_THROW_ON_ERROR);
$user = User::query()->findOrFail($userId);

if ($gateFile !== '') {
    $waitFor($gateFile);
}

$request = $bindSession($sessionId, $user);
$request->merge($payload);
$controller = app(WorkTemplateSettingsController::class);
$status = 500;
$error = null;

try {
    if ($role === 'confirm-create') {
        $response = $controller->store($request);
        $status = $response instanceof RedirectResponse ? 302 : 200;
    } elseif ($role === 'confirm-duplicate') {
        $template = WorkTemplate::query()->findOrFail((int) ($argv[6] ?? 0));
        $response = $controller->duplicate($request, $template);
        $status = $response instanceof RedirectResponse ? 302 : 200;
    } else {
        throw new RuntimeException('Unknown review worker role.');
    }
} catch (HttpExceptionInterface $exception) {
    $status = $exception->getStatusCode();
    $error = $exception->getMessage();
}

$request->session()->save();

echo json_encode([
    'status' => $status,
    'error' => $error,
    'consumed' => DB::table(CannedJobCreateReview::TABLE)
        ->where('token_hash', hash('sha256', (string) ($payload[CannedJobCreateReview::TOKEN_FIELD] ?? '')))
        ->whereNotNull('consumed_at')
        ->exists(),
], JSON_THROW_ON_ERROR);
