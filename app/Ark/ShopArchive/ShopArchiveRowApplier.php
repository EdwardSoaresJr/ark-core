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
        private readonly ShopArchiveMysqlValueNormalizer $values = new ShopArchiveMysqlValueNormalizer,
        private readonly ShopArchiveSequenceReconciler $sequences = new ShopArchiveSequenceReconciler,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function apply(
        string $archiveRoot,
        ShopArchiveManifest $manifest,
        ?string $legacyHostSourceAppKey = null,
    ): array {
        /** @var array<string, list<int|string>> $importedIds */
        $importedIds = [];
        $rowsInserted = 0;
        $tablesApplied = [];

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
                $row = $this->rewrap->rewrapRow($archiveTable, $row, $manifest, $legacyHostSourceAppKey);
                $this->assertForeignKeys($archiveTable, $row, $importedIds);
                $this->assertFinancialPrecision($archiveTable, $row);

                if ($archiveTable === 'staff_users') {
                    $row = $this->prepareStaffUserRow($row);
                }

                DB::table($dbTable)->insert($row);
                if (isset($row['id'])) {
                    $importedIds[$archiveTable][] = $this->values->normalizeIdentifier($archiveTable, 'id', $row['id']);
                }
                $rowsInserted++;
            }

            if ($rows !== []) {
                $tablesApplied[] = $archiveTable;
            }
        }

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
            $normalized[$column] = $this->values->normalize($archiveTable, (string) $column, $value);
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, list<int|string>> $importedIds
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
            $foreignId = $this->values->normalizeIdentifier($archiveTable, (string) $column, $value);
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
            if ((int) $value < 0 && ! in_array($archiveTable, ['repair_order_ledger_entries', 'customers'], true)) {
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