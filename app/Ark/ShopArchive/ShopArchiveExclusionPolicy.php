<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveExclusionPolicy
{
    public function assertTableAllowed(string $table): void
    {
        if (in_array($table, ShopArchiveCatalog::excludedTables(), true)) {
            throw ShopArchiveException::policyViolation("table `{$table}` is excluded from portable archives.");
        }
    }

  /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public function assertColumnsAllowed(string $table, array $columns): array
    {
        $this->assertTableAllowed($table);

        foreach ($columns as $column) {
            if ($this->isRestrictedColumn((string) $column)) {
                throw ShopArchiveException::policyViolation(
                    "restricted column `{$table}.{$column}` must not appear in portable archive payloads."
                );
            }
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function scrubRow(string $table, array $row): array
    {
        $this->assertTableAllowed($table);

        foreach (array_keys($row) as $column) {
            if ($this->isRestrictedColumn((string) $column)) {
                unset($row[$column]);
            }
        }

        return $row;
    }

    public function isRestrictedColumn(string $column): bool
    {
        foreach (ShopArchiveCatalog::excludedColumnPatterns() as $pattern) {
            if (preg_match($pattern, $column) === 1) {
                return true;
            }
        }

        return false;
    }
}