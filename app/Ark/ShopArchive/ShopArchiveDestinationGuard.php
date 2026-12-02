<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ShopArchiveDestinationGuard
{
    public function assertCleanStandaloneDestination(): void
    {
        $this->assertOperationalTablesEmpty();
        $this->assertNoUnexpectedBusinessRows();
    }

    private function assertOperationalTablesEmpty(): void
    {
        foreach (ShopArchiveCatalog::nonemptyProbeTables() as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = (int) DB::table($table)->limit(1)->count();
            if ($count > 0) {
                throw ShopArchiveException::destinationRefused(
                    "destination table `{$table}` already has rows; portable import requires a clean shop database."
                );
            }
        }
    }

    private function assertNoUnexpectedBusinessRows(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $userCount = (int) DB::table('users')->limit(2)->count();
        if ($userCount > 1) {
            throw ShopArchiveException::destinationRefused(
                'destination users table has operational staff rows; portable import requires a clean shop database.'
            );
        }
    }
}