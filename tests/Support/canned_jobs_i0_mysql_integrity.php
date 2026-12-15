<?php

/**
 * Disposable MySQL helper for I0 financial integrity assertions.
 * Invoked only through DisposableMySqlIntegration::run().
 */

use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderEstimateInstrumentProjection;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderPosting;
use App\Ark\Operations\RepairOrders\SyncLinePricingReadiness;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Install\InstallationState;
use App\Ark\Operations\WorkTemplates\AllocateHistoricalLaborHours;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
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
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);
InstallationState::markInstalled();
ShopDisplayTimezone::apply();
ShopSettings::current()->update(['shop_fee_enabled' => false, 'tax_enabled' => false]);

$sync = app(SyncLinePricingReadiness::class);
$zeroSell = $sync->attributesForNewPart(null, 0, intentionalZeroSell: false);
$intentionalZero = $sync->attributesForNewPart(null, 0, intentionalZeroSell: true);

$allocate = app(AllocateHistoricalLaborHours::class)->proportionally([1.0, 0.5], 3.25);

$concern = new RepairOrderConcern([
    'disposition' => RepairOrderConcernDisposition::Approved,
    'summary' => 'MySQL I0 labor',
]);
$concern->id = 1;
$labor = new RepairOrderLine([
    'type' => RepairOrderLineType::Labor,
    'repair_order_concern_id' => 1,
    'description' => 'Diagnostic',
    'quantity' => '1.00',
    'labor_billed_hours' => '1.00',
    'unit_price_cents' => 16500,
    'subtotal_cents' => 16500,
    'total_cents' => 16500,
]);
$labor->id = 1;
$labor->setRelation('concern', $concern);
$tech = new User(['name' => 'MySQL Tech']);
$tech->labor_cost_cents = null;
$ro = new RepairOrder;
$ro->repair_order_id = 1;
$ro->setRelation('concerns', collect([$concern]));
$ro->setRelation('lines', collect([$labor]));
$ro->setRelation('assignedTechnician', $tech);
$totals = new EstimateTotals(
    lines: collect([$labor]),
    concernSubtotals: [1 => 16500],
    laborCents: 16500,
    partsCents: 0,
    feesCents: 0,
    taxCents: 0,
    grossLaborCents: 16500,
    grossPartsCents: 0,
);
$margin = collect(RepairOrderEstimateInstrumentProjection::for($ro, $totals)['instruments'])
    ->firstWhere('key', 'margin');

$readiness = app(BillableWorkReadiness::class);
$posting = app(RepairOrderPosting::class);

echo json_encode([
    'driver' => config('database.default'),
    'zero_sell_without_flag' => $zeroSell['selling_price_basis'],
    'zero_sell_intentional' => $intentionalZero['selling_price_basis'],
    'allocation' => $allocate,
    'margin_value' => $margin['value'] ?? null,
    'margin_badge' => $margin['badge'] ?? null,
    'readiness_class' => $readiness::class,
    'posting_class' => $posting::class,
    'database' => $mysql['database'],
], JSON_THROW_ON_ERROR);
