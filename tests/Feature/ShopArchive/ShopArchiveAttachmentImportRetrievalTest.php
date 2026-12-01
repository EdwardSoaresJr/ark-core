<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\Document;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\ShopArchive\ShopArchiveAttachmentMapper;
use App\Ark\ShopArchive\ShopArchiveReader;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ShopArchiveFixtures;

test('restored portable document bytes are served on authorized ops route not public storage', function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->seed(ShopSettingsSeeder::class);
    Storage::fake('local');

    $now = '2026-12-01T12:00:00Z';
    $customer = Customer::query()->create([
        'first_name' => 'Portable',
        'last_name' => 'Doc',
        'phone' => '7195550199',
        'customer_type' => 'Retail',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $root = ShopArchiveFixtures::writeDirectory(sys_get_temp_dir().'/psa-mapper-'.uniqid(), [
        'customers' => [[
            'id' => $customer->id,
            'first_name' => 'Portable',
            'last_name' => 'Doc',
            'phone' => '7195550199',
            'customer_type' => 'Retail',
            'created_at' => $now,
            'updated_at' => $now,
        ]],
    ]);

    $payloadBytes = 'retained document bytes';
    $archiveFile = 'files/documents/1-retained.txt';
    $archiveAbsolute = $root.'/'.$archiveFile;
    if (! is_dir(dirname($archiveAbsolute))) {
        mkdir(dirname($archiveAbsolute), 0700, true);
    }
    file_put_contents($archiveAbsolute, $payloadBytes);
    $docHash = hash('sha256', $payloadBytes);

    $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['tables']['documents'] = [
        'path' => 'payload/tables/documents.jsonl',
        'rows' => 0,
        'sha256' => hash('sha256', "\n"),
        'columns' => ['id'],
    ];
    $manifest['files'] = [[
        'path' => $archiveFile,
        'sha256' => $docHash,
        'bytes' => strlen($payloadBytes),
        'table' => 'documents',
        'record_id' => 1,
    ]];
    file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    file_put_contents($root.'/checksums.sha256', (string) file_get_contents($root.'/checksums.sha256').$docHash.'  '.$archiveFile."\n");

    DB::table('documents')->insert([
        'id' => 1,
        'customer_id' => $customer->id,
        'type' => 'other',
        'title' => 'Retained',
        'storage_path' => 'legacy/import-path.txt',
        'content_type' => 'text/plain',
        'source' => 'upload',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $reader = new ShopArchiveReader;
    $manifestObject = $reader->loadManifest($root);
    $mapper = new ShopArchiveAttachmentMapper;
    $restore = $mapper->restore($root, $manifestObject);
    expect($restore['files_restored'])->toBe(1)
        ->and($restore['paths_rewritten'])->toBe(1);

    $document = Document::query()->findOrFail(1);
    expect($document->storage_path)->toBe('documents/1/1-retained.txt');
    expect(Storage::disk('local')->exists($document->storage_path))->toBeTrue();

    $admin = actingAsLearnCurrentStaff(ArkRole::Admin);
    $this->actingAs($admin)
        ->get(route('operations.customers.documents.show', ['customer' => $customer, 'document' => $document]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8');

    $publicStorage = $this->get('/storage/'.$document->storage_path);
    expect(in_array($publicStorage->status(), [403, 404], true))->toBeTrue();
});