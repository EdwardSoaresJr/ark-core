<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PartsPricing\PartsPricingPresets;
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
    ShopSettings::current()->update([
        'parts_matrices' => ShopSettings::DEFAULT_PARTS_MATRICES,
        'tax_enabled' => false,
        'shop_fee_enabled' => false,
    ]);
});

function partsPricingAdmin(): User
{
    return User::factory()->create()->assignRole(ArkRole::Admin->value);
}

function progressiveDraftPayload(): array
{
    return [
        'pricing_method' => 'progressive',
        'progressive_points' => PartsPricingPresets::find('lugsnplugs-recommended')['points'],
        'gross_profit_adjustment' => '100.00',
    ];
}

test('saving a draft does not change active matrix pricing', function () {
    $this->actingAs(partsPricingAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.draft', 'aft-parts'), progressiveDraftPayload())
        ->assertOk()
        ->assertJsonPath('committed', true);

    $matrix = ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts');

    expect($matrix['pricing_method'] ?? 'matrix')->toBe('matrix')
        ->and(ShopSettings::current()->fresh()->parts_pricing_draft['pricing_method'])->toBe('progressive');
});

test('activating progressive pricing prices a new part line and leaves repairpal matrices unchanged', function () {
    $this->actingAs(partsPricingAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), progressiveDraftPayload())
        ->assertOk();

    $settings = ShopSettings::current()->fresh();
    expect($settings->partsMatrixByKey('aft-parts')['pricing_method'])->toBe('progressive')
        ->and($settings->partsMatrixByKey('warranty-no-markup')['pricing_method'] ?? 'matrix')->toBe('matrix')
        ->and($settings->partsMatrixByKey('fluids')['pricing_method'] ?? 'matrix')->toBe('matrix');

    $customer = Customer::query()->create([
        'first_name' => 'Pricing',
        'last_name' => 'Retail',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Toyota',
        'model' => 'Corolla',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Progressive pricing',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Filter',
        'disposition' => RepairOrderConcernDisposition::Recommended,
    ]);

    $preview = app(RepairOrderLinePricing::class)->previewFor([
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'part_cost' => '100.00',
        'pricing_mode' => 'matrix',
    ], $repairOrder->fresh(['customer', 'concerns']));

    expect($preview['matrix_suggested_price_cents'])->toBe(18500)
        ->and($preview['pricing_method'])->toBe('progressive')
        ->and($preview['parts_pricing_provenance']['pricing_method'])->toBe('progressive');

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('sellFieldLabel()', false)
        ->assertSee('Sell (Progressive)', false)
        ->assertSee('Sell (Target Margin)', false)
        ->assertSee('Pricing Group', false)
        ->assertDontSee('form-label">Parts Matrix', false);

    $fluids = app(RepairOrderLinePricing::class)->previewFor([
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'part_cost' => '100.00',
        'pricing_mode' => 'matrix',
        'pricing_matrix_key' => 'fluids',
        'pricing_matrix_explicit' => true,
    ], $repairOrder->fresh(['customer', 'concerns']));

    expect($fluids['pricing_matrix_key'])->toBe('fluids')
        ->and($fluids['parts_pricing_provenance']['pricing_method'])->toBe('matrix')
        ->and($fluids['matrix_suggested_price_cents'])->not->toBe(18500);
});

test('advisor cannot activate parts pricing', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), progressiveDraftPayload())
        ->assertForbidden();
});

test('matrix autosave does not erase an activated progressive method', function () {
    $this->actingAs(partsPricingAdmin());
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), progressiveDraftPayload())->assertOk();

    $matrices = collect(ShopSettings::DEFAULT_PARTS_MATRICES)->map(function (array $matrix): array {
        return [
            'key' => $matrix['key'],
            'name' => $matrix['name'],
            'is_default' => $matrix['is_default'],
            'rows' => $matrix['rows'],
        ];
    })->all();

    $this->patchJson(route('operations.settings.shop.parts-matrices.update', 'aft-parts'), [
        'default_parts_matrix_key' => 'aft-parts',
        'parts_matrices' => $matrices,
    ])->assertOk();

    expect(ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts')['pricing_method'])->toBe('progressive');
});

test('historical simulation does not mutate stored line prices', function () {
    $this->actingAs(partsPricingAdmin());

    $customer = Customer::query()->create([
        'first_name' => 'History',
        'last_name' => 'Retail',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2016,
        'make' => 'Ford',
        'model' => 'Focus',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Closed parts',
        'posted_at' => now(),
        'closed_at' => now(),
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Sold part',
        'disposition' => RepairOrderConcernDisposition::Approved,
    ]);
    $line = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Water pump',
        'quantity' => '1.00',
        'unit_price_cents' => 15000,
        'part_cost_cents' => 10000,
        'subtotal_cents' => 15000,
        'pricing_mode' => 'matrix',
        'pricing_matrix_key' => 'aft-parts',
        'matrix_applied' => true,
    ]);

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.simulate'), [
        'from' => now()->subDay()->toDateString(),
        'to' => now()->addDay()->toDateString(),
        'reprice_overrides' => true,
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ]);

    $response->assertOk()->assertJsonPath('ok', true);
    expect($line->fresh()->unit_price_cents)->toBe(15000)
        ->and($line->fresh()->subtotal_cents)->toBe(15000)
        ->and($response->json('simulated_parts_sales_cents'))->toBe(18500);
});

test('invalid progressive activation is rejected', function () {
    $this->actingAs(partsPricingAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), [
        'pricing_method' => 'progressive',
        'progressive_points' => [
            ['cost' => '10.00', 'sell' => '12.00'],
            ['cost' => '5.00', 'sell' => '20.00'],
        ],
        'gross_profit_adjustment' => '100.00',
    ])->assertStatus(422);

    expect(ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts')['pricing_method'] ?? 'matrix')->toBe('matrix');
});

test('progressive preview returns the reference selling price', function () {
    $this->actingAs(partsPricingAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.preview'), [
        'acquisition_cost' => '100.00',
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ])->assertOk()->assertJsonPath('preview.suggested_price_cents', 18500)
        ->assertJsonPath('preview.pricing_method', 'progressive')
        ->assertJsonPath('preview.gross_profit_cents', 8500);
});

test('preview chart samples come from the pricing calculator', function () {
    $this->actingAs(partsPricingAdmin());

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.preview'), [
        'acquisition_cost' => '100.00',
        'chart_range' => 'inexpensive',
        'include_active' => true,
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ])->assertOk();

    $curve = $response->json('curve');
    expect($curve)->not->toBeEmpty()
        ->and($curve[0]['cost_cents'])->toBeGreaterThanOrEqual(100)
        ->and($curve[0])->toHaveKeys(['sell_cents', 'gross_profit_cents', 'margin', 'markup']);
});

test('shop settings parts tab shows parts pricing controls', function () {
    $this->actingAs(partsPricingAdmin());

    $this->get(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'parts']))
        ->assertOk()
        ->assertSee('Parts Pricing')
        ->assertSee('Pricing Rules')
        ->assertSee('Categories')
        ->assertSee('Compare')
        ->assertSee('Review & Activate')
        ->assertSee('Pricing Method')
        ->assertSee('Balanced General Repair')
        ->assertSee('Competitive Retail')
        ->assertSee('Current Active Matrix')
        ->assertSee('margin-40')
        ->assertSee('Higher Service Overhead')
        ->assertSee('Spark Plugs')
        ->assertSee('Oil Filters')
        ->assertSee('Engines, Transmissions, and Other High-Cost Assemblies')
        ->assertSee('Compare Scenarios')
        ->assertSee('Eligible Revenue')
        ->assertSee('Verified Profit')
        ->assertSee('Parts Matrix')
        ->assertSee('Part Calculator')
        ->assertSee('Use Assigned Pricing Rule')
        ->assertSee('How Parts Pricing Works')
        ->assertSee('Completed sold work')
        ->assertSee('Posted sales')
        ->assertSee('Payment-based collected work')
        ->assertSee('Unposted Paid-Close Work')
        ->assertSee('Save Draft')
        ->assertSee('Activate Pricing')
        ->assertSee('Reset to 100%')
        ->assertSee('Keep the original gross profit.')
        ->assertSee('This percentage is neither markup nor gross margin.')
        ->assertSee('if (draft && draft.key) {
                    this.matrixKey = draft.key;
                } else if (this.strategy.defaultKey) {
                    this.matrixKey = this.strategy.defaultKey;
                }
                this.loadMatrix();', false);
});

test('parts pricing opens on the configured default group when no draft is saved', function () {
    $this->actingAs(partsPricingAdmin());

    ShopSettings::current()->update([
        'parts_matrices' => [
            [
                'key' => 'fluids',
                'name' => 'Fluids',
                'is_default' => false,
                'rows' => [
                    ['min_cost' => '0.00', 'max_cost' => null, 'markup_percentage' => '30.00', 'sort_order' => 1],
                ],
            ],
            [
                'key' => 'aft-parts',
                'name' => 'Parts',
                'is_default' => true,
                'rows' => [
                    ['min_cost' => '0.00', 'max_cost' => null, 'markup_percentage' => '50.00', 'sort_order' => 1],
                ],
            ],
            [
                'key' => 'warranty-no-markup',
                'name' => 'Warranty (No Markup)',
                'is_default' => false,
                'rows' => [
                    ['min_cost' => '0.00', 'max_cost' => null, 'markup_percentage' => '0.00', 'sort_order' => 1],
                ],
            ],
        ],
        'parts_pricing_draft' => null,
    ]);

    $matrices = ShopSettings::current()->fresh()->partsMatrices();
    expect($matrices[0]['key'])->toBe('fluids')
        ->and(ShopSettings::current()->fresh()->defaultPartsMatrix()['key'])->toBe('aft-parts');

    $html = $this->get(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'parts']))
        ->assertOk()
        ->assertSee('\u0022defaultKey\u0022:\u0022aft-parts\u0022', false)
        ->getContent();

    expect($html)->toContain('matrixKey: (draft && draft.key) ? draft.key : (((strategy || {}).defaultKey)')
        ->and($html)->not->toContain('matrixKey: (draft && draft.key) ? draft.key : (matrices[0]?.key || \'\')')
        ->and($html)->toContain('selectedGroupDraftLabel()')
        ->and($html)->toContain("return 'None';")
        ->and($html)->not->toContain('· Draft: <strong x-text="methodLabel(method)"></strong>')
        ->and($html)->not->toContain('if (matrix.key === this.matrixKey) return this.methodLabel(this.method);');
});

test('parts pricing draft labels stay empty when no draft is stored', function () {
    $this->actingAs(partsPricingAdmin());

    ShopSettings::current()->update([
        'parts_pricing_draft' => null,
    ]);

    $html = $this->get(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'parts']))
        ->assertOk()
        ->getContent();

    expect(ShopSettings::current()->fresh()->parts_pricing_draft)->toBeNull()
        ->and($html)->toContain('x-text="selectedGroupDraftLabel()"')
        ->and($html)->toContain("return 'same as active';")
        ->and($html)->not->toContain('if (matrix.key === this.matrixKey) return this.methodLabel(this.method);');
});

test('parts pricing opens on a configured default group other than parts', function () {
    $this->actingAs(partsPricingAdmin());

    $matrices = collect(ShopSettings::DEFAULT_PARTS_MATRICES)
        ->map(function (array $matrix): array {
            $matrix['is_default'] = $matrix['key'] === 'fluids';

            return $matrix;
        })
        ->all();

    ShopSettings::current()->update([
        'parts_matrices' => $matrices,
        'parts_pricing_draft' => null,
    ]);

    expect(ShopSettings::current()->fresh()->defaultPartsMatrix()['key'])->toBe('fluids');

    $this->get(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'parts']))
        ->assertOk()
        ->assertSee('\u0022defaultKey\u0022:\u0022fluids\u0022', false);
});

test('parts pricing opens on the saved draft group', function () {
    $this->actingAs(partsPricingAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.draft', 'fluids'), progressiveDraftPayload())
        ->assertOk();

    $draft = ShopSettings::current()->fresh()->parts_pricing_draft;
    expect($draft['key'] ?? null)->toBe('fluids');

    $html = $this->get(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'parts']))
        ->assertOk()
        ->assertSee('\u0022defaultKey\u0022:\u0022aft-parts\u0022', false)
        ->getContent();

    expect($html)->toContain('\u0022key\u0022:\u0022fluids\u0022')
        ->and($html)->toContain('if (draft && draft.key) {
                    this.matrixKey = draft.key;
                }');
});

test('historical simulation excludes unknown cost and preserves repairpal selling prices', function () {
    $this->actingAs(partsPricingAdmin());

    $customer = Customer::query()->create([
        'first_name' => 'Channel',
        'last_name' => 'Mix',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2017,
        'make' => 'Subaru',
        'model' => 'Impreza',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Mixed parts',
        'posted_at' => now(),
        'closed_at' => now(),
    ]);
    $retail = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Retail part',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'billing_posture' => 'customer_pay',
    ]);
    $repairPal = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'RepairPal part',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'billing_posture' => 'repairpal',
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $retail->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Unknown cost gasket',
        'quantity' => '1.00',
        'unit_price_cents' => 2500,
        'part_cost_cents' => null,
        'subtotal_cents' => 2500,
        'pricing_matrix_key' => 'aft-parts',
    ]);
    $restricted = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $repairPal->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'RepairPal pump',
        'quantity' => '1.00',
        'unit_price_cents' => 9000,
        'part_cost_cents' => 6000,
        'subtotal_cents' => 9000,
        'pricing_matrix_key' => 'aft-parts',
    ]);

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.simulate'), [
        'from' => now()->subDay()->toDateString(),
        'to' => now()->addDay()->toDateString(),
        'reprice_overrides' => true,
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ]);

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('excluded.unknown_cost.count', 1)
        ->assertJsonPath('excluded.restricted_channel.count', 1);

    expect($restricted->fresh()->unit_price_cents)->toBe(9000)
        ->and($response->json('simulated_parts_sales_cents'))->toBe(11500)
        ->and($response->json('active_comparison.simulated_parts_sales_cents'))->not->toBeNull();
});

test('target recommendation saves a draft and does not activate', function () {
    $this->actingAs(partsPricingAdmin());

    $customer = Customer::query()->create([
        'first_name' => 'Recommend',
        'last_name' => 'Retail',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2015,
        'make' => 'Honda',
        'model' => 'Fit',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'concern_summary' => 'Recommend',
        'posted_at' => now(),
        'closed_at' => now(),
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Sold part',
        'disposition' => RepairOrderConcernDisposition::Approved,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Alternator',
        'quantity' => '1.00',
        'unit_price_cents' => 15000,
        'part_cost_cents' => 10000,
        'subtotal_cents' => 15000,
        'pricing_matrix_key' => 'aft-parts',
    ]);

    $this->postJson(route('operations.settings.shop.parts-pricing.recommend'), [
        'from' => now()->subDay()->toDateString(),
        'to' => now()->addDay()->toDateString(),
        'target_margin' => '40.00',
        'scope' => 'repriceable_retail',
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ])->assertOk()->assertJsonPath('activated', false);

    expect(ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts')['pricing_method'] ?? 'matrix')->toBe('matrix')
        ->and(ShopSettings::current()->fresh()->parts_pricing_draft['gross_profit_adjustment'])->not->toBeNull();
});

test('reference point preview keeps a zero-cost row aligned with the pricing calculator', function () {
    $this->actingAs(partsPricingAdmin());

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.preview'), [
        'acquisition_cost' => '100.00',
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'gross_profit_adjustment' => '107.24',
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
        'reference_points' => [
            ['cost' => '0.00', 'sell' => '0.00'],
            ['cost' => '100.00', 'sell' => '185.00'],
        ],
    ])->assertOk();

    $previews = $response->json('point_previews');

    expect($previews)->toHaveCount(2)
        ->and($previews[0]['index'])->toBe(0)
        ->and($previews[0]['suggested_price_cents'])->toBe(0)
        ->and($previews[0]['markup_percentage'])->toBeNull()
        ->and($previews[1]['index'])->toBe(1)
        ->and($previews[1]['suggested_price_cents'])->toBe(19115)
        ->and($response->json('adjustment_example.original.suggested_price_cents'))->toBe(18500)
        ->and($response->json('adjustment_example.adjusted.suggested_price_cents'))->toBe(19115)
        ->and($response->json('adjustment_example.adjusted.gross_profit_cents'))->toBe(9115)
        ->and($response->json('adjustment_example.adjusted.margin_percentage'))->toBe('47.69');
});

test('gross profit adjustment example uses the selected curve and calculator rounding', function (string $adjustment, int $sell, int $profit, string $margin) {
    $this->actingAs(partsPricingAdmin());

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.preview'), [
        'acquisition_cost' => '100.00',
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            ...progressiveDraftPayload(),
            'gross_profit_adjustment' => $adjustment,
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ])->assertOk();

    expect($response->json('adjustment_example.acquisition_cost_cents'))->toBe(10000)
        ->and($response->json('adjustment_example.original.suggested_price_cents'))->toBe(18500)
        ->and($response->json('adjustment_example.original.gross_profit_cents'))->toBe(8500)
        ->and($response->json('adjustment_example.original.margin_percentage'))->toBe('45.95')
        ->and($response->json('adjustment_example.adjusted.suggested_price_cents'))->toBe($sell)
        ->and($response->json('adjustment_example.adjusted.gross_profit_cents'))->toBe($profit)
        ->and($response->json('adjustment_example.adjusted.margin_percentage'))->toBe($margin);
})->with([
    ['90.00', 17650, 7650, '43.34'],
    ['100.00', 18500, 8500, '45.95'],
    ['107.24', 19115, 9115, '47.69'],
    ['110.00', 19350, 9350, '48.32'],
]);

test('gross profit adjustment example follows a different selected curve', function () {
    $this->actingAs(partsPricingAdmin());
    $preset = PartsPricingPresets::find('competitive-retail');

    $response = $this->postJson(route('operations.settings.shop.parts-pricing.preview'), [
        'acquisition_cost' => '25.00',
        'matrix' => [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            'pricing_method' => 'progressive',
            'progressive_points' => $preset['points'],
            'gross_profit_adjustment' => '110.00',
            'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ],
    ])->assertOk();

    expect($response->json('adjustment_example.original.suggested_price_cents'))->toBe(15200)
        ->and($response->json('adjustment_example.adjusted.suggested_price_cents'))->toBe(15720)
        ->and($response->json('adjustment_example.adjusted.gross_profit_cents'))->toBe(5720);
});

test('saving a matrix preset draft does not change the active matrix brackets', function () {
    $this->actingAs(partsPricingAdmin());
    $activeRows = ShopSettings::current()->partsMatrixByKey('aft-parts')['rows'];
    $preset = PartsPricingPresets::find('matrix-competitive-retail');

    $this->postJson(route('operations.settings.shop.parts-pricing.draft', 'aft-parts'), [
        'pricing_method' => 'matrix',
        'rows' => $preset['rows'],
        'preset_key' => 'matrix-competitive-retail',
    ])->assertOk();

    $settings = ShopSettings::current()->fresh();

    expect($settings->partsMatrixByKey('aft-parts')['rows'])->toBe($activeRows)
        ->and($settings->parts_pricing_draft['pricing_method'])->toBe('matrix')
        ->and($settings->parts_pricing_draft['rows'][0]['markup_percentage'])->toBe('120.00');
});

test('activating a matrix draft applies the draft brackets to the selected group only', function () {
    $this->actingAs(partsPricingAdmin());
    $fluidsRows = ShopSettings::current()->partsMatrixByKey('fluids')['rows'];
    $preset = PartsPricingPresets::find('matrix-competitive-retail');

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), [
        'pricing_method' => 'matrix',
        'rows' => $preset['rows'],
    ])->assertOk();

    $settings = ShopSettings::current()->fresh();

    expect($settings->partsMatrixByKey('aft-parts')['rows'][0]['markup_percentage'])->toBe('120.00')
        ->and(collect($settings->partsMatrixByKey('fluids')['rows'])->pluck('markup_percentage')->all())
        ->toBe(collect($fluidsRows)->pluck('markup_percentage')->all())
        ->and($settings->parts_pricing_draft)->toBeNull();
});

test('activating a later method records revision history and restoring the prior method leaves stored line prices', function () {
    $this->actingAs(partsPricingAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), progressiveDraftPayload())
        ->assertOk();

    $customer = Customer::query()->create([
        'first_name' => 'Pricing',
        'last_name' => 'History',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Pricing history',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Pricing history concern',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'sort_order' => 1,
    ]);
    $priced = app(RepairOrderLinePricing::class)->attributesFor([
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'description' => 'History oil filter',
        'quantity' => '1.00',
        'part_cost' => '100.00',
        'pricing_matrix_key' => 'aft-parts',
        'pricing_matrix_explicit' => true,
    ], $repairOrder);
    $line = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'History oil filter',
        'subtotal_cents' => (int) ($priced['unit_price_cents'] ?? 0),
        ...$priced,
    ]);
    $storedSell = (int) $line->unit_price_cents;

    $preset = PartsPricingPresets::find('matrix-competitive-retail');
    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), [
        'pricing_method' => 'matrix',
        'rows' => $preset['rows'],
    ])->assertOk();

    $revisions = collect(ShopSettings::current()->fresh()->parts_pricing_revisions);
    expect($revisions->first()['pricing_method'] ?? null)->toBe('matrix')
        ->and($revisions->contains(fn (array $revision): bool => ($revision['pricing_method'] ?? null) === 'progressive'))->toBeTrue()
        ->and($line->fresh()->unit_price_cents)->toBe($storedSell);

    $this->postJson(route('operations.settings.shop.parts-pricing.activate', 'aft-parts'), progressiveDraftPayload())
        ->assertOk();

    expect(ShopSettings::current()->fresh()->partsMatrixByKey('aft-parts')['pricing_method'])->toBe('progressive')
        ->and($line->fresh()->unit_price_cents)->toBe($storedSell);
});
