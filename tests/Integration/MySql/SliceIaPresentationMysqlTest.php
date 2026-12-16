<?php

use Tests\Support\DisposableMySqlIntegration;

test('slice i-a presentation concurrency helpers behave on disposable mysql', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/slice_ia_mysql_concurrency.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['idempotent'])->toBeTrue()
        ->and($result['revision_count_after_idempotent'])->toBe(1)
        ->and($result['concurrent_present_fingerprints_equal'])->toBeTrue()
        ->and($result['current_revision_count'])->toBe(1)
        ->and($result['mixed_snapshot'])->toBeFalse()
        ->and($result['token_revoked'])->toBeTrue()
        ->and($result['revoked_still_authorized_after_revoke'])->toBeFalse()
        ->and($result['database'])->toStartWith('ark_test_');
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
