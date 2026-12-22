<?php

use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCommodityClassifier;

test('fluids matrix key beats description heuristics', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify('fluids', 'spark plug'))
        ->toMatchArray(['category' => 'fluids', 'confidence' => 'matrix']);
});

test('filters matrix key stays an assigned category and does not become a fluids overlay', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify('filters', 'Oil Filter'))
        ->toMatchArray(['category' => 'unclassified', 'confidence' => 'matrix'])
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
    'Oil Filter',
    'Engine Oil Filter',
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
    'HV Battery',
    'Hybrid Battery',
    'High Voltage Battery Pack',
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
        'category' => 'unclassified',
        'confidence' => 'none',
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

test('part classification is not treated as a commodity category', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify(null, 'Control arm assembly', [
        'part_classification' => 'fluids',
    ]))->toMatchArray([
        'category' => 'unclassified',
        'confidence' => 'none',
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
