<?php

use Tests\Support\DisposableMySqlIntegration;

test('phase 1b category uniqueness archive races and bulk assignment hold on disposable mysql', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/canned_jobs_phase_1b_category_mysql.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['database'])->toStartWith('ark_test_')
        ->and($result['unique']['created'])->toBe(1)
        ->and($result['unique']['rejected'])->toBe(1)
        ->and($result['archive_race']['new_assignment_on_archived'])->toBe(0)
        ->and($result['bulk']['assigned'])->toBe(2)
        ->and($result['bulk']['stale_partial'])->toBe(0)
        ->and($result['key_race']['safe'])->toBeTrue()
        ->and($result['position_race']['safe'])->toBeTrue()
        ->and($result['reorder_assign']['safe'])->toBeTrue()
        ->and($result['reorder_archive']['safe'])->toBeTrue()
        ->and($result['competing_reorder']['safe'])->toBeTrue();
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
