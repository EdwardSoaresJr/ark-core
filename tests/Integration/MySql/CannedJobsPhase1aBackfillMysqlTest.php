<?php

use Tests\Support\DisposableMySqlIntegration;

/**
 * Disposable MySQL proof for Phase 1a authorization backfill atomicity.
 * Focused SQLite CI without ARK_TEST_MYSQL=1 must skip — not fail.
 */
test('canned job authorization backfill is atomic serialized and retry safe on disposable mysql', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/canned_jobs_phase_1a_backfill_mysql.php');

    $ran = [(bool) $result['concurrency']['first']['ran'], (bool) $result['concurrency']['second']['ran']];
    $complete = [(bool) $result['concurrency']['first']['already_complete'], (bool) $result['concurrency']['second']['already_complete']];

    expect($result['driver'])->toBe('mysql')
        ->and($result['database'])->toStartWith('ark_test_')
        ->and($result['failure']['threw'])->toBeTrue()
        ->and($result['failure']['marker'])->toBeFalse()
        ->and($result['failure']['claim'])->toBeFalse()
        ->and($result['failure']['direct_create'])->toBeFalse()
        ->and($result['failure']['can_create'])->toBeFalse()
        ->and($result['retry']['ran'])->toBeTrue()
        ->and($result['idempotent']['already_complete'])->toBeTrue()
        ->and($result['after_revoke']['already_complete'])->toBeTrue()
        ->and($result['revoked_create'])->toBeFalse()
        ->and($result['deny_skipped'])->toBeTrue()
        ->and($result['denied_role_has_manage'])->toBeFalse()
        ->and($result['denied_admin_manage'])->toBeFalse()
        ->and($result['plain_advisor_manage'])->toBeFalse()
        ->and($ran)->toEqualCanonicalizing([true, false])
        ->and($complete)->toEqualCanonicalizing([false, true])
        ->and($result['concurrency']['marker_count'])->toBe(1)
        ->and($result['concurrency']['claim'])->toBeFalse()
        ->and($result['concurrency']['race_author_create'])->toBeTrue()
        ->and($result['concurrency']['race_author_manage'])->toBeTrue()
        ->and($result['concurrency']['race_author_pricing'])->toBeTrue();
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
