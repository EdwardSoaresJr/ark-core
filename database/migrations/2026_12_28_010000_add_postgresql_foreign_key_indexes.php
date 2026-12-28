<?php

use App\Support\Database\PostgresForeignKeyIndexes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        PostgresForeignKeyIndexes::createMissing(Schema::getConnection());
    }

    public function down(): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $indexes = $connection->select(
            "SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relkind = 'i' AND n.nspname = current_schema() AND c.relname ~ '^ark_fk_[0-9a-f]{24}$'",
            [],
            false,
        );
        foreach ($indexes as $index) {
            $connection->statement('DROP INDEX "'.str_replace('"', '""', $index->relname).'"');
        }
    }
};
