<?php

use Tests\Support\DisposableMySqlIntegration;

test('phase 1c apply stays consistent under disposable mysql competing transactions', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/canned_jobs_phase_1c_mysql.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['database'])->toStartWith('ark_test_')
        ->and($result['isolation_default'])->toBe('REPEATABLE-READ');

    foreach (['catalog_edit', 'line_edit', 'retirement', 'category_rename', 'category_archive', 'category_reassign', 'line_insert', 'line_delete'] as $case) {
        expect($result[$case]['apply_waited'])->toBeTrue()
            ->and($result[$case]['apply']['status'])->toBe(422)
            ->and($result[$case]['work_groups'])->toBe(0)
            ->and($result[$case]['lines'])->toBe(0);
    }

    expect($result['fresh_locked_apply']['status'])->toBe(302)
        ->and($result['fresh_locked_apply']['written_hours'])->toBe('2.75')
        ->and($result['fresh_locked_apply']['isolation_after'])->toBe('REPEATABLE-READ')
        ->and($result['same_key']['work_groups'])->toBe(1)
        ->and($result['same_key']['retry']['status'])->toBe(302)
        ->and($result['same_key']['work_groups_after_retry'])->toBe(1)
        ->and($result['different_keys']['work_groups'])->toBe(1)
        ->and($result['different_keys']['unconfirmed_retry']['status'])->toBe(422)
        ->and($result['different_keys']['unconfirmed_retry']['errors'])->toContain('confirm_duplicate')
        ->and($result['different_keys']['work_groups_after_unconfirmed_retry'])->toBe(1)
        ->and($result['intentional_duplicate']['work_groups'])->toBe(1)
        ->and($result['intentional_duplicate']['confirmed_retry']['status'])->toBe(302)
        ->and($result['intentional_duplicate']['work_groups_after_confirmed_retry'])->toBe(2)
        ->and($result['repair_order_conflict']['apply']['status'])->toBe(409)
        ->and($result['repair_order_conflict']['work_groups'])->toBe(0)
        ->and($result['forced_failure']['work_groups_after_failure'])->toBe(0)
        ->and($result['forced_failure']['lines_after_failure'])->toBe(0)
        ->and($result['forced_failure']['retry']['status'])->toBe(302)
        ->and($result['forced_failure']['work_groups_after_retry'])->toBe(1)
        ->and($result['tenant']['other_title'])->toBe('Other shop job')
        ->and($result['tenant']['other_category'])->toBe('Other shop category')
        ->and($result['tenant']['other_concern'])->toBe('Other shop concern')
        ->and($result['tenant']['local_title_for_id_1'])->not->toBe('Other shop job')
        ->and($result['tenant']['local_search_saw_other_shop'])->toBeFalse()
        ->and($result['tenant']['preview_saw_other_shop'])->toBeFalse()
        ->and($result['tenant']['recall_saw_other_shop'])->toBeFalse()
        ->and($result['tenant']['duplicate_saw_other_shop'])->toBeFalse()
        ->and($result['tenant']['payload_mentions_other_shop'])->toBeFalse()
        ->and($result['tenant']['foreign_fingerprint_status'])->toBe(422)
        ->and($result['tenant']['other_work_groups'])->toBe(1);

    foreach ($result['unordered_catalog_vs_apply'] as $race) {
        $deadlock = ($race['holder']['sqlstate'] ?? null) === '40001' || ($race['apply']['sqlstate'] ?? null) === '40001';
        expect($race['apply_waited'])->toBeTrue()
            ->and($race['work_groups'])->toBe(0)
            ->and($race['quantity'])->toBe('3.00')
            ->and($deadlock || $race['apply']['status'] === 422)->toBeTrue();
    }
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
