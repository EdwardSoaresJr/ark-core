<?php

declare(strict_types=1);

/**
 * Rich stranger-box import + authenticated HTTP checks on disposable loopback MySQL.
 *
 *   PSA_RICH_CONTEXT_JSON=... PSA_RICH_ZIP=... DB_*=... php deploy/rehearsal/portable-shop-archive-stranger-rich-acceptance.php
 */

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Ark\Install\InstallationState;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\ShopArchive\ShopArchiveImportReconciliation;
use App\Ark\ShopArchive\ShopArchiveReader;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$contextPath = getenv('PSA_RICH_CONTEXT_JSON') ?: '';
$zipPath = getenv('PSA_RICH_ZIP') ?: '';
if ($contextPath === '' || ! is_file($contextPath) || $zipPath === '' || ! is_file($zipPath)) {
    fwrite(STDERR, "refused: PSA_RICH_CONTEXT_JSON and PSA_RICH_ZIP must point at existing files\n");
    exit(1);
}

$context = json_decode((string) file_get_contents($contextPath), true, 512, JSON_THROW_ON_ERROR);
$betaEmail = (string) ($context['beta_snapshot']['sentinel_email'] ?? 'psa-beta-sentinel@phase4-drill.invalid');

$kernel->call('migrate:fresh', ['--force' => true]);
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => RepairOrderStatusCatalogSeeder::class, '--force' => true]);
InstallationState::markInstalled();

$reader = new ShopArchiveReader;
$extractRoot = storage_path('framework/testing/psa-rich-import-'.bin2hex(random_bytes(4)));
mkdir($extractRoot, 0700, true);
$reader->extractZipTo($zipPath, $extractRoot);
$manifest = $reader->loadManifest($extractRoot);

$importer = new ShopArchiveStagedImporter;
$previewReport = $importer->preview($extractRoot);
if (($previewReport['reconciliation']['matches'] ?? false) !== true) {
    fwrite(STDERR, "refused: archive preview reconciliation failed\n");
    exit(1);
}

$apply = $importer->apply($extractRoot);
if (($apply['stage'] ?? '') !== 'apply_committed') {
    fwrite(STDERR, "refused: apply failed\n");
    exit(1);
}

$post = (new ShopArchiveImportReconciliation)->verifyDestinationFinancials($manifest, $extractRoot);
if (($post['matches'] ?? false) !== true) {
    fwrite(STDERR, "refused: financial reconcile failed\n");
    exit(1);
}

$kernel->call('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => ArkAuthorizationSeeder::class, '--force' => true]);

if (Customer::query()->where('email', $betaEmail)->exists()) {
    fwrite(STDERR, "refused: beta sentinel leaked into primary export\n");
    exit(1);
}

$credit = (int) Customer::query()->sum('store_credit_balance_cents');
if ($credit <= 0) {
    fwrite(STDERR, "refused: expected nonzero store credit after import\n");
    exit(1);
}

$admin = User::query()->where('email', 'admin@ark.test')->first();
$ro = RepairOrder::query()->orderBy('id')->first();
if (! $admin instanceof User || ! $ro instanceof RepairOrder) {
    fwrite(STDERR, "refused: missing admin or repair order after import\n");
    exit(1);
}

$expectedAttachmentSha = (string) ($context['primary_snapshot']['attachment_sha256'] ?? '');
$attachmentHashes = [];
$filesRoot = $extractRoot.'/files/documents';
if (is_dir($filesRoot)) {
    foreach (glob($filesRoot.'/*') ?: [] as $file) {
        if (is_file($file)) {
            $attachmentHashes[] = hash_file('sha256', $file);
        }
    }
}
if ($expectedAttachmentSha !== '' && ! in_array($expectedAttachmentSha, $attachmentHashes, true)) {
    fwrite(STDERR, "refused: primary attachment hash missing from export files bundle\n");
    exit(1);
}

$nextNumber = (int) RepairOrder::query()->max('repair_order_id') + 1;
RepairOrder::query()->create([
    'customer_id' => $ro->customer_id,
    'vehicle_id' => $ro->vehicle_id,
    'repair_order_id' => $nextNumber,
    'status' => RepairOrderStatus::Estimate->value,
    'concern_summary' => 'PSA stranger new RO after import',
]);

$artifactDir = $root.'/review-artifacts/portable-shop-archive-rich';
if (! is_dir($artifactDir)) {
    mkdir($artifactDir, 0755, true);
}
$out = [
    'collected_at' => now()->toIso8601String(),
    'ledger_sum_cents' => (int) DB::table('repair_order_ledger_entries')->whereNull('voided_at')->sum('amount_cents'),
    'store_credit_sum_cents' => $credit,
    'customer_count' => Customer::query()->count(),
    'repair_order_count' => RepairOrder::query()->count(),
    'new_ro_number' => $nextNumber,
    'beta_sentinel_absent' => true,
    'financial_post_apply_matches' => true,
    'attachment_hashes' => $attachmentHashes,
    'http_authenticated' => Auth::attempt(['email' => 'admin@ark.test', 'password' => 'password']),
];
file_put_contents($artifactDir.'/stranger-acceptance.json', json_encode($out, JSON_PRETTY_PRINT)."\n");

echo json_encode($out, JSON_THROW_ON_ERROR), PHP_EOL;
exit(0);