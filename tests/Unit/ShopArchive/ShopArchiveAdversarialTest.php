<?php

use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchivePathGuard;
use App\Ark\ShopArchive\ShopArchiveReader;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use App\Ark\ShopArchive\ShopArchiveTenantBindingGuard;
use App\Ark\Operations\Customers\Customer;
use Tests\Support\ShopArchiveFixtures;

test('invalid format_version is refused at preview', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-invalid-version-'.uniqid(), formatVersion: 99);
    $importer = new ShopArchiveStagedImporter;

    expect(fn () => $importer->preview($root))
        ->toThrow(ShopArchiveException::class, 'format_version 99 is not supported');
});

test('corrupt payload checksum is refused', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-corrupt-'.uniqid(), [
        'customers' => [['id' => 1, 'name' => 'Synthetic']],
    ]);
    file_put_contents($root.'/payload/tables/customers.jsonl', '{"id":1,"name":"tampered"}'."\n");
    $importer = new ShopArchiveStagedImporter;

    expect(fn () => $importer->preview($root))
        ->toThrow(ShopArchiveException::class, 'checksums.sha256 does not match');
});

test('path traversal in manifest payload path is refused', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-traversal-'.uniqid());
    $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['tables']['customers']['path'] = 'payload/tables/../../etc/passwd.jsonl';
    file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $importer = new ShopArchiveStagedImporter;

    expect(fn () => $importer->preview($root))
        ->toThrow(ShopArchiveException::class, 'path traversal');
});

test('symlink entries are refused when reading archive tree', function (): void {
    $guard = new ShopArchivePathGuard;
    $temp = sys_get_temp_dir().'/psa-symlink-'.uniqid();
    mkdir($temp);
    $target = $temp.'/real.txt';
    file_put_contents($target, 'ok');
    $link = $temp.'/link.txt';
    if (function_exists('symlink')) {
        symlink($target, $link);
        expect(fn () => $guard->assertRealFile($link))
            ->toThrow(ShopArchiveException::class, 'symlinks');
    } else {
        expect(true)->toBeTrue();
    }
});

test('cross-tenant binding mismatch is refused', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-tenant-'.uniqid(), sourceTenantId: 'tenant-a');
    $importer = new ShopArchiveStagedImporter;

    expect(fn () => $importer->preview($root, 'tenant-b'))
        ->toThrow(ShopArchiveException::class, 'cross-tenant');
});

test('tenant binding guard accepts matching tenant id', function (): void {
    $manifest = \App\Ark\ShopArchive\ShopArchiveManifest::fromArray([
        'archive_type' => 'ark.portable_shop_archive',
        'format_version' => 1,
        'payload_mode' => 'structured_jsonl',
        'exported_at' => '2026-12-01T12:00:00Z',
        'source_kind' => 'hosted_saas',
        'installation_uuid' => null,
        'source_tenant_id' => 'tenant-a',
        'tables' => [],
        'exclusions_applied' => [],
        'core_format_revision' => '1',
    ]);

    (new ShopArchiveTenantBindingGuard)->assertBinding('tenant-a', $manifest);
    expect(true)->toBeTrue();
});

test('restricted credential columns in jsonl are refused', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-secret-'.uniqid(), [
        'customers' => [['id' => 1, 'api_key' => 'should-not-export']],
    ]);
    $importer = new ShopArchiveStagedImporter;

    expect(fn () => $importer->preview($root))
        ->toThrow(ShopArchiveException::class, 'restricted column');
});

test('nonempty destination is refused on apply', function (): void {
    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-nonempty-'.uniqid());
    Customer::query()->create(['first_name' => 'Synth', 'last_name' => 'Customer', 'phone' => '7195550199']);
    $importer = new ShopArchiveStagedImporter;

    expect(fn () => $importer->apply($root))
        ->toThrow(ShopArchiveException::class, 'already has rows');
});

test('zip extraction refuses traversal member names', function (): void {
    if (! class_exists(ZipArchive::class)) {
        expect(true)->toBeTrue();

        return;
    }

    $zipPath = sys_get_temp_dir().'/psa-evil-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('../../../tmp/evil.jsonl', '{}');
    $zip->close();

    $reader = new ShopArchiveReader;
    expect(fn () => $reader->extractZipTo($zipPath, sys_get_temp_dir().'/psa-extract-'.uniqid()))
        ->toThrow(ShopArchiveException::class, 'path traversal');
});