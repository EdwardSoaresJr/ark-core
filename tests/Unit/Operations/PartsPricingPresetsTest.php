<?php

use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingPresets;

test('balanced general repair preserves the existing recommended progressive curve', function () {
    $balanced = PartsPricingPresets::find(PartsPricingPresets::BALANCED_GENERAL_REPAIR);
    $legacy = PartsPricingPresets::find(PartsPricingPresets::LUGSNPLUGS_RECOMMENDED);

    expect($balanced['points'])->toBe(PartsPricingPresets::balancedPoints())
        ->and($legacy['points'])->toBe($balanced['points'])
        ->and($balanced['name'])->toBe('Balanced General Repair');
});

test('progressive retail presets are valid and not scaled copies of one curve', function () {
    $calculator = app(PartsPricingCalculator::class);
    $keys = ['competitive-retail', 'balanced-general-repair', 'higher-service-overhead', 'high-cost-assemblies'];
    $sellAtHundred = [];

    foreach ($keys as $key) {
        $preset = PartsPricingPresets::find($key);
        $matrix = [
            'key' => 'preset',
            'name' => $preset['name'],
            'pricing_method' => 'progressive',
            'progressive_points' => $preset['points'],
            'gross_profit_adjustment' => '100.00',
            'extrapolation' => 'final_ratio',
            'rows' => [],
        ];

        expect($calculator->validationErrors($matrix))->toBe([]);
        $sellAtHundred[$key] = $calculator->suggest(10000, $matrix)['suggested_price_cents'];
    }

    expect($sellAtHundred['competitive-retail'])->toBeLessThan($sellAtHundred['balanced-general-repair'])
        ->and($sellAtHundred['higher-service-overhead'])->toBeGreaterThan($sellAtHundred['balanced-general-repair'])
        ->and($sellAtHundred['high-cost-assemblies'])->not->toBe($sellAtHundred['balanced-general-repair']);

    $competitiveRatio = $sellAtHundred['competitive-retail'] / $sellAtHundred['balanced-general-repair'];
    $overheadRatio = $sellAtHundred['higher-service-overhead'] / $sellAtHundred['balanced-general-repair'];
    $assembly = PartsPricingPresets::find('high-cost-assemblies');
    $balanced = PartsPricingPresets::find('balanced-general-repair');
    $assemblyMatrix = [
        'pricing_method' => 'progressive',
        'progressive_points' => $assembly['points'],
        'gross_profit_adjustment' => '100.00',
        'rows' => [],
    ];
    $balancedMatrix = [
        'pricing_method' => 'progressive',
        'progressive_points' => $balanced['points'],
        'gross_profit_adjustment' => '100.00',
        'rows' => [],
    ];
    $assemblyHigh = $calculator->suggest(500000, $assemblyMatrix)['suggested_price_cents'];
    $balancedHigh = $calculator->suggest(500000, $balancedMatrix)['suggested_price_cents'];

    expect($assemblyHigh / $balancedHigh)->not->toEqual($competitiveRatio)
        ->and($overheadRatio)->toBeGreaterThan(1);
});

test('matrix margin and category presets stay in the shared catalog', function () {
    $catalog = PartsPricingPresets::catalog([
        'name' => 'Parts',
        'rows' => [
            ['min_cost' => '0.00', 'max_cost' => null, 'markup_percentage' => '50.00', 'sort_order' => 1],
        ],
    ]);
    $keys = collect($catalog)->pluck('key');

    expect($keys)->toContain(
        'matrix-competitive-retail',
        'matrix-balanced-general-repair',
        'matrix-higher-service-overhead',
        'matrix-high-cost-assemblies',
        'active-matrix',
        'margin-35',
        'margin-40',
        'margin-45',
        'margin-50',
        'batteries-50',
        'batteries-65',
        'spark-plugs-70',
        'filters-65',
        'fluids-assigned-matrix',
        'hardware-120',
        'assemblies-declining-curve',
        'no-markup',
        'preserve-historical',
    );

    $active = collect($catalog)->firstWhere('key', 'active-matrix');
    $margin = PartsPricingPresets::find('margin-40');
    $battery = PartsPricingPresets::find('batteries-50');

    expect($active['rows'][0]['markup_percentage'])->toBe('50.00')
        ->and($margin['description'])->toContain('line-level')
        ->and($margin['description'])->toContain('blended historical')
        ->and($battery['markup_percentage'])->toBe('50.00')
        ->and(PartsPricingPresets::find('filters-40')['category_keys'])->toContain('oil_filters', 'air_filters', 'cabin_filters');
});
