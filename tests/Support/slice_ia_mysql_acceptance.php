<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Approvals\RecordCustomerAuthorizationAction;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\Presentation\EstimatePresentationRevision;
use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\Presentation\RevokeCustomerEstimateAccessAction;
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
use Symfony\Component\Process\Process;
use Tests\Support\DisposableMySqlIntegration;
use Tests\Support\TestEnvironment;

$role = $argv[1] ?? 'parent';

require dirname(__DIR__, 2).'/vendor/autoload.php';
$mysql = DisposableMySqlIntegration::helperConfiguration();
TestEnvironment::initialize($mysql);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
TestEnvironment::configureApplication($app, $mysql);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config(['app.display_timezone' => 'America/Denver']);
\App\Ark\Operations\Settings\ShopSettings::current()->update([
    'shop_timezone' => 'America/Denver',
    'portal_signature_required' => false,
    'tax_enabled' => true,
]);

$authorize = static function (array $payload): array {
    $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
    $token = EstimateAccessToken::query()->findOrFail((int) $payload['token_id']);
    $dispositions = $payload['concern_dispositions'];
    $started = microtime(true);

    try {
    return DB::transaction(function () use ($repairOrder, $token, $payload, $dispositions, $started): array {
        $waitStarted = microtime(true);
        $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
        $lockedToken = EstimateAccessToken::query()->whereKey($token->id)->lockForUpdate()->first();
        $locked->load([
            'concerns' => fn ($query) => $query->lockForUpdate(),
            'concerns.lines' => fn ($query) => $query->lockForUpdate(),
            'lines' => fn ($query) => $query->lockForUpdate(),
        ]);
        app(CustomerEstimatePresentation::class)->forgetCurrentRevision($locked);
        $lockWaitMs = (int) round((microtime(true) - $waitStarted) * 1000);

        if ($locked->isTerminal()) {
            return ['authorized' => false, 'reason' => 'terminal', 'lock_wait_ms' => $lockWaitMs];
        }

        if ($lockedToken === null || ! $lockedToken->isUsable()) {
            return ['authorized' => false, 'reason' => 'revoked', 'lock_wait_ms' => $lockWaitMs];
        }

        $presentation = app(CustomerEstimatePresentation::class);
        if ($presentation->isIdempotentAuthorizationReplay(
            $locked,
            $payload['revision_id'],
            $payload['fingerprint'],
            $dispositions,
        )) {
            $existing = $locked->approvalEvents()->latest('id')->first();

            return [
                'authorized' => true,
                'replay' => true,
                'approval_id' => $existing?->id,
                'amount' => $existing?->approved_amount_cents,
                'lock_wait_ms' => $lockWaitMs,
            ];
        }

        if (! $presentation->submittedRevisionMatches($locked, $payload['revision_id'], $payload['fingerprint'])) {
            return ['authorized' => false, 'reason' => 'stale', 'lock_wait_ms' => $lockWaitMs];
        }

        $pendingIds = $presentation->pendingPresentedConcerns($locked)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->sort()
            ->values()
            ->all();
        $submittedIds = collect($dispositions)
            ->keys()
            ->map(fn (int|string $id): int => (int) $id)
            ->sort()
            ->values()
            ->all();
        if ($pendingIds === [] || $submittedIds !== $pendingIds) {
            return ['authorized' => false, 'reason' => 'already_decided', 'lock_wait_ms' => $lockWaitMs];
        }

        $revision = $presentation->currentRevision($locked);
        $approvedIds = [];
        foreach ($dispositions as $concernId => $disposition) {
            if ($disposition === RepairOrderConcernDisposition::Approved->value) {
                $approvedIds[] = (int) $concernId;
            }
        }

        $snapshot = is_array($revision?->snapshot_json) ? $revision->snapshot_json : [];
        $snapshot['authorization_request'] = ['concern_dispositions' => $dispositions];

        $approval = app(RecordCustomerAuthorizationAction::class)->execute(
            repairOrder: $locked,
            approvalType: \App\Ark\Operations\Approvals\ApprovalType::Repair,
            source: \App\Ark\Operations\Approvals\ApprovalSource::Portal,
            approvedBy: 'Mysql Customer',
            approvedAmountCents: $presentation->presentedAuthorizedAmountCents($revision, $approvedIds),
            notes: null,
            concernDispositions: $dispositions,
            presentationRevisionId: $revision->id,
            presentationFingerprint: $revision->fingerprint,
            authorizedSnapshot: $snapshot,
        );

        return [
            'authorized' => true,
            'replay' => false,
            'approval_id' => $approval->id,
            'amount' => $approval->approved_amount_cents,
            'fingerprint' => $approval->presentation_fingerprint,
            'lock_wait_ms' => $lockWaitMs,
            'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    });
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
        return [
            'authorized' => false,
            'reason' => 'http_'.$exception->getStatusCode(),
            'message' => $exception->getMessage(),
        ];
    } catch (\Illuminate\Database\QueryException $exception) {
        return [
            'authorized' => false,
            'reason' => 'deadlock',
            'message' => $exception->getMessage(),
        ];
    }
};

if ($role !== 'parent') {
    $payload = json_decode((string) ($argv[2] ?? '{}'), true, flags: JSON_THROW_ON_ERROR);
    $result = match ($role) {
        'hold' => (static function () use ($payload): array {
            $started = microtime(true);
            DB::transaction(function () use ($payload): void {
                RepairOrder::query()->whereKey((int) $payload['repair_order_id'])->lockForUpdate()->firstOrFail();
                file_put_contents((string) $payload['marker'], 'held');
                usleep((int) ($payload['hold_us'] ?? 1500000));
            });

            return ['held' => true, 'elapsed_ms' => (int) round((microtime(true) - $started) * 1000)];
        })(),
        'authorize' => $authorize($payload),
        'hold-edit' => (static function () use ($payload): array {
            $line = RepairOrderLine::query()->findOrFail((int) $payload['line_id']);
            $started = microtime(true);
            DB::transaction(function () use ($line, $payload): void {
                RepairOrder::query()->whereKey((int) $payload['repair_order_id'])->lockForUpdate()->firstOrFail();
                usleep((int) ($payload['hold_us'] ?? 900000));
                $line->forceFill([
                    'unit_price_cents' => (int) $payload['unit_price_cents'],
                    'subtotal_cents' => (int) $payload['unit_price_cents'],
                    'total_cents' => (int) $payload['unit_price_cents'],
                ])->save();
            });

            return ['edited' => true, 'elapsed_ms' => (int) round((microtime(true) - $started) * 1000)];
        })(),
        'hold-revoke' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $started = microtime(true);
            DB::transaction(function () use ($repairOrder, $payload): void {
                RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
                usleep((int) ($payload['hold_us'] ?? 900000));
                EstimateAccessToken::query()
                    ->where('repair_order_id', $repairOrder->id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);
            });

            return ['revoked' => true, 'elapsed_ms' => (int) round((microtime(true) - $started) * 1000)];
        })(),
        'hold-close' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $started = microtime(true);
            DB::transaction(function () use ($repairOrder, $payload): void {
                $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
                usleep((int) ($payload['hold_us'] ?? 900000));
                $locked->forceFill(['status' => RepairOrderStatus::Closed])->save();
            });

            return ['closed' => true, 'elapsed_ms' => (int) round((microtime(true) - $started) * 1000)];
        })(),
        'hold-present' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $actor = User::query()->findOrFail((int) $payload['actor_id']);
            $started = microtime(true);
            DB::transaction(function () use ($repairOrder, $payload): void {
                RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
                usleep((int) ($payload['hold_us'] ?? 900000));
            });
            $revision = app(PresentEstimateAction::class)->execute($repairOrder->fresh(), $actor);

            return [
                'revision_id' => $revision->id,
                'fingerprint' => $revision->fingerprint,
                'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        })(),
        'edit' => (static function () use ($payload): array {
            $line = RepairOrderLine::query()->findOrFail((int) $payload['line_id']);
            $started = microtime(true);
            DB::transaction(function () use ($line, $payload): void {
                RepairOrder::query()->whereKey((int) $payload['repair_order_id'])->lockForUpdate()->firstOrFail();
                $line->forceFill([
                    'unit_price_cents' => (int) $payload['unit_price_cents'],
                    'subtotal_cents' => (int) $payload['unit_price_cents'],
                    'total_cents' => (int) $payload['unit_price_cents'],
                ])->save();
            });

            return ['edited' => true, 'elapsed_ms' => (int) round((microtime(true) - $started) * 1000)];
        })(),
        'present' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $actor = User::query()->findOrFail((int) $payload['actor_id']);
            $revision = app(PresentEstimateAction::class)->execute($repairOrder, $actor);

            return ['revision_id' => $revision->id, 'fingerprint' => $revision->fingerprint];
        })(),
        'revoke' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $actor = User::query()->findOrFail((int) $payload['actor_id']);
            app(RevokeCustomerEstimateAccessAction::class)->execute($repairOrder, $actor);

            return ['revoked' => true];
        })(),
        'close' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            DB::transaction(function () use ($repairOrder): void {
                $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
                $locked->forceFill(['status' => RepairOrderStatus::Closed])->save();
            });

            return ['closed' => true];
        })(),
        'add' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            DB::transaction(function () use ($repairOrder): void {
                RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
                $concern = RepairOrderConcern::query()->create([
                    'repair_order_id' => $repairOrder->id,
                    'summary' => 'Later axle seal',
                    'disposition' => RepairOrderConcernDisposition::Recommended,
                    'position' => 9,
                ]);
                RepairOrderLine::query()->create([
                    'repair_order_id' => $repairOrder->id,
                    'repair_order_concern_id' => $concern->id,
                    'type' => RepairOrderLineType::Labor,
                    'description' => 'Replace axle seal',
                    'quantity' => '1.00',
                    'unit_price_cents' => 9000,
                    'subtotal_cents' => 9000,
                    'total_cents' => 9000,
                ]);
            });

            return ['added' => true];
        })(),
        default => throw new RuntimeException('Unknown acceptance role.'),
    };

    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit(0);
}

if ($kernel->call('migrate', ['--force' => true, '--quiet' => true]) !== 0) {
    throw new RuntimeException('Isolated MySQL migrations failed.');
}
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);

$makeOrder = static function (string $suffix) {
    $customer = Customer::query()->create([
        'first_name' => 'Mysql',
        'last_name' => 'Accept'.$suffix,
        'phone' => '71955577'.$suffix,
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2017,
        'make' => 'Ford',
        'model' => 'Escape',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::WaitingApproval,
        'concern_summary' => 'Noise '.$suffix,
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Pads '.$suffix,
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);
    $line = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Pads labor',
        'quantity' => '1.00',
        'unit_price_cents' => 12000,
        'subtotal_cents' => 12000,
        'total_cents' => 12000,
    ]);

    return [$repairOrder, $concern, $line];
};

$advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
$spawn = static function (string $childRole, array $payload): Process {
    $env = DisposableMySqlIntegration::subprocessEnvironment((string) getenv('ARK_TEST_MYSQL_CONTEXT'));
    $process = new Process(
        [PHP_BINARY, __FILE__, $childRole, json_encode($payload, JSON_THROW_ON_ERROR)],
        dirname(__DIR__, 2),
        $env,
    );
    $process->setTimeout(60);
    $process->start();

    return $process;
};
$decode = static function (Process $process, string $label): array {
    $process->wait();
    $decoded = json_decode($process->getOutput(), true);
    if (! $process->isSuccessful() || ! is_array($decoded)) {
        throw new RuntimeException($label.' child failed: '.$process->getErrorOutput().$process->getOutput());
    }

    return $decoded;
};

[$holdOrder] = $makeOrder('01');
$holdMarker = sys_get_temp_dir().'/ia-hold-'.bin2hex(random_bytes(6));
$hold = $spawn('hold', ['repair_order_id' => $holdOrder->id, 'hold_us' => 1500000, 'marker' => $holdMarker]);
$holdDeadline = microtime(true) + 10;
while (! is_file($holdMarker) && microtime(true) < $holdDeadline) {
    usleep(20000);
}
if (! is_file($holdMarker)) {
    throw new RuntimeException('Hold child did not acquire the repair-order lock.');
}
$waitStarted = microtime(true);
DB::transaction(function () use ($holdOrder): void {
    RepairOrder::query()->whereKey($holdOrder->id)->lockForUpdate()->firstOrFail();
});
$lockWaitMs = (int) round((microtime(true) - $waitStarted) * 1000);
$holdResult = $decode($hold, 'hold');

[$priceOrder, $priceConcern, $priceLine] = $makeOrder('02');
$priceRevision = app(PresentEstimateAction::class)->execute($priceOrder->fresh(), $advisor);
$priceToken = EstimateAccessToken::createForPlainToken($priceOrder, str_repeat('p', 64));
$priceAuth = $spawn('authorize', [
    'repair_order_id' => $priceOrder->id,
    'token_id' => $priceToken->id,
    'revision_id' => $priceRevision->id,
    'fingerprint' => $priceRevision->fingerprint,
    'concern_dispositions' => [(string) $priceConcern->id => 'approved'],
]);
$priceEdit = $spawn('edit', [
    'repair_order_id' => $priceOrder->id,
    'line_id' => $priceLine->id,
    'unit_price_cents' => 33000,
]);
$priceAuthResult = $decode($priceAuth, 'price-auth');
$priceEditResult = $decode($priceEdit, 'price-edit');
$priceApprovals = ApprovalEvent::query()->where('visit_id', $priceOrder->id)->get();

[$representOrder, $representConcern] = $makeOrder('03');
$representRevision = app(PresentEstimateAction::class)->execute($representOrder->fresh(), $advisor);
$representToken = EstimateAccessToken::createForPlainToken($representOrder, str_repeat('q', 64));
$representAuth = $spawn('authorize', [
    'repair_order_id' => $representOrder->id,
    'token_id' => $representToken->id,
    'revision_id' => $representRevision->id,
    'fingerprint' => $representRevision->fingerprint,
    'concern_dispositions' => [(string) $representConcern->id => 'approved'],
]);
$representEdit = $spawn('edit', [
    'repair_order_id' => $representOrder->id,
    'line_id' => RepairOrderLine::query()->where('repair_order_id', $representOrder->id)->value('id'),
    'unit_price_cents' => 14000,
]);
$decode($representEdit, 'represent-edit');
$representAgain = $spawn('present', ['repair_order_id' => $representOrder->id, 'actor_id' => $advisor->id]);
$representAuthResult = $decode($representAuth, 'represent-auth');
$representAgainResult = $decode($representAgain, 'represent-present');
$replayAfterSupersession = $authorize([
    'repair_order_id' => $representOrder->id,
    'token_id' => $representToken->id,
    'revision_id' => $representRevision->id,
    'fingerprint' => $representRevision->fingerprint,
    'concern_dispositions' => [(string) $representConcern->id => 'approved'],
]);

[$revokeOrder, $revokeConcern] = $makeOrder('04');
$revokeRevision = app(PresentEstimateAction::class)->execute($revokeOrder->fresh(), $advisor);
$revokeToken = EstimateAccessToken::createForPlainToken($revokeOrder, str_repeat('r', 64));
$revokeAuth = $spawn('authorize', [
    'repair_order_id' => $revokeOrder->id,
    'token_id' => $revokeToken->id,
    'revision_id' => $revokeRevision->id,
    'fingerprint' => $revokeRevision->fingerprint,
    'concern_dispositions' => [(string) $revokeConcern->id => 'approved'],
]);
$revokeProc = $spawn('revoke', ['repair_order_id' => $revokeOrder->id, 'actor_id' => $advisor->id]);
$revokeAuthResult = $decode($revokeAuth, 'revoke-auth');
$revokeResult = $decode($revokeProc, 'revoke');

[$dupOrder, $dupConcern] = $makeOrder('05');
$dupRevision = app(PresentEstimateAction::class)->execute($dupOrder->fresh(), $advisor);
$dupToken = EstimateAccessToken::createForPlainToken($dupOrder, str_repeat('s', 64));
$dupPayload = [
    'repair_order_id' => $dupOrder->id,
    'token_id' => $dupToken->id,
    'revision_id' => $dupRevision->id,
    'fingerprint' => $dupRevision->fingerprint,
    'concern_dispositions' => [(string) $dupConcern->id => 'approved'],
];
$dupA = $spawn('authorize', $dupPayload);
$dupB = $spawn('authorize', $dupPayload);
$dupAResult = $decode($dupA, 'dup-a');
$dupBResult = $decode($dupB, 'dup-b');

$replaySame = $authorize($dupPayload);
$dupConcern->forceFill(['disposition' => RepairOrderConcernDisposition::Deferred])->save();
$replayAfterChange = $authorize($dupPayload);
$replayChangedSelection = $authorize([
    ...$dupPayload,
    'concern_dispositions' => [(string) $dupConcern->id => 'declined'],
]);

[$addOrder, $addConcern] = $makeOrder('06');
$addRevision = app(PresentEstimateAction::class)->execute($addOrder->fresh(), $advisor);
$addToken = EstimateAccessToken::createForPlainToken($addOrder, str_repeat('t', 64));
$addAuth = $spawn('authorize', [
    'repair_order_id' => $addOrder->id,
    'token_id' => $addToken->id,
    'revision_id' => $addRevision->id,
    'fingerprint' => $addRevision->fingerprint,
    'concern_dispositions' => [(string) $addConcern->id => 'approved'],
]);
$addProc = $spawn('add', ['repair_order_id' => $addOrder->id]);
$addAuthResult = $decode($addAuth, 'add-auth');
$addResult = $decode($addProc, 'add');

[$presentOrder] = $makeOrder('07');
app(PresentEstimateAction::class)->execute($presentOrder->fresh(), $advisor);
$presentA = $spawn('present', ['repair_order_id' => $presentOrder->id, 'actor_id' => $advisor->id]);
$presentB = $spawn('present', ['repair_order_id' => $presentOrder->id, 'actor_id' => $advisor->id]);
$presentAResult = $decode($presentA, 'present-a');
$presentBResult = $decode($presentB, 'present-b');

[$closeOrder, $closeConcern] = $makeOrder('08');
$closeRevision = app(PresentEstimateAction::class)->execute($closeOrder->fresh(), $advisor);
$closeToken = EstimateAccessToken::createForPlainToken($closeOrder, str_repeat('u', 64));
$closeAuth = $spawn('authorize', [
    'repair_order_id' => $closeOrder->id,
    'token_id' => $closeToken->id,
    'revision_id' => $closeRevision->id,
    'fingerprint' => $closeRevision->fingerprint,
    'concern_dispositions' => [(string) $closeConcern->id => 'approved'],
]);
$closeProc = $spawn('close', ['repair_order_id' => $closeOrder->id]);
$closeAuthResult = $decode($closeAuth, 'close-auth');
$closeResult = $decode($closeProc, 'close');

[$forcedPriceOrder, $forcedPriceConcern, $forcedPriceLine] = $makeOrder('09');
$forcedPriceRevision = app(PresentEstimateAction::class)->execute($forcedPriceOrder->fresh(), $advisor);
$forcedPriceToken = EstimateAccessToken::createForPlainToken($forcedPriceOrder, str_repeat('v', 64));
$forcedPriceEdit = $spawn('hold-edit', [
    'repair_order_id' => $forcedPriceOrder->id,
    'line_id' => $forcedPriceLine->id,
    'unit_price_cents' => 33000,
    'hold_us' => 900000,
]);
usleep(150000);
$forcedPriceAuth = $spawn('authorize', [
    'repair_order_id' => $forcedPriceOrder->id,
    'token_id' => $forcedPriceToken->id,
    'revision_id' => $forcedPriceRevision->id,
    'fingerprint' => $forcedPriceRevision->fingerprint,
    'concern_dispositions' => [(string) $forcedPriceConcern->id => 'approved'],
]);
$forcedPriceEditResult = $decode($forcedPriceEdit, 'forced-price-edit');
$forcedPriceAuthResult = $decode($forcedPriceAuth, 'forced-price-auth');

[$forcedRevokeOrder, $forcedRevokeConcern] = $makeOrder('10');
$forcedRevokeRevision = app(PresentEstimateAction::class)->execute($forcedRevokeOrder->fresh(), $advisor);
$forcedRevokeToken = EstimateAccessToken::createForPlainToken($forcedRevokeOrder, str_repeat('w', 64));
$forcedRevokeHold = $spawn('hold-revoke', ['repair_order_id' => $forcedRevokeOrder->id, 'hold_us' => 900000]);
usleep(150000);
$forcedRevokeAuth = $spawn('authorize', [
    'repair_order_id' => $forcedRevokeOrder->id,
    'token_id' => $forcedRevokeToken->id,
    'revision_id' => $forcedRevokeRevision->id,
    'fingerprint' => $forcedRevokeRevision->fingerprint,
    'concern_dispositions' => [(string) $forcedRevokeConcern->id => 'approved'],
]);
$forcedRevokeHoldResult = $decode($forcedRevokeHold, 'forced-revoke-hold');
$forcedRevokeAuthResult = $decode($forcedRevokeAuth, 'forced-revoke-auth');

[$forcedCloseOrder, $forcedCloseConcern] = $makeOrder('11');
$forcedCloseRevision = app(PresentEstimateAction::class)->execute($forcedCloseOrder->fresh(), $advisor);
$forcedCloseToken = EstimateAccessToken::createForPlainToken($forcedCloseOrder, str_repeat('x', 64));
$forcedCloseHold = $spawn('hold-close', ['repair_order_id' => $forcedCloseOrder->id, 'hold_us' => 900000]);
usleep(150000);
$forcedCloseAuth = $spawn('authorize', [
    'repair_order_id' => $forcedCloseOrder->id,
    'token_id' => $forcedCloseToken->id,
    'revision_id' => $forcedCloseRevision->id,
    'fingerprint' => $forcedCloseRevision->fingerprint,
    'concern_dispositions' => [(string) $forcedCloseConcern->id => 'approved'],
]);
$forcedCloseHoldResult = $decode($forcedCloseHold, 'forced-close-hold');
$forcedCloseAuthResult = $decode($forcedCloseAuth, 'forced-close-auth');

[$forcedPresentOrder, $forcedPresentConcern, $forcedPresentLine] = $makeOrder('12');
$forcedPresentRevision = app(PresentEstimateAction::class)->execute($forcedPresentOrder->fresh(), $advisor);
$forcedPresentToken = EstimateAccessToken::createForPlainToken($forcedPresentOrder, str_repeat('y', 64));
$forcedPresentLine->forceFill([
    'unit_price_cents' => 15000,
    'subtotal_cents' => 15000,
    'total_cents' => 15000,
])->save();
$forcedPresentHold = $spawn('hold-present', [
    'repair_order_id' => $forcedPresentOrder->id,
    'actor_id' => $advisor->id,
    'hold_us' => 900000,
]);
usleep(150000);
$forcedPresentAuth = $spawn('authorize', [
    'repair_order_id' => $forcedPresentOrder->id,
    'token_id' => $forcedPresentToken->id,
    'revision_id' => $forcedPresentRevision->id,
    'fingerprint' => $forcedPresentRevision->fingerprint,
    'concern_dispositions' => [(string) $forcedPresentConcern->id => 'approved'],
]);
$forcedPresentHoldResult = $decode($forcedPresentHold, 'forced-present-hold');
$forcedPresentAuthResult = $decode($forcedPresentAuth, 'forced-present-auth');

[$depositOrder, $depositConcern, $depositLine] = $makeOrder('13');
$depositRevision = app(PresentEstimateAction::class)->execute($depositOrder->fresh(), $advisor);
$depositApproval = $authorize([
    'repair_order_id' => $depositOrder->id,
    'token_id' => EstimateAccessToken::createForPlainToken($depositOrder, str_repeat('z', 64))->id,
    'revision_id' => $depositRevision->id,
    'fingerprint' => $depositRevision->fingerprint,
    'concern_dispositions' => [(string) $depositConcern->id => 'approved'],
]);
$presentedDeposit = (int) ($depositApproval['amount'] ?? 0);
$depositLine->forceFill([
    'unit_price_cents' => 1000,
    'subtotal_cents' => 1000,
    'total_cents' => 1000,
])->save();
app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->recalculateRepairOrder($depositOrder->fresh());
$depositCharge = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
    ->portalChargeCents($depositOrder->fresh(), $presentedDeposit);

$isolation = DB::selectOne('select @@transaction_isolation as isolation_level, @@innodb_lock_wait_timeout as lock_wait_timeout');

echo json_encode([
    'driver' => config('database.default'),
    'database' => $mysql['database'],
    'isolation' => $isolation->isolation_level ?? null,
    'lock_wait_timeout' => $isolation->lock_wait_timeout ?? null,
    'hold' => $holdResult,
    'observed_lock_wait_ms' => $lockWaitMs,
    'price_auth' => $priceAuthResult,
    'price_edit' => $priceEditResult,
    'price_approval_count' => $priceApprovals->count(),
    'price_approval_amount' => $priceApprovals->first()?->approved_amount_cents,
    'price_live' => (int) $priceLine->fresh()->unit_price_cents,
    'represent_auth' => $representAuthResult,
    'represent_revision' => $representAgainResult,
    'replay_after_supersession' => $replayAfterSupersession,
    'replay_after_supersession_approval_count' => ApprovalEvent::query()->where('visit_id', $representOrder->id)->count(),
    'revoke_auth' => $revokeAuthResult,
    'revoke' => $revokeResult,
    'revoke_token_revoked' => EstimateAccessToken::query()->whereKey($revokeToken->id)->whereNotNull('revoked_at')->exists(),
    'dup_a' => $dupAResult,
    'dup_b' => $dupBResult,
    'dup_approval_count' => ApprovalEvent::query()->where('visit_id', $dupOrder->id)->count(),
    'replay_same' => $replaySame,
    'replay_after_staff_change' => $replayAfterChange,
    'replay_changed_selection' => $replayChangedSelection,
    'add_auth' => $addAuthResult,
    'add' => $addResult,
    'add_later_concern_approved' => RepairOrderConcern::query()
        ->where('repair_order_id', $addOrder->id)
        ->where('summary', 'Later axle seal')
        ->where('disposition', RepairOrderConcernDisposition::Approved->value)
        ->exists(),
    'present_a' => $presentAResult,
    'present_b' => $presentBResult,
    'present_current_count' => EstimatePresentationRevision::query()
        ->where('repair_order_id', $presentOrder->id)
        ->whereNull('superseded_at')
        ->count(),
    'close_auth' => $closeAuthResult,
    'close' => $closeResult,
    'close_status' => $closeOrder->fresh()->status->value,
    'close_approval_count' => ApprovalEvent::query()->where('visit_id', $closeOrder->id)->count(),
    'forced_price_edit' => $forcedPriceEditResult,
    'forced_price_auth' => $forcedPriceAuthResult,
    'forced_price_approval_count' => ApprovalEvent::query()->where('visit_id', $forcedPriceOrder->id)->count(),
    'forced_revoke_hold' => $forcedRevokeHoldResult,
    'forced_revoke_auth' => $forcedRevokeAuthResult,
    'forced_revoke_approval_count' => ApprovalEvent::query()->where('visit_id', $forcedRevokeOrder->id)->count(),
    'forced_close_hold' => $forcedCloseHoldResult,
    'forced_close_auth' => $forcedCloseAuthResult,
    'forced_close_approval_count' => ApprovalEvent::query()->where('visit_id', $forcedCloseOrder->id)->count(),
    'forced_present_hold' => $forcedPresentHoldResult,
    'forced_present_auth' => $forcedPresentAuthResult,
    'forced_present_approval_count' => ApprovalEvent::query()->where('visit_id', $forcedPresentOrder->id)->count(),
    'forced_present_current' => app(CustomerEstimatePresentation::class)->currentRevision($forcedPresentOrder->fresh())?->id,
    'deposit_presented_amount' => $presentedDeposit,
    'deposit_charge_after_price_drop' => $depositCharge,
], JSON_THROW_ON_ERROR);
