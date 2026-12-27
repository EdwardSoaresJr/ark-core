<?php

use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCommodityClassifier;

test('fluids matrix key beats description heuristics', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify('fluids', 'spark plug'))
        ->toMatchArray(['category' => 'fluids', 'confidence' => 'matrix']);
});

test('filters matrix key stays an assigned filter category and does not become a fluids overlay', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify('filters', 'Oil Filter'))
        ->toMatchArray(['category' => 'oil_filters', 'confidence' => 'matrix'])
        ->and($classifier->classify('filters', 'Motor Oil 5W-30'))
        ->toMatchArray(['category' => 'unclassified', 'confidence' => 'matrix']);
});

test('high confidence commodity patterns classify spark plugs batteries and wipers', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'NGK Iridium Spark Plug'))->toMatchArray([
        'category' => 'spark_plugs',
        'confidence' => 'high',
    ])->and($classifier->classify(null, 'Group 35 AGM Battery'))->toMatchArray([
        'category' => 'batteries',
        'confidence' => 'high',
    ])->and($classifier->classify(null, 'Windshield Wiper Blade 22"'))->toMatchArray([
        'category' => 'wiper_blades',
        'confidence' => 'high',
    ]);
});

test('filters fluids brakes and high-cost assemblies stay distinct', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Oil Filter'))->toMatchArray(['category' => 'oil_filters', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Engine Air Filter'))->toMatchArray(['category' => 'air_filters', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Cabin Air Filter'))->toMatchArray(['category' => 'cabin_filters', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Front Brake Pads'))->toMatchArray(['category' => 'brake_pads', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Rear Brake Rotors'))->toMatchArray(['category' => 'brake_rotors', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Full Synthetic Mobil1 Motor Oil 5W-30'))->toMatchArray(['category' => 'fluids', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'HV Battery'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Hybrid Battery'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Remanufactured Transmission'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Engine'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Transmission'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Transmission - Used'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Used Transmission, 104k miles'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'JDM ENGINE'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high'])
        ->and($classifier->classify(null, 'Mechatronic Unit'))->toMatchArray(['category' => 'high_cost_assemblies', 'confidence' => 'high']);
});

test('unmatched descriptions stay unclassified instead of fabricating a category', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Control arm assembly'))->toMatchArray([
        'category' => 'unclassified',
        'confidence' => 'none',
    ]);
});

test('ambiguous commodity lookalikes stay unclassified and do not become automatic overlays', function (string $description) {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, $description))->toMatchArray([
        'category' => 'unclassified',
        'confidence' => 'none',
    ]);
})->with([
    'Turbocharger Oil Return Line',
    'Turbocharger Oil Feed Line',
    'Upgraded Aluminum Engine Oil Filter Housing With Oil Cooler and Filter',
    'Ignition Coil',
    'Spark Plug Coils',
    'Spark Plug Wire Set',
    'ACDelco Gold Spark Plug Wire Set',
    'Oil Line',
    'Engine Oil Cooler',
    'Oil Filter Housing Gasket',
    'Transmission Mount',
    'Engine Mount',
    'Spark Plug Tube Seals',
    'Engine Coolant Housing',
    'Transmission Filter',
]);

test('reliable fluid and spark plug descriptions still classify', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Full Synthetic Mobil1 Motor Oil 5W-30'))->toMatchArray([
        'category' => 'fluids',
        'confidence' => 'high',
    ])->and($classifier->classify(null, 'NGK Iridium Spark Plug'))->toMatchArray([
        'category' => 'spark_plugs',
        'confidence' => 'high',
    ]);
});

test('structured supplier metadata beats a conflicting description heuristic', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Shop supply', [
        'parts_cart_snapshot' => ['category' => 'spark plugs'],
    ]))->toMatchArray([
        'category' => 'spark_plugs',
        'confidence' => 'structured',
    ]);
});

test('bare structured oil metadata does not classify an oil filter as a fluid', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Oil Filter', [
        'parts_cart_snapshot' => ['category' => 'oil'],
        'part_classification' => 'oem',
    ]))->toMatchArray([
        'category' => 'oil_filters',
        'confidence' => 'high',
    ]);
});

test('reliable structured motor oil metadata classifies as fluids', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Shop supply', [
        'parts_cart_snapshot' => ['part_type' => 'motor oil'],
    ]))->toMatchArray([
        'category' => 'fluids',
        'confidence' => 'structured',
    ]);
});

test('structured battery metadata keeps high-voltage packs off starting batteries', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'HV Battery', [
        'parts_cart_snapshot' => ['category' => 'battery'],
    ]))->toMatchArray([
        'category' => 'high_cost_assemblies',
        'confidence' => 'structured',
    ]);
});

test('part classification is not treated as a commodity category', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Control arm assembly', [
        'part_classification' => 'fluids',
    ]))->toMatchArray([
        'category' => 'unclassified',
        'confidence' => 'none',
    ]);
});

test('archived categories fall back instead of matching', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Group 35 battery', [], [[
        'key' => 'batteries',
        'archived' => true,
    ]]))->toMatchArray([
        'category' => 'unclassified',
        'confidence' => 'none',
    ]);
});

test('custom category keywords classify only after built-in categories miss', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Shop towel pack', [], [[
        'key' => 'shop_supplies',
        'custom' => true,
        'classification_keywords' => ['shop towel'],
    ]]))->toMatchArray([
        'category' => 'shop_supplies',
        'confidence' => 'high',
    ]);
});

test('flat markup matrices use existing parts matrix method without new architecture', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-batteries', 'Batteries', '25.00');

    expect($matrix['pricing_method'])->toBe('matrix')
        ->and($calculator->suggest(10000, $matrix)['suggested_price_cents'])->toBe(12500)
        ->and($calculator->suggest(10000, $matrix)['markup_percentage'])->toBe('25.00');
});

test('twenty percent markup is not forty five percent gross margin', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-spark', 'Spark', '20.00');
    $suggestion = $calculator->suggest(10000, $matrix);

    expect($suggestion['suggested_price_cents'])->toBe(12000)
        ->and($suggestion['markup_percentage'])->toBe('20.00')
        ->and($suggestion['margin_percentage'])->not->toBe('20.00');
});
