<?php

use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use Tests\Support\DisposableMySqlIntegration;

/**
 * Disposable MySQL integrity for I0 helpers (ARK_TEST_MYSQL=1 + loopback ark_test_* credentials).
 * Focused SQLite CI without that env must skip — not fail — matching sibling Integration/MySql tests.
 * The DisposableMySqlIntegration guard remains fail-closed if this test is forced without opt-in.
 */
test('i0 financial integrity helpers behave correctly on disposable mysql', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/canned_jobs_i0_mysql_integrity.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['zero_sell_without_flag'])->toBe(SellingPriceBasis::Unresolved->value)
        ->and($result['zero_sell_intentional'])->toBe(SellingPriceBasis::IntentionalZero->value)
        ->and($result['allocation'])->toBe([2.17, 1.08])
        ->and($result['margin_value'])->toBe('Incomplete')
        ->and($result['margin_badge'])->toBe('Incomplete cost')
        ->and($result['database'])->toStartWith('ark_test_i0_');
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
