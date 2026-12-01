<?php

declare(strict_types=1);

/**
 * Structured financial reconciliation report for PSA acceptance (synthetic destinations only).
 *
 *   DB_*=... php deploy/rehearsal/portable-shop-archive-financial-reconcile-report.php --archive=/path.zip
 */

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Ark\ShopArchive\ShopArchiveImportReconciliation;
use App\Ark\ShopArchive\ShopArchiveReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$archive = '';
$output = $root.'/review-artifacts/portable-shop-archive-rich/financial-reconcile.json';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--archive=')) {
        $archive = substr($arg, 10);
    }
    if (str_starts_with($arg, '--output=')) {
        $output = substr($arg, 9);
    }
}

if ($archive === '' || ! is_file($archive)) {
    fwrite(STDERR, "refused: --archive required\n");
    exit(1);
}

$reader = new ShopArchiveReader;
$extractRoot = sys_get_temp_dir().'/psa-fin-recon-'.bin2hex(random_bytes(4));
mkdir($extractRoot, 0700, true);
$reader->extractZipTo($archive, $extractRoot);
$manifest = $reader->loadManifest($extractRoot);

$recon = new ShopArchiveImportReconciliation;
$post = $recon->verifyDestinationFinancials($manifest, $extractRoot);

$perCustomerCredit = DB::table('customers')
    ->select(['id', 'first_name', 'last_name', 'store_credit_balance_cents'])
    ->where('store_credit_balance_cents', '>', 0)
    ->get()
    ->map(fn ($row) => [
        'customer_id' => (int) $row->id,
        'name' => trim($row->first_name.' '.$row->last_name),
        'store_credit_cents' => (int) $row->store_credit_balance_cents,
    ])->values()->all();

$invoiceTotals = [];
if (Schema::hasTable('invoices')) {
    $invoiceTotals = DB::table('invoices')
        ->select(['id', 'customer_id', 'repair_order_id', 'total_cents', 'balance_due_cents', 'status'])
        ->get()
        ->map(fn ($row) => [
            'invoice_id' => (int) $row->id,
            'customer_id' => (int) $row->customer_id,
            'repair_order_id' => (int) $row->repair_order_id,
            'total_cents' => (int) $row->total_cents,
            'balance_due_cents' => (int) ($row->balance_due_cents ?? 0),
            'status' => (string) $row->status,
        ])->values()->all();
} elseif (Schema::hasTable('estimate_documents')) {
    $invoiceTotals = DB::table('estimate_documents as ed')
        ->join('repair_orders as ro', 'ro.id', '=', 'ed.repair_order_id')
        ->select([
            'ed.id as financial_document_id',
            'ro.customer_id',
            'ed.repair_order_id',
            'ed.document_type',
            'ed.document_number',
            'ed.status',
        ])
        ->orderBy('ed.id')
        ->get()
        ->map(fn ($row) => [
            'financial_document_id' => (int) $row->financial_document_id,
            'customer_id' => (int) $row->customer_id,
            'repair_order_id' => (int) $row->repair_order_id,
            'document_type' => (string) $row->document_type,
            'document_number' => (string) ($row->document_number ?? ''),
            'status' => (string) ($row->status ?? ''),
        ])->values()->all();
}

$paymentAllocations = [];
if (Schema::hasTable('customer_payment_allocations')) {
    $paymentAllocations = DB::table('customer_payment_allocations')
        ->select(['id', 'customer_payment_receipt_id', 'invoice_id', 'amount_cents'])
        ->get()
        ->map(fn ($row) => [
            'allocation_id' => (int) $row->id,
            'receipt_id' => (int) $row->customer_payment_receipt_id,
            'invoice_id' => (int) $row->invoice_id,
            'amount_cents' => (int) $row->amount_cents,
        ])->values()->all();
}

$ledgerByRo = DB::table('repair_order_ledger_entries')
    ->whereNull('voided_at')
    ->selectRaw('repair_order_id, SUM(amount_cents) as sum_cents, COUNT(*) as entry_count')
    ->groupBy('repair_order_id')
    ->get()
    ->map(fn ($row) => [
        'repair_order_id' => (int) $row->repair_order_id,
        'ledger_sum_cents' => (int) $row->sum_cents,
        'entry_count' => (int) $row->entry_count,
    ])->values()->all();

$report = [
    'collected_at' => now()->toIso8601String(),
    'core_sha' => trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-parse HEAD')),
    'manifest_format_version' => $manifest->formatVersion,
    'global' => [
        'archive_ledger_cents' => $post['ledger_amount_cents'] ?? null,
        'destination_ledger_cents' => $post['destination_ledger_amount_cents'] ?? null,
        'matches' => ($post['matches'] ?? false) === true,
        'mismatches' => $post['mismatches'] ?? [],
    ],
    'per_customer_store_credit' => $perCustomerCredit,
    'per_invoice' => $invoiceTotals,
    'payment_allocations' => $paymentAllocations,
    'per_repair_order_ledger' => $ledgerByRo,
    'timing' => [
        'reconcile_pass' => ($post['matches'] ?? false) === true,
    ],
];

$dir = dirname($output);
if (! is_dir($dir)) {
    mkdir($dir, 0755, true);
}
file_put_contents($output, json_encode($report, JSON_PRETTY_PRINT)."\n");

echo json_encode(['ok' => ($report['global']['matches'] ?? false), 'output' => $output], JSON_THROW_ON_ERROR), PHP_EOL;
exit(($report['global']['matches'] ?? false) ? 0 : 1);