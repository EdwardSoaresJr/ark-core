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
        'spark_markup' => '20.00',
        'battery_markup' => '20.00',
        'wiper_markup' => '20.00',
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

    foreach (['actual_historical', 'current_matrix', 'progressive', 'progressive_with_commodities', 'target_gross_margin', 'progressive_toward_target'] as $key) {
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
