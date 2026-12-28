<?php

namespace App\Ark\ShopArchive;

use App\Support\Database\DatabaseDialect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ShopArchiveSequenceReconciler
{
    /**
     * @param  array<string, list<int|string>>  $importedIdsByArchiveTable
     */
    public function reconcile(array $importedIdsByArchiveTable): void
    {
        foreach ($importedIdsByArchiveTable as $archiveTable => $ids) {
            if ($ids === []) {
                continue;
            }
            $dbTable = ShopArchiveFieldCatalog::dbTable($archiveTable);
            if (! Schema::hasTable($dbTable) || ! Schema::hasColumn($dbTable, 'id')) {
                continue;
            }
            if (ShopArchiveFieldCatalog::identifierStorage($archiveTable, 'id') !== 'int') {
                continue;
            }
            $numeric = array_values(array_filter($ids, static fn ($id): bool => is_int($id)));
            if ($numeric === []) {
                continue;
            }
            $max = max($numeric);
            $driver = DB::connection()->getDriverName();
            if ($driver === 'mysql') {
                $next = (int) $max + 1;
                // MySQL does not accept bound parameters for AUTO_INCREMENT assignments.
                DB::statement('ALTER TABLE `'.$dbTable.'` AUTO_INCREMENT = '.$next);
            } elseif ($driver === 'pgsql') {
                DatabaseDialect::advancePostgresSequence($dbTable, 'id', (int) $max);
            } elseif ($driver === 'sqlite') {
                DB::table('sqlite_sequence')->updateOrInsert(
                    ['name' => $dbTable],
                    ['seq' => $max],
                );
            }
        }
    }
}