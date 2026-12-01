<?php

use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchiveMysqlValueNormalizer;

test('timestamp normalizer accepts iso utc offset and month end', function (): void {
    $n = new ShopArchiveMysqlValueNormalizer;

    expect($n->normalize('customers', 'created_at', '2026-02-28T23:59:59Z'))->toBe('2026-02-28 23:59:59')
        ->and($n->normalize('customers', 'created_at', '2024-02-29T12:00:00+00:00'))->toBe('2024-02-29 12:00:00')
        ->and($n->normalize('customers', 'created_at', '2026-06-15T10:30:00-06:00'))->toBe('2026-06-15 16:30:00')
        ->and($n->normalize('customers', 'created_at', '2026-06-15 10:30:00.123456'))->toBe('2026-06-15 10:30:00')
        ->and($n->normalize('customers', 'created_at', null))->toBeNull();
});

test('timestamp normalizer rejects invalid values', function (): void {
    $n = new ShopArchiveMysqlValueNormalizer;

    expect(fn () => $n->normalize('customers', 'created_at', 'not-a-date'))
        ->toThrow(ShopArchiveException::class, 'unparseable timestamp');
});

test('money cents allows negative ledger amounts', function (): void {
    $n = new ShopArchiveMysqlValueNormalizer;

    expect($n->normalize('repair_order_ledger_entries', 'amount_cents', '-150'))->toBe(-150)
        ->and($n->normalize('repair_order_ledger_entries', 'amount_cents', -99))->toBe(-99);
});