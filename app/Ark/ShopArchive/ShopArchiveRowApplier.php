<?php

namespace App\Ark\ShopArchive;

use App\Support\Database\DatabaseDialect;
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
            $postgresTypes = $rows !== [] && DatabaseDialect::isPostgres()
                ? $this->postgresColumnTypes($dbTable)
                : [];

            foreach ($rows as $row) {
                ShopArchiveFieldCatalog::assertRowFieldsAllowed($archiveTable, $row);
                $this->exclusions->assertColumnsAllowed($archiveTable, array_keys($row));
                $row = $this->exclusions->scrubRow($archiveTable, $row);
                $row = $this->normalizeRow($archiveTable, $row, $postgresTypes);
                $row = $this->rewrap->rewrapRow($archiveTable, $row, $manifest, $legacyHostSourceAppKey);
                $row = $this->nullExcludedStaffForeignKeys($archiveTable, $row, $manifest);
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

        return [
            'rows_inserted' => $rowsInserted,
            'tables_applied' => $tablesApplied,
            'imported_ids' => array_map('count', $importedIds),
            'sequence_ids' => $importedIds,
        ];
    }

    /**
     * Most portable archive fields are catalogued as scalars, so use the
     * destination schema to identify PostgreSQL boolean and JSON columns.
     *
     * @return array<string, string>
     */
    private function postgresColumnTypes(string $dbTable): array
    {
        $types = [];
        foreach (DB::connection()->getSchemaBuilder()->getColumns($dbTable) as $column) {
            if (in_array($column['type_name'], ['bool', 'boolean', 'json', 'jsonb'], true)) {
                $types[$column['name']] = $column['type_name'];
            }
        }

        return $types;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>|null  $postgresTypes
     * @return array<string, mixed>
     */
    private function normalizeRow(string $archiveTable, array $row, ?array $postgresTypes = null): array
    {
        $normalized = [];
        if ($postgresTypes === null) {
            $postgresTypes = $row !== [] && DatabaseDialect::isPostgres()
                ? $this->postgresColumnTypes(ShopArchiveFieldCatalog::dbTable($archiveTable))
                : [];
        }
        foreach ($row as $column => $value) {
            $normalized[$column] = $this->values->normalize($archiveTable, (string) $column, $value);
            $type = $postgresTypes[$column] ?? null;
            if ($type === 'bool' || $type === 'boolean') {
                $normalized[$column] = DatabaseDialect::boolean($normalized[$column]);
            } elseif (($type === 'json' || $type === 'jsonb') && is_array($normalized[$column])) {
                $normalized[$column] = json_encode($normalized[$column], JSON_THROW_ON_ERROR);
            }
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
     * Staff rows are excluded from customer portability; drop FK pointers when the archive omits staff_users.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function nullExcludedStaffForeignKeys(string $archiveTable, array $row, ShopArchiveManifest $manifest): array
    {
        if (isset($manifest->tables['staff_users'])) {
            return $row;
        }

        foreach ($row as $column => $value) {
            if ($value === null) {
                continue;
            }
            if (ShopArchiveFieldCatalog::foreignArchiveTable($archiveTable, (string) $column) !== 'staff_users') {
                continue;
            }
            $row[$column] = null;
        }

        return $row;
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