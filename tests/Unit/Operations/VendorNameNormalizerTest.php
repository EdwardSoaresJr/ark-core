<?php

use App\Ark\Operations\Vendors\VendorNameNormalizer;

test('vendor name normalizer trims collapses whitespace and lowercases', function (): void {
    expect(VendorNameNormalizer::normalize('  WorldPac  '))->toBe('worldpac')
        ->and(VendorNameNormalizer::normalize("Acme\nAuto\tSupply"))->toBe('acme auto supply')
        ->and(VendorNameNormalizer::normalize(''))->toBe('')
        ->and(VendorNameNormalizer::normalize(null))->toBe('');
});