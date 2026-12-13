<?php

use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));

    ShopSettings::current()->update([
        'tax_enabled' => true,
        'tax_label' => 'Sales Tax',
        'default_tax_rate' => '0.000',
        'taxable_labor' => false,
        'taxable_parts' => true,
        'taxable_shop_fees' => false,
        'tax_profiles' => null,
        'tax_jurisdictions' => null,
    ]);
});

test('admin can create and update a tax jurisdiction', function (): void {
    $this->post(route('operations.settings.shop.tax.jurisdictions.store'), [
        'name' => 'State sales tax',
        'rate' => '2.9',
        'jurisdiction_type' => 'state',
        'reporting_code' => 'ST',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $settings = ShopSettings::current()->fresh();
    $jurisdictions = ShopTaxCatalog::jurisdictionsFromShopSettings($settings);
    expect($jurisdictions)->toHaveCount(1)
        ->and($jurisdictions[0]['name'])->toBe('State sales tax')
        ->and($jurisdictions[0]['rate'])->toBe('2.900')
        ->and($jurisdictions[0]['reporting_code'])->toBe('ST');

    $jurisdictionId = $jurisdictions[0]['id'];

    $this->patch(route('operations.settings.shop.tax.jurisdictions.update', $jurisdictionId), [
        'name' => 'State',
        'rate' => '3.0',
        'jurisdiction_type' => 'state',
        'reporting_code' => 'ST-01',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $updated = ShopTaxCatalog::jurisdictionsFromShopSettings(ShopSettings::current()->fresh());
    expect($updated[0]['name'])->toBe('State')
        ->and($updated[0]['rate'])->toBe('3.000')
        ->and($updated[0]['reporting_code'])->toBe('ST-01');
});

test('admin can deactivate a referenced jurisdiction', function (): void {
    ShopSettings::current()->update([
        'tax_jurisdictions' => [
            ['id' => 'j-state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true],
        ],
        'tax_profiles' => [[
            'key' => 'default-group',
            'name' => 'Default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [[
                'id' => 'comp-1',
                'jurisdiction_id' => 'j-state',
                'name' => 'State',
                'rate' => '4.000',
                'jurisdiction_type' => 'state',
                'is_active' => true,
                'sort_order' => 1,
            ]],
        ]],
    ]);

    $this->patch(route('operations.settings.shop.tax.jurisdictions.active', 'j-state'), [
        'is_active' => '0',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $jurisdiction = collect(ShopTaxCatalog::jurisdictionsFromShopSettings(ShopSettings::current()->fresh()))
        ->firstWhere('id', 'j-state');

    expect($jurisdiction)->not->toBeNull()
        ->and($jurisdiction['is_active'])->toBeFalse();
});

test('tax group save links components to jurisdiction library', function (): void {
    ShopSettings::current()->update([
        'tax_jurisdictions' => [
            ['id' => 'j-city', 'name' => 'City', 'rate' => '3.500', 'jurisdiction_type' => 'city', 'is_active' => true],
            ['id' => 'j-state', 'name' => 'State', 'rate' => '2.500', 'jurisdiction_type' => 'state', 'is_active' => true],
        ],
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Combined',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [[
                'id' => 'legacy-combined',
                'name' => 'Combined',
                'rate' => '6.000',
                'jurisdiction_type' => 'other',
                'is_active' => true,
                'sort_order' => 1,
            ]],
        ]],
    ]);

    $this->patch(route('operations.settings.shop.tax.update'), [
        'tax_enabled' => '1',
        'tax_document_presentation' => 'combined',
        'tax_jurisdictions' => [
            ['id' => 'j-city', 'name' => 'City', 'rate' => '3.500', 'jurisdiction_type' => 'city', 'is_active' => '1'],
            ['id' => 'j-state', 'name' => 'State', 'rate' => '2.500', 'jurisdiction_type' => 'state', 'is_active' => '1'],
        ],
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'City + State',
            'is_default' => '1',
            'is_active' => '1',
            'taxable_labor' => '0',
            'taxable_parts' => '1',
            'taxable_shop_fees' => '0',
            'components' => [
                [
                    'id' => 'comp-state',
                    'jurisdiction_id' => 'j-state',
                    'name' => 'State',
                    'rate' => '2.500',
                    'jurisdiction_type' => 'state',
                    'is_active' => '1',
                ],
                [
                    'id' => 'comp-city',
                    'jurisdiction_id' => 'j-city',
                    'name' => 'City',
                    'rate' => '3.500',
                    'jurisdiction_type' => 'city',
                    'is_active' => '1',
                ],
            ],
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $settings = ShopSettings::current()->fresh();
    $profile = $settings->taxProfiles()[0];

    expect($profile['name'])->toBe('City + State')
        ->and(ShopTaxCatalog::combinedRate($profile))->toBe('6.000')
        ->and($profile['components'][0]['jurisdiction_id'])->toBe('j-state')
        ->and($profile['components'][0]['rate'])->toBe('2.500')
        ->and($settings->tax_label)->toBe('City + State')
        ->and((string) $settings->default_tax_rate)->toBe('6.000');
});

test('destroy rejects jurisdictions referenced on active tax groups', function (): void {
    ShopSettings::current()->update([
        'tax_jurisdictions' => [
            ['id' => 'j-used', 'name' => 'Used', 'rate' => '5.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'j-free', 'name' => 'Unused', 'rate' => '1.000', 'jurisdiction_type' => 'other', 'is_active' => true],
        ],
        'tax_profiles' => [[
            'key' => 'g1',
            'name' => 'Group',
            'is_default' => true,
            'is_active' => true,
            'taxable_parts' => true,
            'taxable_labor' => false,
            'taxable_shop_fees' => false,
            'components' => [[
                'id' => 'c1',
                'jurisdiction_id' => 'j-used',
                'name' => 'Used',
                'rate' => '5.000',
                'jurisdiction_type' => 'state',
                'is_active' => true,
                'sort_order' => 1,
            ]],
        ]],
    ]);

    $this->from(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'tax']))
        ->delete(route('operations.settings.shop.tax.jurisdictions.destroy', 'j-used'))
        ->assertRedirect()
        ->assertSessionHasErrors('tax_jurisdictions');

    $this->delete(route('operations.settings.shop.tax.jurisdictions.destroy', 'j-free'))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(ShopTaxCatalog::jurisdictionsFromShopSettings(ShopSettings::current()->fresh()))
        ->toHaveCount(1)
        ->and(ShopTaxCatalog::jurisdictionsFromShopSettings(ShopSettings::current()->fresh())[0]['id'])
        ->toBe('j-used');
});

test('destroy rejects jurisdictions referenced on repair orders and financial treatment', function (): void {
    ShopSettings::current()->update([
        'tax_jurisdictions' => [
            ['id' => 'j-ro', 'name' => 'RO stamp', 'rate' => '7.000', 'jurisdiction_type' => 'state', 'is_active' => true],
        ],
    ]);

    $customer = App\Ark\Operations\Customers\Customer::query()->create([
        'first_name' => 'Jurisdiction',
        'last_name' => 'Crud',
        'phone' => '555-0911',
        'customer_type' => 'Retail',
    ]);
    $vehicle = App\Ark\Operations\Vehicles\Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);

    RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Stamped',
        'tax_profile' => [
            'label' => 'Stamp',
            'rate' => '7.000',
            'components' => [[
                'id' => 'j-ro',
                'jurisdiction_id' => 'j-ro',
                'name' => 'RO stamp',
                'rate' => '7.000',
                'is_active' => true,
            ]],
        ],
    ]);

    $this->delete(route('operations.settings.shop.tax.jurisdictions.destroy', 'j-ro'))
        ->assertRedirect()
        ->assertSessionHasErrors('tax_jurisdictions');

    $concern = App\Ark\Operations\RepairOrders\RepairOrderConcern::query()->create([
        'repair_order_id' => RepairOrder::query()->first()->id,
        'scope_entry_kind' => 'customer_requested',
        'summary' => 'Concern',
        'observed_summary' => 'Concern',
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_CUSTOM,
            customComponents: [[
                'id' => 'j-ro',
                'jurisdiction_id' => 'j-ro',
                'name' => 'RO stamp',
                'rate' => '7.000',
                'is_active' => true,
            ]],
        ))->toStoredOverrides(),
    ]);

    expect($concern)->not->toBeNull();

    RepairOrderLine::query()->create([
        'repair_order_id' => RepairOrder::query()->first()->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Part',
        'quantity' => 1,
        'unit_price_cents' => 1000,
        'financial_treatment' => [
            'last_resolved' => [[
                'id' => 'j-ro',
                'jurisdiction_id' => 'j-ro',
                'name' => 'Line',
                'rate' => '7.000',
            ]],
        ],
    ]);

    $this->delete(route('operations.settings.shop.tax.jurisdictions.destroy', 'j-ro'))
        ->assertRedirect()
        ->assertSessionHasErrors('tax_jurisdictions');
});

test('legacy single-rate tax save still projects default tax columns', function (): void {
    ShopSettings::current()->update([
        'tax_profiles' => null,
        'tax_jurisdictions' => [
            ['id' => 'j-legacy', 'name' => 'Legacy', 'rate' => '8.000', 'jurisdiction_type' => 'other', 'is_active' => true],
        ],
    ]);

    $this->patch(route('operations.settings.shop.tax.update'), [
        'tax_enabled' => '1',
        'tax_label' => 'Legacy Tax',
        'default_tax_rate' => '8.125',
        'taxable_labor' => '0',
        'taxable_parts' => '1',
        'taxable_shop_fees' => '0',
        'tax_document_presentation' => 'combined',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $settings = ShopSettings::current()->fresh();
    expect($settings->tax_label)->toBe('Legacy Tax')
        ->and((string) $settings->default_tax_rate)->toStartWith('8.125')
        ->and($settings->taxable_parts)->toBeTrue();
});