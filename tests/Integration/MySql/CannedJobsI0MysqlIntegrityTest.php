<?php

use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use Tests\Support\DisposableMySqlIntegration;

test('i0 financial integrity helpers behave correctly on disposable mysql', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/canned_jobs_i0_mysql_integrity.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['zero_sell_without_flag'])->toBe(SellingPriceBasis::Unresolved->value)
        ->and($result['zero_sell_intentional'])->toBe(SellingPriceBasis::IntentionalZero->value)
        ->and($result['allocation'])->toBe([2.17, 1.08])
        ->and($result['margin_value'])->toBe('Incomplete')
        ->and($result['margin_badge'])->toBe('Incomplete cost')
        ->and($result['database'])->toStartWith('ark_test_i0_');
});
