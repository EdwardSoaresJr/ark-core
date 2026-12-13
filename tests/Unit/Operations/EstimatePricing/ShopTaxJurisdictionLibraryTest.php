<?php

use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;
use App\Ark\Operations\Settings\ShopSettings;

test('harvested jurisdictions preserve combined rates for tax groups', function (): void {
    $settings = new ShopSettings;
    $settings->tax_enabled = true;
    $settings->tax_label = 'Sales Tax';
    $settings->default_tax_rate = '8.200';
    $settings->taxable_labor = false;
    $settings->taxable_parts = true;
    $settings->taxable_shop_fees = false;
    $settings->tax_profiles = [[
        'key' => 'combined',
        'name' => 'Combined city',
        'is_default' => true,
        'is_active' => true,
        'taxable_labor' => false,
        'taxable_parts' => true,
        'taxable_shop_fees' => false,
        'components' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '2.900', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ['id' => 'city', 'name' => 'City', 'rate' => '5.300', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
        ],
    ]];

    $profiles = ShopTaxCatalog::profilesFromShopSettings($settings);
    $jurisdictions = ShopTaxCatalog::jurisdictionsHarvestedFromProfiles($profiles);

    expect($jurisdictions)->toHaveCount(2)
        ->and(ShopTaxCatalog::combinedRate($profiles[0]))->toBe('8.200');

    $resolved = ShopTaxCatalog::resolveGroupComponents($profiles[0], $jurisdictions);
    expect($resolved)->toHaveCount(2)
        ->and(ShopTaxCatalog::combinedRate(['components' => $resolved]))->toBe('8.200');
});

test('normalize jurisdictions drops invalid rates', function (): void {
    $normalized = ShopTaxCatalog::normalizeJurisdictions([
        ['id' => 'ok', 'name' => 'State', 'rate' => '2.9', 'jurisdiction_type' => 'state'],
        ['id' => 'bad', 'name' => 'Bad', 'rate' => 'not-a-number'],
        ['id' => 'empty', 'name' => '', 'rate' => '1'],
    ]);

    expect($normalized)->toHaveCount(1)
        ->and($normalized[0]['id'])->toBe('ok')
        ->and($normalized[0]['rate'])->toBe('2.900');
});
