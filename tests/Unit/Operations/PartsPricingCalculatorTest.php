<?php

use App\Ark\Operations\PartsPricing\PartsPricingCalculator;
use App\Ark\Operations\PartsPricing\PartsPricingPresets;
use App\Ark\Operations\Settings\ShopSettings;

function progressiveMatrix(array $overrides = []): array
{
    return [
        'key' => 'aft-parts',
        'name' => 'AFT Parts',
        'pricing_method' => 'progressive',
        'pricing_revision' => 1,
        'progressive_points' => PartsPricingPresets::find(PartsPricingPresets::LUGSNPLUGS_RECOMMENDED)['points'],
        'gross_profit_adjustment' => '100.00',
        'extrapolation' => 'final_ratio',
        'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
        ...$overrides,
    ];
}

test('reference curve hits exact reference-point selling prices', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();

    expect($calculator->suggest(100, $matrix)['suggested_price_cents'])->toBe(400)
        ->and($calculator->suggest(500, $matrix)['suggested_price_cents'])->toBe(1400)
        ->and($calculator->suggest(10000, $matrix)['suggested_price_cents'])->toBe(18500)
        ->and($calculator->suggest(500000, $matrix)['suggested_price_cents'])->toBe(680000);
});

test('progressive curve removes the matrix cliff around one hundred dollars', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();

    expect($calculator->suggest(9999, $matrix)['suggested_price_cents'])->toBe(18498)
        ->and($calculator->suggest(10000, $matrix)['suggested_price_cents'])->toBe(18500)
        ->and($calculator->suggest(10001, $matrix)['suggested_price_cents'])->toBe(18502);
});

test('progressive prices stay continuous across reference-point boundaries', function (int $costCents) {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();
    $before = $calculator->suggest($costCents - 1, $matrix)['suggested_price_cents'];
    $at = $calculator->suggest($costCents, $matrix)['suggested_price_cents'];
    $after = $calculator->suggest($costCents + 1, $matrix)['suggested_price_cents'];

    expect($at)->toBeGreaterThanOrEqual($before)
        ->and($after)->toBeGreaterThanOrEqual($at);
})->with([499, 500, 501, 2499, 2500, 2501, 19999, 20000, 20001, 49999, 50000, 50001, 99999, 100000, 100001]);

test('costs above the last reference point continue the final ratio', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();

    expect($calculator->suggest(500001, $matrix)['suggested_price_cents'])->toBe(680001)
        ->and($calculator->suggest(600000, $matrix)['suggested_price_cents'])->toBe(816000);
});

test('target gross margin prices a one hundred dollar part at forty five percent', function () {
    $calculator = app(PartsPricingCalculator::class);
    $suggestion = $calculator->suggest(10000, [
        'key' => 'aft-parts',
        'name' => 'AFT Parts',
        'pricing_method' => 'target_gross_margin',
        'target_gross_margin' => '45.00',
        'rows' => ShopSettings::DEFAULT_PARTS_MATRICES[1]['rows'],
    ]);

    expect($suggestion['suggested_price_cents'])->toBe(18182)
        ->and($suggestion['margin_percentage'])->toBe('45.00');
});

test('missing pricing method keeps the traditional matrix price', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = collect(ShopSettings::DEFAULT_PARTS_MATRICES)->firstWhere('key', 'aft-parts');
    $matrix['rows'] = collect($matrix['rows'])->map(function (array $row): array {
        $row['margin_percentage'] = null;

        return $row;
    })->all();

    expect($calculator->suggest(2000, $matrix)['suggested_price_cents'])->toBe(4400)
        ->and($calculator->suggest(2000, $matrix)['pricing_method'])->toBe('matrix');
});

test('gross profit adjustment scales profit and is applied once', function () {
    $calculator = app(PartsPricingCalculator::class);
    $baseline = $calculator->suggest(10000, progressiveMatrix())['suggested_price_cents'];
    $adjusted = $calculator->suggest(10000, progressiveMatrix(['gross_profit_adjustment' => '90.00']))['suggested_price_cents'];

    expect($baseline)->toBe(18500)
        ->and($adjusted)->toBe(17650)
        ->and($calculator->applyGrossProfitAdjustment(10000, 18500, '90.00'))->toBe(17650);
});

test('invalid progressive curves are rejected without reordering', function () {
    $calculator = app(PartsPricingCalculator::class);

    expect($calculator->validationErrors(progressiveMatrix([
        'progressive_points' => [
            ['cost' => '10.00', 'sell' => '24.00'],
            ['cost' => '5.00', 'sell' => '14.00'],
        ],
    ])))->not->toBeEmpty()
        ->and($calculator->validationErrors(progressiveMatrix([
            'progressive_points' => [
                ['cost' => '5.00', 'sell' => '14.00'],
                ['cost' => '5.00', 'sell' => '15.00'],
            ],
        ])))->not->toBeEmpty()
        ->and($calculator->validationErrors([
            'pricing_method' => 'target_gross_margin',
            'target_gross_margin' => '100',
        ]))->not->toBeEmpty();
});

test('increasing acquisition cost never lowers the progressive selling price', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();
    $previous = 0;

    foreach ([1, 2, 7, 49, 99, 250, 999, 2500, 9999, 10000, 33333, 75000, 125000, 500000, 500001, 750000] as $cost) {
        $sell = $calculator->suggest($cost, $matrix)['suggested_price_cents'];
        expect($sell)->toBeGreaterThanOrEqual($previous)
            ->and($sell)->toBeGreaterThanOrEqual($cost);
        $previous = $sell;
    }
});

test('zero acquisition cost is not auto-priced by the progressive curve', function () {
    $calculator = app(PartsPricingCalculator::class);

    expect($calculator->suggest(0, progressiveMatrix()))->toBeNull();
});

test('repeated progressive calculations are deterministic', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();
    $first = $calculator->suggest(12345, $matrix);

    expect($calculator->suggest(12345, $matrix))->toBe($first);
});

test('very small positive costs interpolate on the first progressive segment', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();

    expect($calculator->suggest(1, $matrix)['suggested_price_cents'])->toBe(4)
        ->and($calculator->suggest(50, $matrix)['suggested_price_cents'])->toBe(200)
        ->and($calculator->suggest(499, $matrix)['suggested_price_cents'])->toBeGreaterThanOrEqual($calculator->suggest(498, $matrix)['suggested_price_cents']);
});

test('progressive margins generally decrease as acquisition cost rises', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix();
    $cheap = $calculator->suggest(100, $matrix);
    $ordinary = $calculator->suggest(10000, $matrix);
    $expensive = $calculator->suggest(500000, $matrix);

    expect((float) $cheap['margin_percentage'])->toBeGreaterThan((float) $ordinary['margin_percentage'])
        ->and((float) $ordinary['margin_percentage'])->toBeGreaterThan((float) $expensive['margin_percentage'])
        ->and($expensive['gross_profit_cents'])->toBeGreaterThan($ordinary['gross_profit_cents']);
});

test('progressive validation rejects an oversized curve without walking every cent', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix([
        'progressive_points' => [
            ['cost' => '0.00', 'sell' => '0.00'],
            ['cost' => '1.00', 'sell' => '4.00'],
            ['cost' => '5000000.00', 'sell' => '6000000.00'],
        ],
    ]);

    $started = hrtime(true);
    $errors = $calculator->validationErrors($matrix);
    $elapsedMs = (hrtime(true) - $started) / 1_000_000;

    expect($errors)->not->toBeEmpty()
        ->and(implode(' ', $errors))->toContain('999999.99')
        ->and($elapsedMs)->toBeLessThan(250);
});

test('recommended progressive curve validates within a fixed sample budget', function () {
    $calculator = app(PartsPricingCalculator::class);
    $started = hrtime(true);
    $errors = $calculator->validationErrors(progressiveMatrix());
    $elapsedMs = (hrtime(true) - $started) / 1_000_000;

    expect($errors)->toBe([])
        ->and($elapsedMs)->toBeLessThan(500);
});

test('a long progressive segment validates without sampling every cent', function () {
    $calculator = app(PartsPricingCalculator::class);
    $matrix = progressiveMatrix([
        'progressive_points' => [
            ['cost' => '0.00', 'sell' => '0.00'],
            ['cost' => '1.00', 'sell' => '4.00'],
            ['cost' => '500000.00', 'sell' => '750000.00'],
        ],
    ]);

    $started = hrtime(true);
    $errors = $calculator->validationErrors($matrix);
    $elapsedMs = (hrtime(true) - $started) / 1_000_000;

    expect($errors)->toBe([])
        ->and($elapsedMs)->toBeLessThan(500)
        ->and($calculator->suggest(50000000, $matrix)['suggested_price_cents'])->toBe(75000000)
        ->and($calculator->suggest(60000000, $matrix)['suggested_price_cents'])->toBeGreaterThan(75000000);
});

test('negative acquisition cost is not priced', function () {
    $calculator = app(PartsPricingCalculator::class);

    expect($calculator->suggest(-100, progressiveMatrix()))->toBeNull();
});
