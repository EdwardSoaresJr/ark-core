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

        $grammar = $connection->getQueryGrammar();
        $table = $grammar->wrapTable('users');
        $email = $grammar->wrap('email');
        $duplicate = $connection->selectOne(
            "SELECT 1 AS duplicate FROM {$table} WHERE {$email} IS NOT NULL GROUP BY LOWER({$email}) HAVING COUNT(*) > 1 LIMIT 1",
            [],
            false,
        );
        if ($duplicate !== null) {
            throw new RuntimeException('Cannot enforce case-insensitive user email uniqueness: existing users have email addresses that differ only by case. Resolve those duplicates before retrying this migration.');
        }

        $index = $grammar->wrap('users_email_lower_unique');
        $connection->statement("CREATE UNIQUE INDEX IF NOT EXISTS {$index} ON {$table} (LOWER({$email}))");
    }

    public function down(): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $index = $connection->getQueryGrammar()->wrap('users_email_lower_unique');
        $connection->statement("DROP INDEX IF EXISTS {$index}");
    }
};
