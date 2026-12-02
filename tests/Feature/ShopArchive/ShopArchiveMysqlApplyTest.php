<?php

use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use Illuminate\Support\Facades\DB;
use Tests\Support\ShopArchiveFixtures;

test('shop archive apply stores mysql formatted timestamps from iso jsonl', function (): void {
    $root = ShopArchiveFixtures::writeMinimalApplyDirectory(sys_get_temp_dir().'/psa-ts-'.uniqid());
    $importer = new ShopArchiveStagedImporter;
    $importer->apply($root);

    $created = (string) DB::table('customers')->value('created_at');
    expect($created)->toBe('2026-12-01 12:00:00');
})->group('shop-archive');