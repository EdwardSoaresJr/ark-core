<?php

use Tests\Support\DisposableMySqlIntegration;

/**
 * Disposable MySQL proof for Phase 1a review confirmation atomicity.
 * Focused SQLite CI without ARK_TEST_MYSQL=1 must skip — not fail.
 */
test('create-only review confirmation is atomic against simultaneous requests and intervening source edits on disposable mysql', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/canned_jobs_phase_1a_review_mysql.php');

    $createStatuses = [(int) $result['create']['first']['status'], (int) $result['create']['second']['status']];
    $duplicateStatuses = [(int) $result['duplicate']['first']['status'], (int) $result['duplicate']['second']['status']];

    expect($result['driver'])->toBe('mysql')
        ->and($result['database'])->toStartWith('ark_test_')
        ->and($result['session_driver'])->toBe('database')
        ->and($result['session_block'])->toBeNull()
        ->and($createStatuses)->toEqualCanonicalizing([302, 403])
        ->and($result['create']['created'])->toBe(1)
        ->and($result['create']['consumed'])->toBe(1)
        ->and($duplicateStatuses)->toEqualCanonicalizing([302, 403])
        ->and($result['duplicate']['copies'])->toBe(1)
        ->and($result['intervening']['editor']['title'])->toBe('Intervening source edit')
        ->and($result['intervening']['confirm']['status'])->toBe(403)
        ->and($result['intervening']['source_title'])->toBe('Intervening source edit')
        ->and($result['intervening']['copies_of_intervening'])->toBe(0)
        ->and($result['intervening']['original_copies'])->toBe(1);
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
