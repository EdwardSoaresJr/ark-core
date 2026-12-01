<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class ShopArchiveRowApplier
{
    public function __construct(
        private readonly ShopArchiveReader $reader = new ShopArchiveReader,
        private readonly ShopArchiveExclusionPolicy $exclusions = new ShopArchiveExclusionPolicy,
        private readonly ShopArchivePortableFieldRewrap $rewrap = new ShopArchivePortableFieldRewrap,
        private readonly ShopArchiveSequenceReconciler $sequences = new ShopArchiveSequenceReconciler,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function apply(
        string $archiveRoot,
        ShopArchiveManifest $manifest,
        ?string $sourceAppKey = null,
    ): array {
        /** @var array<string, list<int>> $importedIds */
        $importedIds = [];
        $rowsInserted = 0;
        $tablesApplied = [];

        DB::transaction(function () use ($archiveRoot, $manifest, $sourceAppKey, &$importedIds, &$rowsInserted, &$tablesApplied): void {
            foreach (ShopArchiveFieldCatalog::applyOrder() as $archiveTable) {
                if (! isset($manifest->tables[$archiveTable])) {
                    continue;
                }

                ShopArchiveFieldCatalog::assertManifestColumnsAllowed(
                    $archiveTable,
                    $manifest->tables[$archiveTable]['columns'],
                );

                $dbTable = ShopArchiveFieldCatalog::dbTable($archiveTable);
                if (! Schema::hasTable($dbTable)) {
                    throw ShopArchiveException::integrityFailure("destination missing table `{$dbTable}`.");
                }

                $rows = $this->reader->readTableRows($archiveRoot, $manifest, $archiveTable);
                $importedIds[$archiveTable] = [];

                foreach ($rows as $row) {
                    ShopArchiveFieldCatalog::assertRowFieldsAllowed($archiveTable, $row);
                    $this->exclusions->assertColumnsAllowed($archiveTable, array_keys($row));
                    $row = $this->exclusions->scrubRow($archiveTable, $row);
                    $row = $this->normalizeRow($archiveTable, $row);
                    $row = $this->rewrap->rewrapRow($archiveTable, $row, $sourceAppKey);
                    $this->assertForeignKeys($archiveTable, $row, $importedIds);
                    $this->assertFinancialPrecision($archiveTable, $row);

                    if ($archiveTable === 'staff_users') {
                        $row = $this->prepareStaffUserRow($row);
                    }

                    DB::table($dbTable)->insert($row);
                    if (isset($row['id'])) {
                        $importedIds[$archiveTable][] = (int) $row['id'];
                    }
                    $rowsInserted++;
                }

                if ($rows !== []) {
                    $tablesApplied[] = $archiveTable;
                }
            }
        });

        $this->sequences->reconcile($importedIds);

        return [
            'rows_inserted' => $rowsInserted,
            'tables_applied' => $tablesApplied,
            'imported_ids' => array_map('count', $importedIds),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(string $archiveTable, array $row): array
    {
        $normalized = [];
        foreach ($row as $column => $value) {
            $kind = ShopArchiveFieldCatalog::fieldKind($archiveTable, (string) $column);
            if ($kind === 'money_cents') {
                if ($value !== null && ! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                    throw ShopArchiveException::integrityFailure("non-integer money field `{$archiveTable}.{$column}`.");
                }
                $normalized[$column] = $value === null ? null : (int) $value;
            } elseif ($kind === 'timestamp') {
                $normalized[$column] = $value;
            } elseif ($kind === 'json') {
                $normalized[$column] = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value;
            } else {
                $normalized[$column] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, list<int>>  $importedIds
     */
    private function assertForeignKeys(string $archiveTable, array $row, array $importedIds): void
    {
        foreach ($row as $column => $value) {
            if ($value === null) {
                continue;
            }
            $targetArchiveTable = ShopArchiveFieldCatalog::foreignArchiveTable($archiveTable, (string) $column);
            if ($targetArchiveTable === null) {
                continue;
            }
            $foreignId = (int) $value;
            $known = $importedIds[$targetArchiveTable] ?? [];
            if (! in_array($foreignId, $known, true)) {
                throw ShopArchiveException::integrityFailure(
                    "missing foreign key `{$archiveTable}.{$column}` → {$targetArchiveTable}#{$foreignId}."
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assertFinancialPrecision(string $archiveTable, array $row): void
    {
        foreach ($row as $column => $value) {
            if (ShopArchiveFieldCatalog::fieldKind($archiveTable, (string) $column) !== 'money_cents') {
                continue;
            }
            if ($value === null) {
                continue;
            }
            if ((int) $value < 0 && $archiveTable !== 'repair_order_ledger_entries') {
                continue;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function prepareStaffUserRow(array $row): array
    {
        unset($row['password'], $row['remember_token'], $row['two_factor_confirmed_at'], $row['operator_pin_hash']);
        $row['password'] = bcrypt(Str::random(64));
        $row['password_set_at'] = null;

        return $row;
    }
}