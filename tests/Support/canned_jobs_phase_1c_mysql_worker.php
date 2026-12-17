<?php

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use App\Ark\Operations\RepairOrders\RepairOrderEstimateVersion;
use App\Ark\Operations\WorkTemplates\AppliedCannedJobDuplicates;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateAction;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateController;
use App\Ark\Operations\WorkTemplates\CannedJobCatalogWriter;
use App\Ark\Operations\WorkTemplates\ResolveHistoricalWorkRecall;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateApplyLock;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Http\Middleware\CommitRepairOrderEstimateLock;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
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

if (! empty($payload['cache_path'])) {
    config([
        'cache.default' => 'file',
        'cache.stores.file.path' => $payload['cache_path'],
    ]);
    app()->forgetInstance('cache');
    app()->forgetInstance('cache.store');
    Cache::clearResolvedInstances();
}

$deadline = microtime(true) + 15;
while ($gate !== '' && ! is_file($gate) && microtime(true) < $deadline) {
    usleep(20_000);
}

$started = microtime(true);
$result = [
    'action' => $action,
    'started_at' => $started,
    'isolation_before' => DB::selectOne('select @@transaction_isolation as isolation')->isolation,
];

try {
    if ($action === 'apply') {
        $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
        $request = Request::create('/app/repair-orders/'.$repairOrder->id.'/work-templates/apply', 'POST', $payload['fields']);
        $request->setUserResolver(static fn () => $user);
        $request->headers->set('Accept', 'text/html');
        $session = app('session')->driver();
        $session->start();
        $request->setLaravelSession($session);
        auth()->setUser($user);
        app()->instance('request', $request);
        $result['can_manage_ro'] = $user->can(ArkCapability::RepairOrdersManage->value);
        $result['request_user'] = $request->user()?->id;

        try {
            $response = app(CommitRepairOrderEstimateLock::class)->handle($request, function () use ($request, $repairOrder): Response {
                return app(ApplyWorkTemplateController::class)(
                    $request,
                    $repairOrder,
                    app(ApplyWorkTemplateAction::class),
                    app(RepairOrderConcurrency::class),
                    app(ResolveHistoricalWorkRecall::class),
                    app(WorkTemplateApplyLock::class),
                    app(AppliedCannedJobDuplicates::class),
                );
            });
            $result['status'] = $response->getStatusCode();
            $result['errors'] = [];
            $result['cache_driver'] = config('cache.default');
            $result['cache_path'] = config('cache.stores.file.path');
            $result['payload_cache'] = $payload['cache_path'] ?? null;
            $result['cache_recall'] = \App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency::recall(
                $repairOrder,
                'work_template.apply',
                \App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency::keyFrom($request),
            );
        } catch (ValidationException $exception) {
            app(CommitRepairOrderEstimateLock::class); // middleware already finished inside handle only if handle ran
            $result['status'] = 422;
            $result['errors'] = array_keys($exception->errors());
            $result['messages'] = $exception->errors();
        } catch (HttpResponseException $exception) {
            $result['status'] = $exception->getResponse()->getStatusCode();
            $result['errors'] = [];
        }
    } elseif (str_starts_with($action, 'hold-')) {
        $template = WorkTemplate::query()->findOrFail((int) $payload['template_id']);
        DB::beginTransaction();
        if (in_array($action, ['hold-rename', 'hold-archive', 'hold-reassign'], true)) {
            WorkTemplateCategoryCatalog::lockAllCategories();
        } else {
            WorkTemplateCategoryCatalog::lockCategories([$template->category_id, $payload['category_id'] ?? null]);
        }
        $locked = WorkTemplate::query()->whereKey($template->id)->lockForUpdate()->firstOrFail();
        $locked->lines()->lockForUpdate()->get();
        file_put_contents((string) $payload['marker'], 'locked');
        usleep((int) ($payload['hold_us'] ?? 700_000));

        if ($action === 'hold-edit') {
            $lines = $locked->lines()->orderBy('position')->orderBy('id')->get()->map(function ($line) use ($payload): array {
                return [
                    'id' => $line->id,
                    'type' => $line->type->value,
                    'description' => $line->description,
                    'quantity' => $line->type->value === 'labor' ? ($payload['quantity'] ?? '2.25') : (string) $line->quantity,
                    'unit_price_cents' => $line->unit_price_cents,
                    'part_cost_cents' => $line->part_cost_cents,
                ];
            })->all();
            app(CannedJobCatalogWriter::class)->update($locked, [
                'title' => $payload['title'] ?? $locked->title,
                'description' => $locked->description,
                'internal_note' => $locked->internal_note,
                'recommendation_intent' => $locked->recommendationIntent()?->value,
                'recommendation_priority' => $locked->recommendationPriority()?->value,
                'information_only' => $locked->isInformationOnly(),
                'category_id' => $locked->category_id,
                'lock_version' => $locked->lock_version,
                'updated_at' => $locked->updated_at?->toJSON(),
                'lines' => $lines,
            ], $user);
        } elseif ($action === 'hold-retire') {
            $locked->retire();
        } elseif ($action === 'hold-rename') {
            $category = WorkTemplateCategory::query()->findOrFail((int) $locked->category_id);
            $category->forceFill(['name' => $payload['name'] ?? 'Brake service'])->save();
        } elseif ($action === 'hold-archive') {
            $category = WorkTemplateCategory::query()->findOrFail((int) $locked->category_id);
            $category->forceFill(['archived_at' => now()])->save();
        } elseif ($action === 'hold-reassign') {
            WorkTemplateCategoryCatalog::touchTemplate($locked, (int) $payload['category_id']);
        } elseif ($action === 'hold-insert-line') {
            $locked->lines()->create([
                'type' => 'note',
                'description' => 'Added while apply waited',
                'quantity' => '1.00',
                'position' => 9,
            ]);
            $locked->increment('lock_version');
        } elseif ($action === 'hold-delete-line') {
            $locked->lines()->where('type', 'note')->delete();
            $locked->increment('lock_version');
        }

        DB::commit();
        $result['status'] = 200;
        $result['released_at'] = microtime(true);
    } elseif ($action === 'bump-ro') {
        $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
        $request = Request::create('/overlap', 'POST', [
            RepairOrderConcurrency::FIELD => $payload['opened_estimate_version'],
        ]);
        $request->setUserResolver(static fn () => $user);
        $response = app(CommitRepairOrderEstimateLock::class)->handle($request, function () use ($request, $repairOrder, $payload): Response {
            app(RepairOrderConcurrency::class)->guard($request, $repairOrder);
            file_put_contents((string) $payload['marker'], 'locked');
            usleep((int) ($payload['hold_us'] ?? 700_000));
            app(RepairOrderEstimateVersion::class)->bump($repairOrder->fresh());

            return response('ok');
        });
        $result['status'] = $response->getStatusCode();
        $result['released_at'] = microtime(true);
    } else {
        throw new RuntimeException('Unknown worker action.');
    }
} catch (Throwable $exception) {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    $result['status'] = $result['status'] ?? 500;
    $result['exception'] = $exception::class;
    $result['message'] = $exception->getMessage();
    $result['code'] = $exception->getCode();
    $result['where'] = $exception->getFile().':'.$exception->getLine();
    if ($exception instanceof HttpExceptionInterface) {
        $result['http_status'] = $exception->getStatusCode();
    }
    $result['sqlstate'] = $exception instanceof QueryException ? ($exception->errorInfo[0] ?? null) : null;
}

$result['finished_at'] = microtime(true);
$result['isolation_after'] = DB::selectOne('select @@transaction_isolation as isolation')->isolation;
$result['payload_keys'] = array_keys($payload);
$result['cache_driver'] = config('cache.default');
$result['cache_path'] = config('cache.stores.file.path');
$result['payload_cache'] = $payload['cache_path'] ?? null;
echo json_encode($result, JSON_THROW_ON_ERROR);
