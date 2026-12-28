<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        try {
            $connection->statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        } catch (\Throwable) {
            // Search falls back to case-insensitive matching when the runtime role cannot create the extension.
        }
    }

    public function down(): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $connection->statement('DROP EXTENSION IF EXISTS unaccent');
    }
};
