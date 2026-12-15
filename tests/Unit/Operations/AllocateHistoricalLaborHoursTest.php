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

test('all-zero weights return empty allocation', function () {
    expect(app(AllocateHistoricalLaborHours::class)->proportionally([0.0, 0.0], 3.25))->toBe([]);
});

test('zero-hour line among positives receives zero share', function () {
    $allocated = app(AllocateHistoricalLaborHours::class)->proportionally([1.0, 0.0, 1.0], 2.0);

    expect($allocated)->toBe([1.0, 0.0, 1.0])
        ->and(round(array_sum($allocated), 2))->toBe(2.0);
});

test('unequal weights and fractional median reconcile exactly', function () {
    $allocated = app(AllocateHistoricalLaborHours::class)->proportionally([2.0, 1.0, 1.0], 1.01);

    expect(round(array_sum($allocated), 2))->toBe(1.01)
        ->and(min($allocated))->toBeGreaterThanOrEqual(0.0);
});

test('large allocation remains exact to the hundredth', function () {
    $allocated = app(AllocateHistoricalLaborHours::class)->proportionally([1.0, 0.5], 99.99);

    expect(round(array_sum($allocated), 2))->toBe(99.99);
});

test('allocation is deterministic across repeated executions', function () {
    $allocator = app(AllocateHistoricalLaborHours::class);

    expect($allocator->proportionally([1.0, 0.5], 3.25))
        ->toBe($allocator->proportionally([1.0, 0.5], 3.25));
});
