<?php

use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingCommodityClassifier;

test('fluids matrix key beats description heuristics', function () {
    $classifier = new PartsPricingCommodityClassifier;

    expect($classifier->classify('fluids', 'spark plug'))
        ->toMatchArray(['category' => 'fluids', 'confidence' => 'matrix']);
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
