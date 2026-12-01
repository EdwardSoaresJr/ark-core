<?php

namespace App\Ark\Runtime\Database;

use Illuminate\Support\Facades\Schema;

/**
 * Memoized schema-existence guards for hot render paths.
 *
 * Only positive answers are cached: once a table or column exists it never
 * disappears in a running deployment, while a negative answer (mid-deploy,
 * before migrations) must keep re-checking until the migration lands.
 */
final class SchemaPresence
{
    /** @var array<string, true> */
    private static array $present = [];

    public static function hasTable(string $table): bool
    {
        $key = self::connectionPrefix().'table:'.$table;

        if (isset(self::$present[$key])) {
            return true;
        }

        if (Schema::hasTable($table)) {
            self::$present[$key] = true;

            return true;
        }

        return false;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        $key = self::connectionPrefix().'column:'.$table.'.'.$column;

        if (isset(self::$present[$key])) {
            return true;
        }

        if (Schema::hasColumn($table, $column)) {
            self::$present[$key] = true;

            return true;
        }

        return false;
    }

    /**
     * Scope memoization to the active database so tenant switches cannot reuse another shop's positives.
     */
    private static function connectionPrefix(): string
    {
        try {
            $connection = Schema::getConnection();

            return $connection->getName().':'.$connection->getDatabaseName().'|';
        } catch (\Throwable) {
            return 'default|';
        }
    }

    /**
     * Test-only escape hatch for schema-mutation scenarios.
     */
    public static function flush(): void
    {
        self::$present = [];
    }
}
