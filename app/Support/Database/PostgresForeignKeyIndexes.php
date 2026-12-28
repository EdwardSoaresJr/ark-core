<?php

namespace App\Support\Database;

use Illuminate\Database\Connection;

/**
 * MySQL automatically indexes foreign keys. PostgreSQL requires explicit indexes.
 */
final class PostgresForeignKeyIndexes
{
    /** @return list<string> Created index names. */
    public static function createMissing(Connection $connection): array
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return [];
        }

        $missing = $connection->select(<<<'SQL'
            SELECT n.nspname AS schema_name, t.relname AS table_name, c.conname AS constraint_name,
                   (SELECT string_agg(quote_ident(a.attname), ', ' ORDER BY k.ordinality)
                      FROM unnest(c.conkey) WITH ORDINALITY AS k(attnum, ordinality)
                      JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum) AS columns
            FROM pg_constraint c
            JOIN pg_class t ON t.oid = c.conrelid
            JOIN pg_namespace n ON n.oid = t.relnamespace
            WHERE c.contype = 'f'
              AND n.nspname = current_schema()
              AND t.relkind IN ('r', 'p')
              AND NOT EXISTS (
                  SELECT 1 FROM pg_index i
                  WHERE i.indrelid = c.conrelid
                    AND i.indisvalid
                    AND i.indpred IS NULL
                    AND i.indexprs IS NULL
                    AND (string_to_array(i.indkey::text, ' ')::smallint[])[1:array_length(c.conkey, 1)] = c.conkey
              )
            ORDER BY t.relname, c.conname
            SQL, [], false);

        $created = [];
        foreach ($missing as $row) {
            $name = 'ark_fk_'.substr(hash('sha256', $row->schema_name."\0".$row->table_name."\0".$row->columns), 0, 24);
            $exists = $connection->selectOne(
                'SELECT 1 AS found FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = ? AND c.relname = ?',
                [$row->schema_name, $name],
                false,
            );
            if ($exists !== null) {
                continue;
            }
            $schema = '"'.str_replace('"', '""', $row->schema_name).'"';
            $table = '"'.str_replace('"', '""', $row->table_name).'"';
            $connection->statement("CREATE INDEX \"{$name}\" ON {$schema}.{$table} ({$row->columns})");
            $created[] = $name;
        }

        return $created;
    }
}
