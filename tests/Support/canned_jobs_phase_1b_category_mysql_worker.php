<?php

use App\Ark\Operations\WorkTemplates\CannedJobBulkCategoryController;
use App\Ark\Operations\WorkTemplates\CannedJobCatalogWriter;
use App\Ark\Operations\WorkTemplates\CannedJobCategoryController;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

$action = $argv[1] ?? '';
$user = User::query()->findOrFail((int) ($argv[2] ?? 0));
$gate = $argv[3] ?? '';
$payload = json_decode($argv[4] ?? '{}', true, flags: JSON_THROW_ON_ERROR);

$deadline = microtime(true) + 10;
while ($gate !== '' && ! is_file($gate) && microtime(true) < $deadline) {
    usleep(20_000);
}

$request = Request::create('/app/canned-jobs', 'POST', $payload);
$request->setUserResolver(static fn () => $user);

try {
    if ($action === 'create-category') {
        app(CannedJobCategoryController::class)->store($request);
        $status = 302;
    } elseif ($action === 'archive-category') {
        $category = WorkTemplateCategory::query()->findOrFail((int) $payload['category_id']);
        app(CannedJobCategoryController::class)->archive($request, $category);
        $status = 302;
    } elseif ($action === 'assign-category') {
        $template = WorkTemplate::query()->findOrFail((int) $payload['id']);
        app(CannedJobCatalogWriter::class)->update($template, $payload, $user);
        $status = 302;
    } elseif ($action === 'bulk') {
        app(CannedJobBulkCategoryController::class)($request);
        $status = 302;
    } elseif ($action === 'reorder-category') {
        app(CannedJobCategoryController::class)->reorder($request);
        $status = 302;
    } else {
        throw new RuntimeException('Unknown worker action.');
    }
} catch (HttpExceptionInterface $exception) {
    $status = $exception->getStatusCode();
} catch (ValidationException $exception) {
    $status = 422;
} catch (QueryException $exception) {
    $status = 409;
}

echo json_encode(['status' => $status], JSON_THROW_ON_ERROR);
