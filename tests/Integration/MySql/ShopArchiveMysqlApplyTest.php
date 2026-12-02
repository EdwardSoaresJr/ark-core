<?php

use Tests\Support\DisposableMySqlIntegration;

/**
 * Disposable MySQL strict-mode apply for portable archive timestamps and AUTO_INCREMENT reconcile.
 */
test('shop archive apply on mysql strict mode normalizes timestamps and reconciles sequences', function (): void {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/shop_archive_mysql_apply.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['normalizer_errors'])->toBe([])
        ->and($result['stage'])->toBe('apply_committed')
        ->and($result['sequence_auto_increment'])->toBeGreaterThanOrEqual(2);
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');