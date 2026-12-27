<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PartsPricing\PartsPricingCategoryCatalog;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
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
        'parts_pricing_draft' => null,
        'parts_category_policies' => null,
        'parts_category_pricing_draft' => null,
        'tax_enabled' => false,
        'shop_fee_enabled' => false,
    ]);
});

function partsCategoryAdmin(): User
{
    return User::factory()->create()->assignRole(ArkRole::Admin->value);
}

function categoryPolicyPayload(array $overrides = []): array
{
    $policies = PartsPricingCategoryCatalog::normalizePolicies(null);
    foreach ($policies as &$policy) {
        if (($overrides['key'] ?? null) === $policy['key']) {
            $policy = [...$policy, ...$overrides];
        }
    }

    return ['policies' => $policies];
}

test('saving a category draft does not change live prices or activate policies', function () {
    $this->actingAs(partsCategoryAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.draft'), categoryPolicyPayload([
        'key' => 'spark_plugs',
        'enabled' => true,
        'policy' => 'target_gross_margin',
        'target_gross_margin' => '30.00',
    ]))->assertOk()->assertJsonPath('committed', true);

    $settings = ShopSettings::current()->fresh();
    expect($settings->parts_category_policies)->toBeNull()
        ->and($settings->parts_category_pricing_draft['policies'][0]['key'] ?? null)->not->toBeNull()
        ->and(collect($settings->categoryPolicyDraft())->firstWhere('key', 'spark_plugs')['policy'])->toBe('target_gross_margin');
});

test('unconfigured category policies keep assigned matrix prices', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Category',
        'last_name' => 'Inherit',
        'customer_type' => 'Retail',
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
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Category inherit',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Plug',
        'disposition' => RepairOrderConcernDisposition::Recommended,
    ]);

    $preview = app(RepairOrderLinePricing::class)->previewFor([
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'description' => 'NGK Iridium Spark Plug',
        'part_cost' => '10.00',
        'pricing_mode' => 'matrix',
    ], $repairOrder->fresh(['customer', 'concerns']));

    $matrix = ShopSettings::current()->defaultPartsMatrix();
    $expected = app(\App\Ark\Operations\PartsPricing\PartsPricingCalculator::class)->suggest(1000, $matrix);

    expect($preview['matrix_suggested_price_cents'])->toBe($expected['suggested_price_cents'])
        ->and($preview['parts_pricing_provenance']['category'])->toBe('spark_plugs')
        ->and($preview['parts_pricing_provenance']['category_policy_applied'])->toBeFalse();
});

test('activated category policies price matching parts and leave other parts on the assigned matrix', function () {
    $this->actingAs(partsCategoryAdmin());
    $this->postJson(route('operations.settings.shop.parts-pricing.categories.activate'), categoryPolicyPayload([
        'key' => 'spark_plugs',
        'enabled' => true,
        'policy' => 'target_gross_margin',
        'target_gross_margin' => '50.00',
    ]))->assertOk();

    $customer = Customer::query()->create([
        'first_name' => 'Category',
        'last_name' => 'Active',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Category active',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Plug',
        'disposition' => RepairOrderConcernDisposition::Recommended,
    ]);

    $spark = app(RepairOrderLinePricing::class)->previewFor([
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'description' => 'NGK Iridium Spark Plug',
        'part_cost' => '10.00',
        'pricing_mode' => 'matrix',
    ], $repairOrder->fresh(['customer', 'concerns']));
    $other = app(RepairOrderLinePricing::class)->previewFor([
        'type' => RepairOrderLineType::Part->value,
        'repair_order_concern_id' => $concern->id,
        'description' => 'Control arm assembly',
        'part_cost' => '10.00',
        'pricing_mode' => 'matrix',
    ], $repairOrder->fresh(['customer', 'concerns']));
    $matrix = ShopSettings::current()->defaultPartsMatrix();
    $expected = app(\App\Ark\Operations\PartsPricing\PartsPricingCalculator::class)->suggest(1000, $matrix);

    expect($spark['matrix_suggested_price_cents'])->toBe(2000)
        ->and($spark['parts_pricing_provenance']['category_policy_applied'])->toBeTrue()
        ->and($other['matrix_suggested_price_cents'])->toBe($expected['suggested_price_cents']);
});

test('owners can add a custom category without a mandatory markup', function () {
    $this->actingAs(partsCategoryAdmin());
    $policies = PartsPricingCategoryCatalog::normalizePolicies(null);
    $policies[] = [
        'key' => 'shop_supplies',
        'name' => 'Shop supplies',
        'enabled' => false,
        'policy' => 'inherit',
        'custom' => true,
        'classification_keywords' => ['shop towel'],
    ];

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.draft'), [
        'policies' => $policies,
    ])->assertOk();

    expect(collect(ShopSettings::current()->fresh()->categoryPolicyDraft())->firstWhere('key', 'shop_supplies')['name'])
        ->toBe('Shop supplies');
});

test('a dedicated category progressive curve stays on the draft', function () {
    $this->actingAs(partsCategoryAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.draft'), categoryPolicyPayload([
        'key' => 'high_cost_assemblies',
        'enabled' => true,
        'policy' => 'progressive',
        'progressive_points' => [
            ['cost' => '0.00', 'sell' => '0.00'],
            ['cost' => '1000.00', 'sell' => '1450.00'],
            ['cost' => '2500.00', 'sell' => '3500.00'],
            ['cost' => '5000.00', 'sell' => '6600.00'],
        ],
        'gross_profit_adjustment' => '100.00',
    ]))->assertOk();

    $draft = collect(ShopSettings::current()->fresh()->categoryPolicyDraft())->firstWhere('key', 'high_cost_assemblies');
    expect($draft['policy'])->toBe('progressive')
        ->and($draft['progressive_points'][2]['sell'] ?? null)->toBe('3500.00')
        ->and(ShopSettings::current()->fresh()->parts_category_policies)->toBeNull();
});

test('configured category policies ignore the general progressive gross profit adjustment', function () {
    $calculator = app(\App\Ark\Operations\PartsPricing\PartsPricingCalculator::class);
    $assigned = [
        'key' => 'aft-parts',
        'name' => 'Parts',
        'pricing_method' => 'progressive',
        'progressive_points' => \App\Ark\Operations\PartsPricing\PartsPricingPresets::find('lugsnplugs-recommended')['points'],
        'gross_profit_adjustment' => '107.24',
        'extrapolation' => 'final_ratio',
    ];
    $battery = PartsPricingCategoryCatalog::calculatorMatrix([
        'key' => 'batteries',
        'name' => 'Batteries',
        'policy' => 'matrix',
        'rows' => [[
            'min_cost' => '0.00',
            'max_cost' => null,
            'markup_percentage' => '50.00',
            'sort_order' => 1,
        ]],
    ], $assigned);
    $assembly = PartsPricingCategoryCatalog::calculatorMatrix([
        'key' => 'high_cost_assemblies',
        'name' => 'Assemblies',
        'policy' => 'progressive',
        'gross_profit_adjustment' => '100.00',
        'progressive_points' => [
            ['cost' => '0.00', 'sell' => '0.00'],
            ['cost' => '1000.00', 'sell' => '1450.00'],
            ['cost' => '2500.00', 'sell' => '3500.00'],
            ['cost' => '5000.00', 'sell' => '6600.00'],
        ],
    ], $assigned);

    expect($calculator->suggest(10000, $battery)['suggested_price_cents'])->toBe(15000)
        ->and($calculator->suggest(10000, $assembly)['suggested_price_cents'])->toBe(14500)
        ->and($calculator->suggest(10000, $assigned)['suggested_price_cents'])->not->toBe(14500);
});

test('saving an archived category draft does not change live prices', function () {
    $this->actingAs(partsCategoryAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.draft'), categoryPolicyPayload([
        'key' => 'batteries',
        'archived' => true,
    ]))->assertOk()->assertJsonPath('committed', true);

    $settings = ShopSettings::current()->fresh();
    expect($settings->parts_category_policies)->toBeNull()
        ->and(collect($settings->categoryPolicyDraft())->firstWhere('key', 'batteries')['archived'])->toBeTrue();
});

test('active custom categories cannot be deleted from the draft payload', function () {
    $this->actingAs(partsCategoryAdmin());
    $policies = PartsPricingCategoryCatalog::normalizePolicies([[
        'key' => 'shop_supplies',
        'name' => 'Shop supplies',
        'enabled' => true,
        'policy' => 'matrix',
        'custom' => true,
        'markup_percentage' => '20.00',
        'classification_keywords' => ['shop towel'],
    ]]);
    ShopSettings::current()->update(['parts_category_policies' => $policies]);

    $withoutCustom = collect($policies)->reject(fn (array $policy): bool => $policy['key'] === 'shop_supplies')->values()->all();

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.draft'), [
        'policies' => $withoutCustom,
    ])->assertStatus(422);

    expect(collect(ShopSettings::current()->fresh()->categoryPolicies())->firstWhere('key', 'shop_supplies')['name'] ?? null)
        ->toBe('Shop supplies');
});

test('owners can preview classification and one part without changing prices', function () {
    $this->actingAs(partsCategoryAdmin());

    $this->postJson(route('operations.settings.shop.parts-pricing.classify'), [
        'description' => 'Group 35 AGM battery',
        'matrix_key' => 'aft-parts',
    ])->assertOk()->assertJsonPath('classification.category', 'batteries');

    $this->postJson(route('operations.settings.shop.parts-pricing.part-preview'), [
        'acquisition_cost' => '100.00',
        'matrix_key' => 'aft-parts',
        'category_key' => 'batteries',
    ])->assertOk()->assertJsonPath('ok', true);

    expect(ShopSettings::current()->fresh()->parts_category_policies)->toBeNull();
});

test('advisor cannot activate category pricing', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    $this->postJson(route('operations.settings.shop.parts-pricing.categories.activate'), categoryPolicyPayload())
        ->assertForbidden();
});
