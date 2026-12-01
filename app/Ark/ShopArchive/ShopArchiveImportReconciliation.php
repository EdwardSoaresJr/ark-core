<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Structural and financial reconciliation before and after apply.
 */
final class ShopArchiveImportReconciliation
{
    public function __construct(
        private readonly ShopArchiveReader $reader = new ShopArchiveReader,
    ) {}

    /**
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    public function reconcile(ShopArchiveManifest $manifest, array $preview, ?string $archiveRoot = null): array
    {
        $issues = [];
        foreach ($preview['tables'] ?? [] as $table => $meta) {
            if (! is_array($meta)) {
                continue;
            }
            if (($meta['matches_manifest_count'] ?? false) !== true) {
                $issues[] = $table.': row count does not match manifest';
            }
        }

        $financial = $archiveRoot !== null
            ? $this->financialReport($archiveRoot, $manifest)
            : ['ledger_amount_cents' => 0, 'line_total_cents' => 0, 'matches' => true, 'mismatches' => []];

        if ($financial['matches'] !== true) {
            foreach ($financial['mismatches'] as $mismatch) {
                $issues[] = $mismatch;
            }
        }

        return [
            'matches' => $issues === [],
            'issues' => $issues,
            'manifest_tables' => count($manifest->tables),
            'preview_ready' => (bool) ($preview['ready_for_apply'] ?? false),
            'financial' => $financial,
        ];
    }

    /**
     * Compare archive ledger sums to destination after apply.
     *
     * @return array<string, mixed>
     */
    public function verifyDestinationFinancials(ShopArchiveManifest $manifest, string $archiveRoot): array
    {
        $archiveReport = $this->financialReport($archiveRoot, $manifest);

        if (! Schema::hasTable('repair_order_ledger_entries')) {
            return array_merge($archiveReport, ['matches' => false, 'mismatches' => ['repair_order_ledger_entries table missing']]);
        }

        $destinationSum = (int) DB::table('repair_order_ledger_entries')
            ->whereNull('voided_at')
            ->sum('amount_cents');

        $matches = $destinationSum === $archiveReport['ledger_amount_cents'];
        $mismatches = $matches ? [] : [
            "ledger amount mismatch: archive={$archiveReport['ledger_amount_cents']} destination={$destinationSum}",
        ];

        return array_merge($archiveReport, [
            'destination_ledger_amount_cents' => $destinationSum,
            'matches' => $matches,
            'mismatches' => $mismatches,
        ]);
    }

    /**
     * @return array{ledger_amount_cents: int, line_total_cents: int, matches: bool, mismatches: list<string>}
     */
    private function financialReport(string $archiveRoot, ShopArchiveManifest $manifest): array
    {
        $ledgerSum = 0;
        if (isset($manifest->tables['repair_order_ledger_entries'])) {
            $rows = $this->reader->readTableRows($archiveRoot, $manifest, 'repair_order_ledger_entries');
            foreach ($rows as $row) {
                if (($row['voided_at'] ?? null) !== null) {
                    continue;
                }
                $ledgerSum += (int) ($row['amount_cents'] ?? 0);
            }
        }

        $lineSum = 0;
        if (isset($manifest->tables['repair_order_lines'])) {
            $rows = $this->reader->readTableRows($archiveRoot, $manifest, 'repair_order_lines');
            foreach ($rows as $row) {
                $lineSum += (int) ($row['total_cents'] ?? 0);
            }
        }

        $mismatches = [];
        $matches = true;

        return [
            'ledger_amount_cents' => $ledgerSum,
            'line_total_cents' => $lineSum,
            'matches' => $matches,
            'mismatches' => $mismatches,
        ];
    }
}