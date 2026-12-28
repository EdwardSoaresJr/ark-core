<?php

namespace App\Ark\Install;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Fail closed on suspicious non-empty databases before migrations.
 */
class DatabaseSafetyInspector
{
    /**
     * @param  array{connection?: string, host: string, port: string|int, database: string, username: string, password?: string|null}  $config
     * @return array{ok: bool, verdict: 'empty'|'ark'|'suspicious'|'error', message: string}
     */
    public function inspect(array $config): array
    {
        try {
            $db = InstallerDatabase::normalize($config);
            $pdo = InstallerDatabase::connect($db);

            if ($db['connection'] === 'pgsql') {
                $actual = $pdo->query('SELECT current_database()')->fetchColumn();
                if ((string) $actual !== $db['database']) {
                    throw new RuntimeException('Connected database mismatch.');
                }
                $tables = $this->postgresObjects($pdo);
            } else {
                $tables = $this->column($pdo, 'SHOW TABLES');
            }

            if ($tables === []) {
                return [
                    'ok' => true,
                    'verdict' => 'empty',
                    'message' => 'Database is empty and ready for ARK.',
                ];
            }

            $names = array_map('strval', $tables);
            $hasMigrations = in_array('migrations', $names, true);
            $hasUsers = in_array('users', $names, true);
            $hasShopSettings = in_array('shop_settings', $names, true);

            if ($hasMigrations && ($hasUsers || $hasShopSettings)) {
                return [
                    'ok' => false,
                    'verdict' => 'ark',
                    'message' => 'This database already looks like an ARK installation. The installer will not migrate or overwrite it. Point ARK at an empty database, or restore from backup using operator procedures.',
                ];
            }

            return [
                'ok' => false,
                'verdict' => 'suspicious',
                'message' => 'This database is not empty and does not look like a compatible ARK schema. Choose an empty database. The installer will not overwrite existing data.',
            ];
        } catch (InvalidArgumentException $e) {
            return [
                'ok' => false,
                'verdict' => 'error',
                'message' => $e->getMessage(),
            ];
        } catch (PDOException|Throwable $e) {
            return [
                'ok' => false,
                'verdict' => 'error',
                'message' => 'Could not inspect the database safely.',
            ];
        }
    }

    /**
     * Use system catalogs so objects hidden by privileges or search_path are still detected.
     *
     * @return list<string>
     */
    private function postgresObjects(PDO $pdo): array
    {
        $userSchema = "n.nspname <> 'pg_catalog' AND n.nspname <> 'information_schema'
            AND left(n.nspname, 8) <> 'pg_toast' AND left(n.nspname, 7) <> 'pg_temp'";

        $queries = [
            "SELECT c.relname FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE {$userSchema}",
            "SELECT n.nspname FROM pg_catalog.pg_namespace n WHERE {$userSchema} AND n.nspname <> 'public'",
            "SELECT p.proname FROM pg_catalog.pg_proc p JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace WHERE {$userSchema}",
            "SELECT t.typname FROM pg_catalog.pg_type t JOIN pg_catalog.pg_namespace n ON n.oid = t.typnamespace WHERE {$userSchema}",
            "SELECT extname FROM pg_catalog.pg_extension WHERE extname <> 'plpgsql'",
            "SELECT 'large_object' FROM pg_catalog.pg_largeobject_metadata LIMIT 1",
            "SELECT evtname FROM pg_catalog.pg_event_trigger",
            "SELECT srvname FROM pg_catalog.pg_foreign_server",
            "SELECT fdwname FROM pg_catalog.pg_foreign_data_wrapper",
            "SELECT pubname FROM pg_catalog.pg_publication",
        ];

        $objects = [];
        foreach ($queries as $query) {
            $objects = array_merge($objects, $this->column($pdo, $query));
        }

        return array_values(array_unique(array_map('strval', $objects)));
    }

    /**
     * @return list<mixed>
     */
    private function column(PDO $pdo, string $sql): array
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Database inspection query failed.');
        }

        $values = $statement->fetchAll(PDO::FETCH_COLUMN);
        if ($values === false) {
            throw new RuntimeException('Database inspection query failed.');
        }

        return $values;
    }
}
