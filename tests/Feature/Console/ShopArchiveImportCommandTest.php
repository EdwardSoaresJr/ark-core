<?php

use Tests\Support\ShopArchiveFixtures;

test('shop archive import preview prints validated json', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(storage_path('framework/testing/psa-preview-'.uniqid()));

    $this->artisan('ark:shop-archive-import', ['path' => $root, '--preview' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('"stage": "preview_validated"');
});