<?php

namespace Tests\Support;

use App\Ark\ShopArchive\ShopArchiveCatalog;

final class ShopArchiveFixtures
{
    /**
     * @param  array<string, list<array<string, mixed>>>  $tableRows
     */
    public static function writeDirectory(string $root, array $tableRows = [], int $formatVersion = 1, ?string $sourceTenantId = 'tenant-a'): string
    {
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new \RuntimeException('cannot create '.$root);
        }

        $tablesMeta = [];
        $checksumLines = [];

        foreach ($tableRows as $table => $rows) {
            $relative = 'payload/tables/'.$table.'.jsonl';
            $absolute = $root.'/'.$relative;
            $dir = dirname($absolute);
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            $jsonl = implode("\n", array_map(
                static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR),
                $rows
            ))."\n";
            file_put_contents($absolute, $jsonl);
            $hash = hash('sha256', $jsonl);
            $checksumLines[] = $hash.'  '.$relative;
            $tablesMeta[$table] = [
                'path' => $relative,
                'rows' => count($rows),
                'sha256' => $hash,
                'columns' => $rows === [] ? ['id'] : array_keys($rows[0]),
            ];
        }

        foreach (ShopArchiveCatalog::requiredTables() as $required) {
            if (! isset($tablesMeta[$required])) {
                $tablesMeta[$required] = [
                    'path' => 'payload/tables/'.$required.'.jsonl',
                    'rows' => 0,
                    'sha256' => hash('sha256', "\n"),
                    'columns' => ['id'],
                ];
                $relative = $tablesMeta[$required]['path'];
                $absolute = $root.'/'.$relative;
                $dir = dirname($absolute);
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }
                file_put_contents($absolute, "\n");
                $checksumLines[] = $tablesMeta[$required]['sha256'].'  '.$relative;
            }
        }

        $manifest = [
            'archive_type' => ShopArchiveCatalog::archiveType(),
            'format_version' => $formatVersion,
            'payload_mode' => ShopArchiveCatalog::payloadMode(),
            'exported_at' => '2026-12-01T12:00:00Z',
            'source_kind' => 'hosted_saas',
            'installation_uuid' => '11111111-1111-1111-1111-111111111111',
            'source_tenant_id' => $sourceTenantId,
            'core_format_revision' => '1',
            'tables' => $tablesMeta,
            'exclusions_applied' => ['column_patterns', 'excluded_tables'],
        ];

        file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        file_put_contents($root.'/checksums.sha256', implode("\n", $checksumLines)."\n");

        return $root;
    }

    /**
     * Minimal chain for apply tests (customer → vehicle → RO → ledger).
     */
    public static function writeMinimalApplyDirectory(string $root, int $ledgerCents = 12500): string
    {
        $now = '2026-12-01T12:00:00Z';

        return self::writeDirectory($root, [
            'customers' => [[
                'id' => 1,
                'first_name' => 'Portable',
                'last_name' => 'Customer',
                'phone' => '7195550100',
                'customer_type' => 'Retail',
                'store_credit_balance_cents' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            'vehicles' => [[
                'id' => 1,
                'customer_id' => 1,
                'year' => 2018,
                'make' => 'Subaru',
                'model' => 'Outback',
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            'repair_orders' => [[
                'id' => 1,
                'customer_id' => 1,
                'vehicle_id' => 1,
                'status' => 'Draft',
                'concern_summary' => 'Portable import acceptance',
                'payment_status' => 'unpaid',
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            'repair_order_concerns' => [[
                'id' => 1,
                'repair_order_id' => 1,
                'summary' => 'Test concern',
                'position' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            'repair_order_lines' => [[
                'id' => 1,
                'repair_order_id' => 1,
                'repair_order_concern_id' => 1,
                'type' => 'labor',
                'description' => 'Diagnostic',
                'quantity' => 1,
                'unit_price_cents' => $ledgerCents,
                'subtotal_cents' => $ledgerCents,
                'tax_cents' => 0,
                'shop_fee_cents' => 0,
                'standing_discount_cents' => 0,
                'total_cents' => $ledgerCents,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            'repair_order_ledger_entries' => [[
                'id' => 1,
                'repair_order_id' => 1,
                'customer_id' => 1,
                'entry_type' => 'payment',
                'payment_method' => 'cash',
                'amount_cents' => $ledgerCents,
                'recorded_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
        ]);
    }
}