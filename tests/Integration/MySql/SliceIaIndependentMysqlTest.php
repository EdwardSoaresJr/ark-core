<?php

use Tests\Support\DisposableMySqlIntegration;

test('slice i-a authorization concurrency uses disposable mysql locks and independent processes', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/slice_ia_mysql_acceptance.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['database'])->toStartWith('ark_test_')
        ->and($result['observed_lock_wait_ms'])->toBeGreaterThan(500)
        ->and($result['price_approval_count'])->toBeLessThanOrEqual(1)
        ->and($result['dup_approval_count'])->toBe(1)
        ->and($result['replay_same']['replay'] ?? false)->toBeTrue()
        ->and($result['replay_changed_selection']['replay'] ?? false)->toBeFalse()
        ->and($result['replay_after_supersession']['authorized'] ?? true)->toBeFalse()
        ->and($result['replay_after_supersession_approval_count'])->toBe(0)
        ->and($result['add_later_concern_approved'])->toBeFalse()
        ->and($result['present_current_count'])->toBe(1)
        ->and($result['revoke_token_revoked'])->toBeTrue()
        ->and($result['forced_price_auth']['lock_wait_ms'] ?? 0)->toBeGreaterThan(400)
        ->and($result['forced_price_auth']['authorized'] ?? true)->toBeFalse()
        ->and($result['forced_price_approval_count'])->toBe(0)
        ->and($result['forced_revoke_auth']['lock_wait_ms'] ?? 0)->toBeGreaterThan(400)
        ->and($result['forced_revoke_auth']['authorized'] ?? true)->toBeFalse()
        ->and($result['forced_revoke_approval_count'])->toBe(0)
        ->and($result['forced_close_auth']['lock_wait_ms'] ?? 0)->toBeGreaterThan(400)
        ->and($result['forced_close_auth']['authorized'] ?? true)->toBeFalse()
        ->and($result['forced_close_approval_count'])->toBe(0)
        ->and($result['forced_present_auth']['lock_wait_ms'] ?? 0)->toBeGreaterThan(400)
        ->and($result['forced_present_auth']['authorized'] ?? true)->toBeFalse()
        ->and($result['forced_present_approval_count'])->toBe(0)
        ->and($result['deposit_charge_after_price_drop'])->toBe($result['deposit_presented_amount']);
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');

test('slice i-a tenant shops with overlapping ids cannot read each other presentation records', function () {
    $result = DisposableMySqlIntegration::run(dirname(__DIR__, 2).'/Support/slice_ia_mysql_tenants.php');

    expect($result['driver'])->toBe('mysql')
        ->and($result['shop_a']['database'])->toStartWith('ark_test_')
        ->and($result['shop_b']['same_repair_order_id'])->toBeTrue()
        ->and($result['shop_b']['same_revision_id'])->toBeTrue()
        ->and($result['shop_b']['shop_b_revision_summary'])->toBe('Shop B pads')
        ->and($result['shop_b']['looked_up_revision_summary'])->toBe('Shop A pads')
        ->and($result['shop_a']['token_count'])->toBe(1)
        ->and($result['isolated'])->toBeTrue()
        ->and($result['pdf_paths_collide'])->toBeTrue();
})->skip(getenv('ARK_TEST_MYSQL') !== '1', 'Disposable MySQL integration requires ARK_TEST_MYSQL=1');
