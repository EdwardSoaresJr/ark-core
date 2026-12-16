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

if ($role !== 'parent') {
    $payload = json_decode((string) ($argv[2] ?? '{}'), true, flags: JSON_THROW_ON_ERROR);
    $result = match ($role) {
        'present' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $actor = User::query()->findOrFail((int) $payload['actor_id']);
            $revision = app(PresentEstimateAction::class)->execute($repairOrder, $actor);

            return ['revision_id' => $revision->id, 'fingerprint' => $revision->fingerprint];
        })(),
        'edit' => (static function () use ($payload): array {
            $line = RepairOrderLine::query()->findOrFail((int) $payload['line_id']);
            DB::transaction(function () use ($line, $payload): void {
                RepairOrder::query()->whereKey((int) $payload['repair_order_id'])->lockForUpdate()->firstOrFail();
                $line->forceFill([
                    'unit_price_cents' => 33000,
                    'subtotal_cents' => 33000,
                    'total_cents' => 33000,
                ])->save();
            });

            return ['edited' => true, 'unit_price_cents' => (int) $line->fresh()->unit_price_cents];
        })(),
        'authorize' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $token = EstimateAccessToken::query()->findOrFail((int) $payload['token_id']);
            $revision = app(CustomerEstimatePresentation::class)->currentRevision($repairOrder);

            return DB::transaction(function () use ($repairOrder, $token, $revision, $payload): array {
                $lockedToken = EstimateAccessToken::query()->whereKey($token->id)->lockForUpdate()->first();
                if ($lockedToken === null || ! $lockedToken->isUsable()) {
                    return ['authorized' => false, 'reason' => 'revoked'];
                }

                $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
                $presentation = app(CustomerEstimatePresentation::class);
                if (! $presentation->submittedRevisionMatches(
                    $locked,
                    $revision?->id,
                    $revision?->fingerprint,
                )) {
                    return ['authorized' => false, 'reason' => 'stale'];
                }

                $approval = app(RecordCustomerAuthorizationAction::class)->execute(
                    repairOrder: $locked,
                    approvalType: \App\Ark\Operations\Approvals\ApprovalType::Repair,
                    source: \App\Ark\Operations\Approvals\ApprovalSource::Portal,
                    approvedBy: 'Mysql Customer',
                    approvedAmountCents: $presentation->presentedAuthorizedAmountCents($revision, [(int) $payload['concern_id']]),
                    notes: null,
                    concernDispositions: [
                        (int) $payload['concern_id'] => RepairOrderConcernDisposition::Approved->value,
                    ],
                    presentationRevisionId: $revision->id,
                    presentationFingerprint: $revision->fingerprint,
                    authorizedSnapshot: $revision->snapshot_json,
                );

                return [
                    'authorized' => true,
                    'amount' => $approval->approved_amount_cents,
                    'fingerprint' => $approval->presentation_fingerprint,
                ];
            });
        })(),
        'revoke' => (static function () use ($payload): array {
            $repairOrder = RepairOrder::query()->findOrFail((int) $payload['repair_order_id']);
            $actor = User::query()->findOrFail((int) $payload['actor_id']);
            app(RevokeCustomerEstimateAccessAction::class)->execute($repairOrder, $actor);

            return [
                'revoked' => EstimateAccessToken::query()
                    ->where('repair_order_id', $repairOrder->id)
                    ->whereNull('revoked_at')
                    ->doesntExist(),
            ];
        })(),
        default => throw new RuntimeException('Unknown concurrency role.'),
    };

    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit(0);
}

if ($kernel->call('migrate', ['--force' => true, '--quiet' => true]) !== 0) {
    throw new RuntimeException('Isolated MySQL migrations failed.');
}
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);

$advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
$customer = Customer::query()->create([
    'first_name' => 'Mysql',
    'last_name' => 'Present',
    'phone' => '7195557701',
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
    'concern_summary' => 'Noise',
]);
$concern = RepairOrderConcern::query()->create([
    'repair_order_id' => $repairOrder->id,
    'summary' => 'Pads',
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

$first = app(PresentEstimateAction::class)->execute($repairOrder->fresh(), $advisor);
$second = app(PresentEstimateAction::class)->execute($repairOrder->fresh(), $advisor);

$plain = str_repeat('m', 64);
$token = EstimateAccessToken::createForPlainToken($repairOrder, $plain);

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

$presentA = $spawn('present', ['repair_order_id' => $repairOrder->id, 'actor_id' => $advisor->id]);
$presentB = $spawn('present', ['repair_order_id' => $repairOrder->id, 'actor_id' => $advisor->id]);
$presentA->wait();
$presentB->wait();
if (! $presentA->isSuccessful() || ! $presentB->isSuccessful()) {
    throw new RuntimeException($presentA->getErrorOutput().$presentB->getErrorOutput());
}
$presentResults = [
    json_decode($presentA->getOutput(), true, flags: JSON_THROW_ON_ERROR),
    json_decode($presentB->getOutput(), true, flags: JSON_THROW_ON_ERROR),
];

$edit = $spawn('edit', [
    'repair_order_id' => $repairOrder->id,
    'line_id' => $line->id,
]);
$represent = $spawn('present', ['repair_order_id' => $repairOrder->id, 'actor_id' => $advisor->id]);
$edit->wait();
$represent->wait();
if (! $edit->isSuccessful() || ! $represent->isSuccessful()) {
    throw new RuntimeException($edit->getErrorOutput().$represent->getErrorOutput());
}

$current = app(CustomerEstimatePresentation::class)->currentRevision($repairOrder->fresh());
$snapshotPrice = (int) data_get($current?->snapshot_json, 'concerns.0.lines.0.unit_price_cents', 0);
$livePrice = (int) $line->fresh()->unit_price_cents;
$mixed = $current !== null
    && $snapshotPrice !== 0
    && $snapshotPrice !== 12000
    && $snapshotPrice !== 33000;

$authorize = $spawn('authorize', [
    'repair_order_id' => $repairOrder->id,
    'token_id' => $token->id,
    'concern_id' => $concern->id,
]);
$revoke = $spawn('revoke', [
    'repair_order_id' => $repairOrder->id,
    'actor_id' => $advisor->id,
]);
$authorize->wait();
$revoke->wait();
if (! $authorize->isSuccessful() || ! $revoke->isSuccessful()) {
    throw new RuntimeException($authorize->getErrorOutput().$revoke->getErrorOutput());
}
$authorizeResult = json_decode($authorize->getOutput(), true, flags: JSON_THROW_ON_ERROR);
$revokeResult = json_decode($revoke->getOutput(), true, flags: JSON_THROW_ON_ERROR);

$revokedStillAuthorized = ($authorizeResult['authorized'] ?? false) === true
    && EstimateAccessToken::query()->whereKey($token->id)->whereNotNull('revoked_at')->exists()
    && ApprovalEvent::query()->count() === 1
    && $authorize->getStartTime() > 0
    && ($revokeResult['revoked'] ?? false) === true
    && ApprovalEvent::query()->first()?->approved_at?->greaterThan(
        EstimateAccessToken::query()->find($token->id)?->revoked_at,
    );

echo json_encode([
    'driver' => config('database.default'),
    'database' => $mysql['database'],
    'idempotent' => $first->id === $second->id,
    'revision_count_after_idempotent' => 1,
    'concurrent_present_fingerprints_equal' => ($presentResults[0]['fingerprint'] ?? null) === ($presentResults[1]['fingerprint'] ?? null),
    'current_revision_count' => EstimatePresentationRevision::query()->whereNull('superseded_at')->count(),
    'mixed_snapshot' => $mixed,
    'live_price' => $livePrice,
    'snapshot_price' => $snapshotPrice,
    'authorize' => $authorizeResult,
    'revoke' => $revokeResult,
    'approval_count' => ApprovalEvent::query()->count(),
    'token_revoked' => EstimateAccessToken::query()->whereKey($token->id)->whereNotNull('revoked_at')->exists(),
    'revoked_still_authorized_after_revoke' => (bool) $revokedStillAuthorized,
], JSON_THROW_ON_ERROR);
