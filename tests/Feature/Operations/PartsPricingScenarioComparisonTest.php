<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PartsPricing\PartsPricingPresets;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update([
        'parts_matrices' => ShopSettings::DEFAULT_PARTS_MATRICES,
        'parts_pricing_draft' => null,
        'tax_enabled' => false,
        'shop_fee_enabled' => false,
    ]);
});

function partsPricingComparisonAdmin(): User
{
    return User::factory()->create()->assignRole(ArkRole::Admin->value);
}

function seedComparisonSoldPart(array $overrides = []): RepairOrderLine
{
    $customer = Customer::query()->create([
        'first_name' => 'Compare',
        'last_name' => 'Owner',
        'customer_type' => $overrides['customer_type'] ?? 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Toyota',
        'model' => 'Camry',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Comparison',
        'posted_at' => now(),
        'closed_at' => now(),
        'payment_status' => 'paid',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Sold part',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'billing_posture' => $overrides['billing_posture'] ?? 'customer_pay',
    ]);

    return RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => $overrides['description'] ?? 'Alternator',
        'quantity' => '1.00',
        'unit_price_cents' => $overrides['unit_price_cents'] ?? 15000,
        'part_cost_cents' => array_key_exists('part_cost_cents', $overrides) ? $overrides['part_cost_cents'] : 10000,
        'subtotal_cents' => $overrides['subtotal_cents'] ?? 15000,
        'pricing_mode' => 'matrix',
        'pricing_matrix_key' => $overrides['pricing_matrix_key'] ?? 'aft-parts',
        'matrix_applied' => true,
        'is_overridden' => (bool) ($overrides['is_overridden'] ?? false),
    ]);
}

function comparisonPayload(array $overrides = []): array
{
    return [
        'from' => now()->subDay()->toDateString(),
        'to' => now()->addDay()->toDateString(),
        'population' => 'completed_sold',
        'reprice_overrides' => true,
        'matrix_key' => 'aft-parts',
        'progressive_points' => PartsPricingPresets::find('lugsnplugs-recommended')['points'],
        'gross_profit_adjustment' => '100.00',
        'target_gross_margin' => '45.00',
        'blended_target_margin' => '40.00',
        'blended_scope' => 'entire_population',
        ...$overrides,
    ];
}

test('scenario comparison uses one historical population and does not change prices or active method', function () {
    $this->actingAs(partsPricingComparisonAdmin());
    $line = seedComparisonSoldPart();
    seedComparisonSoldPart([
        'description' => 'NGK Iridium Spark Plug',
        'unit_price_cents' => 1800,
        'part_cost_cents' => 1000,
        'subtotal_cents' => 1800,
    ]);
    seedComparisonSoldPart([
        'description' => 'Unknown cost gasket',
        'unit_price_cents' => 2500,
        'part_cost_cents' => null,
        'subtotal_cents' => 2500,
    ]);
    $repairPal = seedComparisonSoldPart([
        'description' => 'RepairPal pump',
        'billing_posture' => 'repairpal',
        'unit_price_cents' => 9000,
        'part_cost_cents' => 6000,
        'subtotal_cents' => 9000,
    ]);
    seedComparisonSoldPart([
        'description' => 'Fleet filter',
        'billing_posture' => 'fleet',
        'customer_type' => 'Fleet',
        'unit_price_cents' => 4000,
        'part_cost_cents' => 2500,
        'subtotal_cents' => 4000,
    ]);

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.compare'), comparisonPayload());

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('activated', false)
        ->assertJsonPath('line_count', 5)
        ->assertJsonPath('scenarios.actual_historical.ok', true)
        ->assertJsonPath('scenarios.current_matrix.ok', true)
        ->assertJsonPath('scenarios.progressive.ok', true)
        ->assertJsonPath('scenarios.progressive_with_commodities.ok', true)
        ->assertJsonPath('scenarios.category_strategy.ok', true)
        ->assertJsonPath('scenarios.category_strategy_preserve_overrides.ok', true)
        ->assertJsonPath('scenarios.target_gross_margin.ok', true)
        ->assertJsonPath('scenarios.progressive_toward_target.ok', true);

    expect($response->json('scenarios.progressive.parts_revenue_cents'))->toBeInt()
        ->and($response->json('scenarios.progressive.average_repair_order_delta_cents'))->not->toBeNull()
        ->and($response->json('scenarios.progressive.median_repair_order_delta_cents'))->not->toBeNull()
        ->and($response->json('scenarios.progressive.gross_profit_vs_historical_cents'))->not->toBeNull()
        ->and($response->json('scenarios.progressive.gross_profit_vs_active_cents'))->not->toBeNull()
        ->and($response->json('scenarios.progressive.excluded.unknown_cost.count'))->toBe(1)
        ->and($response->json('scenarios.progressive.excluded.restricted_channel.count'))->toBe(1)
        ->and(collect($response->json('scenarios.progressive.by_channel_group'))->pluck('label')->all())->toContain('Retail', 'RepairPal', 'Fleet')
        ->and($response->json('scenarios.progressive.cost_ranges'))->not->toBeEmpty()
        ->and($response->json('scenarios.actual_historical.draftable'))->toBeFalse()
        ->and($response->json('scenarios.progressive.draftable'))->toBeTrue()
        ->and($response->json('scenarios.current_matrix.draft.pricing_method'))->toBe('matrix')
        ->and($line->fresh()->unit_price_cents)->toBe(15000)
        ->and($line->fresh()->subtotal_cents)->toBe(15000)
        ->and($repairPal->fresh()->unit_price_cents)->toBe(9000)
        ->and(ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts')['pricing_method'] ?? 'matrix')->toBe('matrix')
        ->and(ShopSettings::current()->fresh()->parts_pricing_draft)->toBeNull();

    foreach (['actual_historical', 'current_matrix', 'progressive', 'progressive_with_commodities', 'category_strategy', 'category_strategy_preserve_overrides', 'target_gross_margin', 'progressive_toward_target'] as $key) {
        $scenario = $response->json('scenarios.'.$key);
        expect($scenario['total_revenue_cents'])->toBe($scenario['eligible_revenue_cents'] + $scenario['excluded_revenue_cents'])
            ->and($scenario['verified_gross_profit_cents'])->toBe($scenario['eligible_revenue_cents'] - $scenario['known_acquisition_cost_cents'])
            ->and($scenario['excluded_revenue_cents'])->toBe(2500)
            ->and($scenario['excluded_line_count'])->toBe(1)
            ->and($scenario['preserved_line_count'])->toBe(1)
            ->and($scenario['preserved_revenue_cents'])->toBe(9000)
            ->and($scenario['eligible_line_count'])->toBe(4);
    }

    expect($response->json('comparison_population.line_count'))->toBe(5)
        ->and($response->json('comparison_population.excluded_revenue_cents'))->toBe(2500)
        ->and($response->json('comparison_population.preserved_revenue_cents'))->toBe(9000)
        ->and($response->json('scenarios.actual_historical.total_revenue_cents'))->toBe(32300)
        ->and($response->json('scenarios.actual_historical.eligible_revenue_cents'))->toBe(29800)
        ->and($response->json('scenarios.actual_historical.verified_gross_profit_cents'))->toBe(
            $response->json('scenarios.actual_historical.eligible_revenue_cents') - $response->json('scenarios.actual_historical.known_acquisition_cost_cents')
        );
});

test('recorded zero-dollar package components stay zero and are not repriced as standalone sales', function () {
    $this->actingAs(partsPricingComparisonAdmin());
    seedComparisonSoldPart();
    $filter = seedComparisonSoldPart([
        'description' => 'Engine Oil Filter',
        'unit_price_cents' => 0,
        'part_cost_cents' => 898,
        'subtotal_cents' => 0,
    ]);

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.compare'), comparisonPayload())
        ->assertOk();

    expect($response->json('scenarios.actual_historical.total_revenue_cents'))->toBe(15000)
        ->and($response->json('scenarios.current_matrix.total_revenue_cents'))->toBe(19500)
        ->and($response->json('scenarios.current_matrix.known_acquisition_cost_cents'))->toBe(10898)
        ->and($response->json('scenarios.progressive.total_revenue_cents'))->toBeGreaterThan(15000)
        ->and($filter->fresh()->subtotal_cents)->toBe(0)
        ->and($filter->fresh()->unit_price_cents)->toBe(0);
});

test('saving a compared scenario as a draft does not activate pricing', function () {
    $this->actingAs(partsPricingComparisonAdmin());
    seedComparisonSoldPart();

    $comparison = $this->postJson(route('operations.settings.shop.parts-pricing.compare'), comparisonPayload())
        ->assertOk()
        ->json('scenarios.progressive.draft');

    $this->postJson(route('operations.settings.shop.parts-pricing.draft', 'aft-parts'), $comparison)
        ->assertOk()
        ->assertJsonPath('committed', true);

    expect(ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts')['pricing_method'] ?? 'matrix')->toBe('matrix')
        ->and(ShopSettings::current()->fresh()->parts_pricing_draft['pricing_method'])->toBe('progressive');
});

test('completed sold includes unposted paid closes without treating them as collected payment work', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Paid',
        'last_name' => 'Close',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2016,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Paid close',
        'posted_at' => null,
        'closed_at' => now(),
        'close_variant_key' => 'paid',
        'payment_status' => 'unpaid',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Sold part',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'billing_posture' => 'customer_pay',
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Radiator',
        'quantity' => '1.00',
        'unit_price_cents' => 20000,
        'part_cost_cents' => 12000,
        'subtotal_cents' => 20000,
        'pricing_mode' => 'matrix',
        'pricing_matrix_key' => 'aft-parts',
        'matrix_applied' => true,
    ]);

    $from = now()->subDay()->startOfDay();
    $to = now()->addDay()->endOfDay();
    $simulator = app(\App\Ark\Operations\PartsPricing\PartsPricingHistoricalSimulator::class);

    expect($simulator->populationLines($from, $to, 'completed_sold'))->toHaveCount(1)
        ->and($simulator->populationLines($from, $to, 'payment_based'))->toHaveCount(0)
        ->and($simulator->populationLines($from, $to, 'posted_sales'))->toHaveCount(0);

    $completed = app(\App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator::class)->compare($from, $to, [
        'population' => 'completed_sold',
    ]);
    $collected = app(\App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator::class)->compare($from, $to, [
        'population' => 'payment_based',
    ]);

    expect($completed['line_count'])->toBe(1)
        ->and($completed['population_note'])->toContain('not verified collected revenue')
        ->and($completed['comparison_population']['unposted_paid_close_line_count'])->toBe(1)
        ->and($completed['comparison_population']['unposted_paid_close_revenue_cents'])->toBe(20000)
        ->and($completed['comparison_population']['payment_status_paid_line_count'])->toBe(0)
        ->and($collected['line_count'])->toBe(0);
});

test('posted unpaid sales stay in posted sales and completed sold, not payment-based collected work', function () {
    $line = seedComparisonSoldPart([
        'description' => 'Posted unpaid radiator',
        'unit_price_cents' => 18000,
        'part_cost_cents' => 11000,
        'subtotal_cents' => 18000,
    ]);
    $line->repairOrder->update(['payment_status' => 'unpaid']);

    $from = now()->subDay()->startOfDay();
    $to = now()->addDay()->endOfDay();
    $simulator = app(\App\Ark\Operations\PartsPricing\PartsPricingHistoricalSimulator::class);

    expect($simulator->populationLines($from, $to, 'completed_sold'))->toHaveCount(1)
        ->and($simulator->populationLines($from, $to, 'posted_sales'))->toHaveCount(1)
        ->and($simulator->populationLines($from, $to, 'payment_based'))->toHaveCount(0);

    $posted = app(\App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator::class)->compare($from, $to, [
        'population' => 'posted_sales',
    ]);

    expect($posted['line_count'])->toBe(1)
        ->and($posted['population_note'])->toContain('reporting definition')
        ->and($posted['comparison_population']['unposted_paid_close_line_count'])->toBe(0)
        ->and($posted['comparison_population']['payment_status_paid_line_count'])->toBe(0);
});

test('expanded categories classify filters batteries and assemblies without inventing a commodity overlay', function () {
    seedComparisonSoldPart([
        'description' => 'Oil Filter',
        'unit_price_cents' => 1800,
        'part_cost_cents' => 800,
        'subtotal_cents' => 1800,
    ]);
    seedComparisonSoldPart([
        'description' => 'Spark Plug Wire Set',
        'unit_price_cents' => 4500,
        'part_cost_cents' => 2200,
        'subtotal_cents' => 4500,
    ]);
    seedComparisonSoldPart([
        'description' => 'Ignition Coil',
        'unit_price_cents' => 6200,
        'part_cost_cents' => 3100,
        'subtotal_cents' => 6200,
    ]);
    seedComparisonSoldPart([
        'description' => 'NGK Iridium Spark Plug',
        'unit_price_cents' => 1600,
        'part_cost_cents' => 900,
        'subtotal_cents' => 1600,
    ]);
    seedComparisonSoldPart([
        'description' => 'HV Battery',
        'unit_price_cents' => 234792,
        'part_cost_cents' => 173920,
        'subtotal_cents' => 234792,
    ]);

    $report = app(\App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator::class)->compare(
        now()->subDay()->startOfDay(),
        now()->addDay()->endOfDay(),
    );

    expect($report['ok'])->toBeTrue()
        ->and($report['scenarios']['category_strategy']['commodity_lines_applied'])->toBe(0)
        ->and($report['classification']['counts']['unclassified:none'] ?? 0)->toBe(2)
        ->and($report['classification']['counts']['spark_plugs:high'] ?? 0)->toBe(1)
        ->and($report['classification']['counts']['oil_filters:high'] ?? 0)->toBe(1)
        ->and($report['classification']['counts']['high_cost_assemblies:high'] ?? 0)->toBe(1)
        ->and($report['classification']['counts']['batteries:high'] ?? 0)->toBe(0)
        ->and($report['scenarios']['category_strategy']['by_category'])->not->toBeEmpty();
});

test('manual sell overrides stay recorded when historical override repricing is off', function () {
    $overridden = seedComparisonSoldPart([
        'description' => 'NGK Iridium Spark Plug',
        'unit_price_cents' => 2400,
        'part_cost_cents' => 900,
        'subtotal_cents' => 2400,
        'is_overridden' => true,
    ]);

    $report = app(\App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator::class)->compare(
        now()->subDay()->startOfDay(),
        now()->addDay()->endOfDay(),
        ['reprice_overrides' => false],
    );

    expect($report['ok'])->toBeTrue()
        ->and($report['scenarios']['category_strategy']['parts_revenue_cents'])->toBe(2400)
        ->and($report['scenarios']['category_strategy_preserve_overrides']['parts_revenue_cents'])->toBe(2400)
        ->and($overridden->fresh()->unit_price_cents)->toBe(2400)
        ->and($overridden->fresh()->is_overridden)->toBeTrue();
});

test('comparison defaults the blended scope when the caller omits it', function () {
    seedComparisonSoldPart();

    $report = app(\App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator::class)->compare(
        now()->subDay()->startOfDay(),
        now()->addDay()->endOfDay(),
        [
            'target_gross_margin' => '45.00',
            'blended_target_margin' => '40.00',
        ],
    );

    expect($report['ok'])->toBeTrue()
        ->and($report['targets']['blended_scope'])->toBe('entire_population')
        ->and($report['scenarios']['progressive_toward_target']['ok'])->toBeTrue();

    $this->artisan('ark:parts-pricing:scenario-compare', [
        '--from' => now()->subDay()->toDateString(),
        '--to' => now()->addDay()->toDateString(),
        '--json' => true,
    ])->assertSuccessful();
});

test('configurable blended target changes the adjusted progressive scenario', function () {
    $this->actingAs(partsPricingComparisonAdmin());
    seedComparisonSoldPart();

    $forty = $this->postJson(route('operations.settings.shop.parts-pricing.compare'), comparisonPayload([
        'blended_target_margin' => '40.00',
    ]))->assertOk();
    $fifty = $this->postJson(route('operations.settings.shop.parts-pricing.compare'), comparisonPayload([
        'blended_target_margin' => '55.00',
    ]))->assertOk();

    expect($forty->json('scenarios.progressive_toward_target.recommendation.target_margin'))->toBe('40.00')
        ->and($fifty->json('scenarios.progressive_toward_target.recommendation.target_margin'))->toBe('55.00')
        ->and($forty->json('targets.blended_target_margin'))->toBe('40.00')
        ->and($fifty->json('targets.blended_target_margin'))->toBe('55.00');
});
