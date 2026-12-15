<?php

use App\Ark\Operations\WorkTemplates\AllocateHistoricalLaborHours;

test('proportional allocation matches discovery example 1.00 + 0.50 at 3.25', function () {
    $allocated = app(AllocateHistoricalLaborHours::class)->proportionally([1.0, 0.5], 3.25);

    expect($allocated)->toBe([2.17, 1.08])
        ->and(round(array_sum($allocated), 2))->toBe(3.25);
});

test('proportional allocation keeps nonnegative exact total for three equal weights', function () {
    $allocated = app(AllocateHistoricalLaborHours::class)->proportionally([1.0, 1.0, 1.0], 1.0);

    expect(round(array_sum($allocated), 2))->toBe(1.0)
        ->and(min($allocated))->toBeGreaterThanOrEqual(0.0);
});

test('single labor line receives the full prepared total', function () {
    expect(app(AllocateHistoricalLaborHours::class)->proportionally([1.5], 3.2))->toBe([3.2]);
});
