<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use Illuminate\Support\Facades\DB;
use Tests\Support\ShopArchiveFixtures;

test('shop archive apply inserts rows on clean destination', function (): void {
    $root = ShopArchiveFixtures::writeMinimalApplyDirectory(storage_path('framework/testing/psa-apply-'.uniqid()));
    $importer = new ShopArchiveStagedImporter;

    $report = $importer->apply($root);
    expect($report['stage'])->toBe('apply_committed')
        ->and($report['apply']['rows_inserted'])->toBeGreaterThan(0);

    expect(Customer::query()->count())->toBe(1);
    expect(RepairOrder::query()->count())->toBe(1);
    expect((int) DB::table('repair_order_ledger_entries')->sum('amount_cents'))->toBe(12500);
});

test('shop archive apply refuses unknown jsonl fields', function (): void {
    $root = ShopArchiveFixtures::writeMinimalApplyDirectory(sys_get_temp_dir().'/psa-unknown-'.uniqid(), ledgerCents: 100);
    file_put_contents(
        $root.'/payload/tables/customers.jsonl',
        json_encode(['id' => 1, 'first_name' => 'A', 'last_name' => 'B', 'unexpected_column' => 'x'], JSON_THROW_ON_ERROR)."\n"
    );
  $hash = hash('sha256', (string) file_get_contents($root.'/payload/tables/customers.jsonl'));
    $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['tables']['customers']['sha256'] = $hash;
    $manifest['tables']['customers']['columns'] = ['id', 'first_name', 'last_name', 'unexpected_column'];
    file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    file_put_contents($root.'/checksums.sha256', $hash.'  payload/tables/customers.jsonl'."\n");

    $importer = new ShopArchiveStagedImporter;
    expect(fn () => $importer->apply($root))
        ->toThrow(ShopArchiveException::class, 'unknown column');
});

test('shop archive apply refuses missing foreign keys', function (): void {
    $root = ShopArchiveFixtures::writeMinimalApplyDirectory(sys_get_temp_dir().'/psa-fk-'.uniqid(), ledgerCents: 100);
    file_put_contents(
        $root.'/payload/tables/vehicles.jsonl',
        json_encode(['id' => 1, 'customer_id' => 99, 'year' => 2020, 'make' => 'Ford', 'model' => 'F-150', 'created_at' => '2026-12-01T12:00:00Z', 'updated_at' => '2026-12-01T12:00:00Z'], JSON_THROW_ON_ERROR)."\n"
    );
    $hash = hash('sha256', (string) file_get_contents($root.'/payload/tables/vehicles.jsonl'));
    $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['tables']['vehicles']['sha256'] = $hash;
    file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    file_put_contents($root.'/checksums.sha256', preg_replace('/^[a-f0-9]{64}  payload\/tables\/vehicles\.jsonl$/m', $hash.'  payload/tables/vehicles.jsonl', (string) file_get_contents($root.'/checksums.sha256')));

    $importer = new ShopArchiveStagedImporter;
    expect(fn () => $importer->apply($root))
        ->toThrow(ShopArchiveException::class, 'missing foreign key');
});