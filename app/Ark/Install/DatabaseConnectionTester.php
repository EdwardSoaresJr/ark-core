<?php

namespace App\Ark\Install;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PDOException;
use Throwable;

class DatabaseConnectionTester
{
    /**
     * @param  array{connection?: string, host: string, port: string|int, database: string, username: string, password?: string|null}  $config
     * @return array{ok: bool, message: string}
     */
    public function test(array $config): array
    {
        try {
            $db = InstallerDatabase::normalize($config);
            InstallerDatabase::assertNoConflictingOverrides($db);
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $connection = $db['connection'];
        $host = $db['host'];
        $port = $db['port'];
        $database = $db['database'];

        if (! extension_loaded('pdo_'.$connection)) {
            return ['ok' => false, 'message' => 'The PHP extension pdo_'.$connection.' is required for '.InstallerDatabase::label($connection).'.'];
        }

        try {
            $pdo = InstallerDatabase::connect($db);
            $pdo->query('SELECT 1');

            if ($connection === 'pgsql') {
                $actual = $pdo->query('SELECT current_database()')->fetchColumn();
                if ((string) $actual !== $database) {
                    return ['ok' => false, 'message' => 'The connected database does not match the requested database.'];
                }
            }

            return ['ok' => true, 'message' => 'Database connection successful.'];
        } catch (PDOException $e) {
            Log::warning('installer.database.test_failed', [
                'host' => $host,
                'port' => $port,
                'database' => $database,
                'code' => $e->getCode(),
            ]);

            return ['ok' => false, 'message' => $this->safeMessage($e, $connection)];
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            Log::warning('installer.database.test_failed', ['error' => $e::class]);

            return ['ok' => false, 'message' => 'Could not connect to the database.'];
        }
    }

    private function safeMessage(PDOException $e, string $connection): string
    {
        $msg = $e->getMessage();
        // Strip password if driver ever echoed DSN with credentials.
        $msg = preg_replace('/password=[^;\s]+/i', 'password=***', $msg) ?? $msg;

        if (str_contains($msg, 'Access denied')
            || ($connection === 'pgsql' && in_array((string) $e->getCode(), ['28P01', '28000'], true))
            || ($connection === 'pgsql' && str_contains($msg, 'password authentication failed'))) {
            return 'Access denied - check username and password.';
        }
        if (str_contains($msg, 'Unknown database')
            || ($connection === 'pgsql' && ((string) $e->getCode() === '3D000' || preg_match('/database ".*" does not exist/s', $msg) === 1))) {
            return 'Database does not exist - create an empty '.InstallerDatabase::label($connection).' database first.';
        }
        if (str_contains($msg, 'Connection refused') || str_contains($msg, 'timed out') || str_contains($msg, 'timeout expired')) {
            return 'Could not reach the database host - check host and port.';
        }

        return 'Database connection failed. Verify host, port, database name, and credentials.';
    }
}
