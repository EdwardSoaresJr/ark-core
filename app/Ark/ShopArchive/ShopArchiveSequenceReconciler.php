<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ShopArchiveSequenceReconciler
{
    /**
     * @param  array<string, list<int>>  $importedIdsByArchiveTable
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
            $max = max($ids);
            $driver = DB::connection()->getDriverName();
            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE `'.$dbTable.'` AUTO_INCREMENT = ?', [$max + 1]);
            } elseif ($driver === 'sqlite') {
                DB::table('sqlite_sequence')->updateOrInsert(
                    ['name' => $dbTable],
                    ['seq' => $max],
                );
            }
        }
    }
}