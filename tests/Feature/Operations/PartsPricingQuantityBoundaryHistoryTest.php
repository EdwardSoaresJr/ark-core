<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCategoryCatalog;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLinePricing;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));
    ShopSettings::current()->update([
        'parts_matrices' => ShopSettings::DEFAULT_PARTS_MATRICES,
        'parts_pricing_draft' => null,
        'parts_pricing_revisions' => null,
        'parts_category_policies' => null,
        'parts_category_pricing_draft' => null,
        'parts_category_pricing_revisions' => null,
        'tax_enabled' => false,
        'shop_fee_enabled' => false,
    ]);
});

function qaPricingConfiguration(string $method): array
{
    if ($method === 'matrix') {
        return [
            'pricing_method' => 'matrix',
            'rows' => [
                ['min_cost' => '0.00', 'max_cost' => '99.99', 'markup_percentage' => '100.00', 'sort_order' => 1],
                ['min_cost' => '100.00', 'max_cost' => '200.00', 'markup_percentage' => '50.00', 'sort_order' => 2],
                ['min_cost' => '200.01', 'max_cost' => null, 'markup_percentage' => '25.00', 'sort_order' => 3],
            ],
        ];
    }

    return [
        'pricing_method' => 'progressive',
        'progressive_points' => [
            ['cost' => '0.00', 'sell' => '0.00'],
            ['cost' => '10.00', 'sell' => '20.00'],
            ['cost' => '100.00', 'sell' => '155.00'],
            ['cost' => '200.00', 'sell' => '280.00'],
        ],
        'gross_profit_adjustment' => '100.00',
    ];
}

function qaPricingOrder(): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Pricing',
        'last_name' => 'Fixture',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2020,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $order = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Pricing regression fixture',
    ]);
    RepairOrderConcern::query()->create([
        'repair_order_id' => $order->id,
        'summary' => 'Pricing fixture concern',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'sort_order' => 1,
    ]);

    return $order->fresh();
}

function qaStorePricedPart(
    RepairOrder $order,
    string $cost,
    string $quantity = '1.00',
    string $description = 'Control arm assembly',
    ?string $manualPrice = null,
): RepairOrderLine {
    $concern = $order->concerns()->firstOrFail();
    $data = [
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'description' => $description,
        'quantity' => $quantity,
        'part_cost' => $cost,
        'pricing_mode' => $manualPrice === null ? 'matrix' : 'manual',
        'pricing_matrix_key' => 'aft-parts',
        'pricing_matrix_explicit' => true,
    ];
    if ($manualPrice !== null) {
        $data['unit_price'] = $manualPrice;
    }
    $attributes = app(RepairOrderLinePricing::class)->attributesFor($data, $order->fresh());

    return RepairOrderLine::query()->create([
        'repair_order_id' => $order->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => $description,
        'subtotal_cents' => app(EstimateTotalsCalculator::class)->lineTotalCents($quantity, (int) $attributes['unit_price_cents']),
        ...$attributes,
    ])->fresh();
}

function qaCategoryPolicies(string $margin): array
{
    $policies = PartsPricingCategoryCatalog::normalizePolicies(null);
    foreach ($policies as &$policy) {
        if ($policy['key'] === 'spark_plugs') {
            $policy = [
                ...$policy,
                'enabled' => true,
                'policy' => 'target_gross_margin',
                'target_gross_margin' => $margin,
            ];
        }
    }

    return $policies;
}

test('fractional part quantities extend the unit price selected by the active pricing method', function (
    string $method,
    string $quantity,
    int $unit,
    int $total,
): void {
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), qaPricingConfiguration($method))->assertOk();

    // The extended acquisition cost of larger quantities crosses into another bracket.
    // Pricing must still use the acquisition cost of one unit.
    $line = qaStorePricedPart(qaPricingOrder(), '60.00', $quantity);

    expect($line->unit_price_cents)->toBe($unit)
        ->and($line->part_cost_cents)->toBe(6000)
        ->and((float) $line->quantity)->toBe((float) $quantity)
        ->and($line->subtotal_cents)->toBe($total)
        ->and(app(EstimateTotalsCalculator::class)->lineSellSubtotalCents($line))->toBe($total)
        ->and($line->parts_pricing_provenance['pricing_method'])->toBe($method);
})->with([
    'matrix quarter' => ['matrix', '0.25', 12000, 3000],
    'matrix fractional' => ['matrix', '1.50', 12000, 18000],
    'matrix multiple' => ['matrix', '2.75', 12000, 33000],
    'progressive quarter' => ['progressive', '0.25', 9500, 2375],
    'progressive fractional' => ['progressive', '1.50', 9500, 14250],
    'progressive multiple' => ['progressive', '2.75', 9500, 26125],
]);

test('fractional odd-cent part prices round the extended total half up', function (string $method, string $cost, int $unit): void {
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), qaPricingConfiguration($method))->assertOk();

    $line = qaStorePricedPart(qaPricingOrder(), $cost, '0.50');

    expect($line->unit_price_cents)->toBe($unit)
        ->and($unit % 2)->toBe(1)
        ->and($line->subtotal_cents)->toBe(intdiv($unit + 1, 2));
})->with([
    'matrix' => ['matrix', '100.02', 15003],
    'progressive' => ['progressive', '10.02', 2003],
]);

test('traditional matrix applies inclusive bracket boundaries to persisted part lines', function (string $cost, int $expected): void {
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), qaPricingConfiguration('matrix'))->assertOk();

    $line = qaStorePricedPart(qaPricingOrder(), $cost);

    expect($line->unit_price_cents)->toBe($expected)
        ->and($line->subtotal_cents)->toBe($expected)
        ->and($line->parts_pricing_provenance['pricing_method'])->toBe('matrix');
})->with([
    'below first boundary' => ['99.98', 19996],
    'inclusive end of first bracket' => ['99.99', 19998],
    'inclusive start of second bracket' => ['100.00', 15000],
    'above second bracket start' => ['100.01', 15002],
    'below second bracket end' => ['199.99', 29999],
    'inclusive end of second bracket' => ['200.00', 30000],
    'open-ended bracket start' => ['200.01', 25001],
]);

test('progressive pricing remains continuous at every configured reference point', function (): void {
    $configuration = qaPricingConfiguration('progressive');
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), $configuration)->assertOk();
    $order = qaPricingOrder();
    $calculator = app(PartsPricingCalculator::class);
    $matrix = ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts');

    foreach ([
        1000 => [1998, 2000, 2002],
        10000 => [15499, 15500, 15501],
        20000 => [27999, 28000, 28001],
    ] as $boundary => $expected) {
        $actual = [];
        foreach ([-1, 0, 1] as $offset) {
            $cost = $boundary + $offset;
            $line = qaStorePricedPart($order, number_format($cost / 100, 2, '.', ''));
            $actual[] = $line->unit_price_cents;
        }
        expect($actual[1])->toBe($expected[1])
            ->and($actual[0])->toBeLessThanOrEqual($actual[1])
            ->and($actual[1])->toBeLessThanOrEqual($actual[2])
            ->and($actual[2] - $actual[0])->toBeLessThanOrEqual(4)
            ->and(abs($actual[0] - $expected[0]))->toBeLessThanOrEqual(1)
            ->and(abs($actual[2] - $expected[2]))->toBeLessThanOrEqual(1);
    }

    $previous = 0;
    for ($cost = 1; $cost <= 20100; $cost++) {
        $price = $calculator->suggest($cost, $matrix)['suggested_price_cents'];
        if ($price < $previous || $price - $previous > 3) {
            $this->fail("Progressive price discontinuity at {$cost} cents: {$previous} to {$price}.");
        }
        $previous = $price;
    }
});

test('category policy revision can be restored as a draft and reactivated without rewriting history', function (): void {
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), qaPricingConfiguration('matrix'))->assertOk();
    $this->postJson(route('operations.settings.shop.parts-pricing.categories.activate'), ['policies' => qaCategoryPolicies('50.00')])->assertOk();

    $originalPolicies = ShopSettings::current()->fresh()->parts_category_policies;
    $originalLine = qaStorePricedPart(qaPricingOrder(), '10.00', '1.50', 'NGK Iridium Spark Plug');
    expect($originalLine->unit_price_cents)->toBe(2000);

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.activate'), ['policies' => qaCategoryPolicies('20.00')])->assertOk();
    $changedLine = qaStorePricedPart(qaPricingOrder(), '10.00', '1.50', 'NGK Iridium Spark Plug');
    expect($changedLine->unit_price_cents)->toBe(1250);

    $history = ShopSettings::current()->fresh()->parts_category_pricing_revisions;
    expect($history)->toHaveCount(2)
        ->and($history[1]['policies'])->toBe($originalPolicies);

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.draft'), ['policies' => $history[1]['policies']])->assertOk();
    $settings = ShopSettings::current()->fresh();
    expect($settings->parts_category_policies)->toBe($history[0]['policies'])
        ->and($settings->parts_category_pricing_draft['policies'])->toBe($originalPolicies)
        ->and($settings->parts_category_pricing_revisions)->toBe($history);

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.activate'), [
        'policies' => $settings->parts_category_pricing_draft['policies'],
    ])->assertOk();

    $settings = ShopSettings::current()->fresh();
    expect($settings->parts_category_policies)->toBe($originalPolicies)
        ->and($settings->parts_category_pricing_draft)->toBeNull()
        ->and($settings->parts_category_pricing_revisions)->toHaveCount(3)
        ->and($settings->parts_category_pricing_revisions[0]['policies'])->toBe($originalPolicies)
        ->and(array_slice($settings->parts_category_pricing_revisions, 1))->toBe($history);

    $restoredLine = qaStorePricedPart(qaPricingOrder(), '10.00', '1.50', 'NGK Iridium Spark Plug');
    expect($restoredLine->unit_price_cents)->toBe(2000)
        ->and($restoredLine->subtotal_cents)->toBe(3000)
        ->and($originalLine->fresh()->unit_price_cents)->toBe(2000)
        ->and($originalLine->fresh()->parts_pricing_provenance)->toBe($originalLine->parts_pricing_provenance)
        ->and($changedLine->fresh()->unit_price_cents)->toBe(1250)
        ->and($changedLine->fresh()->parts_pricing_provenance)->toBe($changedLine->parts_pricing_provenance);
});

test('pricing changes preserve stored automatic and manual repair order prices', function (string $method): void {
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), qaPricingConfiguration($method))->assertOk();

    $open = qaPricingOrder();
    $closed = qaPricingOrder();
    $lines = [
        qaStorePricedPart($open, '60.00', '1.50'),
        qaStorePricedPart($open, '60.00', '0.50', 'Control arm assembly', '111.11'),
        qaStorePricedPart($closed, '60.00', '2.00'),
    ];
    $closed->update(['status' => RepairOrderStatus::Closed, 'posted_at' => now(), 'closed_at' => now()]);

    $snapshot = fn (): array => collect($lines)->map(fn (RepairOrderLine $line): array => $line->fresh()->only([
        'quantity', 'unit_price_cents', 'part_cost_cents', 'subtotal_cents',
        'matrix_suggested_price_cents', 'pricing_mode', 'pricing_matrix_key',
        'is_overridden', 'parts_pricing_provenance',
    ]))->all();
    $before = $snapshot();

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), [
        'pricing_method' => 'target_gross_margin',
        'target_gross_margin' => '60.00',
    ])->assertOk();
    expect($snapshot())->toBe($before);

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.activate'), ['policies' => qaCategoryPolicies('50.00')])->assertOk();
    $this->get(route('operations.repair-orders.show', $open))->assertOk();
    expect($snapshot())->toBe($before);

    $newLine = qaStorePricedPart(qaPricingOrder(), '60.00', '1.50');
    expect($newLine->unit_price_cents)->toBe(15000)
        ->and($newLine->subtotal_cents)->toBe(22500)
        ->and($newLine->unit_price_cents)->not->toBe($lines[0]->unit_price_cents)
        ->and($lines[1]->fresh()->unit_price_cents)->toBe(11111);

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), qaPricingConfiguration($method))->assertOk();
    expect($snapshot())->toBe($before);
})->with(['matrix', 'progressive']);
