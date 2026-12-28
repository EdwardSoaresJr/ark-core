<?php

namespace App\Ark\Install;

use Illuminate\Support\ConfigurationUrlParser;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Shared validation and connection settings for every installer database step.
 */
final class InstallerDatabase
{
    public const SUPPORTED = ['mysql' => 'MySQL', 'pgsql' => 'PostgreSQL'];

    public static function connection(array $config): string
    {
        $connection = array_key_exists('connection', $config) ? $config['connection'] : 'mysql';

        if (! is_string($connection) || ! array_key_exists($connection, self::SUPPORTED)) {
            throw new InvalidArgumentException('ARK supports MySQL and PostgreSQL for installation. Choose a supported database engine.');
        }

        return $connection;
    }

    public static function defaultPort(string $connection): int
    {
        return $connection === 'pgsql' ? 5432 : 3306;
    }

    public static function port(mixed $port, string $connection): int
    {
        if ($port === null) {
            return self::defaultPort($connection);
        }

        if ((! is_int($port) && ! is_string($port))
            || preg_match('/\A[0-9]{1,5}\z/', (string) $port) !== 1
            || (int) $port < 1
            || (int) $port > 65535) {
            throw new InvalidArgumentException('Database port must be a whole number between 1 and 65535.');
        }

        return (int) $port;
    }

    public static function label(mixed $connection): string
    {
        return is_string($connection) ? (self::SUPPORTED[$connection] ?? 'Unsupported database') : 'Unsupported database';
    }

    /**
     * Laravel falls back to SQLite when DB_CONNECTION is unset. The installer
     * has always used MySQL in that case.
     */
    public static function runtimeConnection(): string
    {
        $connection = config('database.default', 'mysql');

        if ($connection === null || $connection === '') {
            return 'mysql';
        }

        if ($connection === 'sqlite' && ! config('install.database_connection_explicit', false)) {
            return 'mysql';
        }

        return is_string($connection) ? $connection : 'invalid';
    }

    /**
     * @return array<string, mixed>
     */
    public static function effectiveConfig(string $connection): array
    {
        $cfg = config('database.connections.'.$connection, []);
        if (! is_array($cfg)) {
            $cfg = [];
        }

        if (! empty($cfg['url'])) {
            return (new ConfigurationUrlParser)->parseConfiguration($cfg);
        }

        return $cfg;
    }

    /**
     * Validate and normalize installer input without changing legacy defaults.
     *
     * @return array{connection: string, host: string, port: int, database: string, username: string, password: string}
     */
    public static function normalize(array $config): array
    {
        $connection = self::connection($config);
        $port = self::port(array_key_exists('port', $config) ? $config['port'] : null, $connection);

        foreach (['host', 'database', 'username'] as $key) {
            if (isset($config[$key]) && ! is_string($config[$key]) && ! is_int($config[$key])) {
                throw new InvalidArgumentException('Database host, database name, and username must be text.');
            }
        }

        $host = trim((string) ($config['host'] ?? ''));
        $database = trim((string) ($config['database'] ?? ''));
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');

        if ($host === '' || $database === '' || $username === '') {
            throw new InvalidArgumentException('Host, database name, and username are required.');
        }

        foreach ([$host, $database, $username] as $value) {
            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new InvalidArgumentException('Database connection settings contain invalid characters.');
            }
        }

        if (preg_match('/[;\s]/', $host) === 1 || str_contains($database, ';')) {
            throw new InvalidArgumentException('Database host or database name contains invalid characters.');
        }

        if ($connection === 'pgsql') {
            if (preg_match('/[\'"\\\\=]/', $host) === 1 || preg_match('/[\'\\\\]/', $database) === 1) {
                throw new InvalidArgumentException('Database host or database name contains invalid characters.');
            }
            if (strlen($database) > 63) {
                throw new InvalidArgumentException('PostgreSQL database names must be 63 bytes or fewer.');
            }
        }

        return compact('connection', 'host', 'port', 'database', 'username', 'password');
    }

    /**
     * Refuse overrides that would make Laravel or a later restart use a different database.
     */
    public static function assertNoConflictingOverrides(array $config): void
    {
        $db = self::normalize($config);
        $connection = $db['connection'];
        $cfg = config('database.connections.'.$connection, []);

        if (! is_array($cfg) || $cfg === []) {
            throw new InvalidArgumentException('The selected database connection is not configured.');
        }

        try {
            $effective = self::effectiveConfig($connection);
        } catch (Throwable) {
            throw new InvalidArgumentException('The configured database URL is invalid. Correct DB_URL before installing ARK.');
        }

        if (($effective['driver'] ?? $connection) !== $connection) {
            throw new InvalidArgumentException('The configured database URL or driver does not match the selected database engine. Correct DB_CONNECTION or DB_URL before installing ARK.');
        }

        if (! empty($cfg['url'])) {
            try {
                $urlPort = self::port($effective['port'] ?? null, $connection);
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException('The configured database URL has an invalid port.');
            }

            if (
                trim((string) ($effective['host'] ?? '')) !== $db['host']
                || $urlPort !== $db['port']
                || trim((string) ($effective['database'] ?? '')) !== $db['database']
                || (string) ($effective['username'] ?? '') !== $db['username']
                || (string) ($effective['password'] ?? '') !== $db['password']
            ) {
                throw new InvalidArgumentException('DB_URL points to a different database. Use the database specified by DB_URL, or remove DB_URL and retry.');
            }
        }

        if (! empty($effective['read']) || ! empty($effective['write']) || ! empty($effective['connect_via_database']) || ! empty($effective['connect_via_port'])) {
            throw new InvalidArgumentException('The selected database connection has additional routing settings. Use a direct database connection for installation.');
        }
    }

    public static function connect(array $config): PDO
    {
        $db = self::normalize($config);
        self::assertNoConflictingOverrides($db);
        $connection = $db['connection'];
        $extension = 'pdo_'.$connection;

        if (! extension_loaded($extension)) {
            throw new RuntimeException('The PHP extension '.$extension.' is required for '.self::label($connection).'.');
        }

        $effective = self::effectiveConfig($connection);

        if ($connection === 'pgsql') {
            $dsn = sprintf(
                "pgsql:host=%s;port=%d;dbname='%s';client_encoding='%s'",
                $db['host'],
                $db['port'],
                $db['database'],
                self::postgresCharset($effective['charset'] ?? null),
            );

            foreach (['sslmode', 'sslcert', 'sslkey', 'sslrootcert'] as $option) {
                if (isset($effective[$option]) && $effective[$option] !== '') {
                    $value = (string) $effective[$option];
                    if (preg_match('/[;\x00-\x1F\x7F]/', $value) === 1) {
                        throw new InvalidArgumentException('PostgreSQL SSL settings contain invalid characters.');
                    }
                    $dsn .= ';'.$option.'='.$value;
                }
            }
            $dsn .= ';connect_timeout=5';
        } elseif (! empty($effective['unix_socket'])) {
            $socket = (string) $effective['unix_socket'];
            if (preg_match('/[;\x00-\x1F\x7F]/', $socket) === 1) {
                throw new InvalidArgumentException('Database socket contains invalid characters.');
            }
            $dsn = sprintf(
                'mysql:unix_socket=%s;dbname=%s;charset=utf8mb4',
                $socket,
                $db['database'],
            );
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $db['host'],
                $db['port'],
                $db['database'],
            );
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ];

        if ($connection === 'mysql' && ! empty($effective['options']) && is_array($effective['options'])) {
            $options = array_replace($options, $effective['options']);
        }

        return new PDO($dsn, $db['username'], $db['password'], $options);
    }

    public static function postgresCharset(mixed $charset): string
    {
        if (! is_string($charset) || $charset === '' || in_array(strtolower($charset), ['utf8mb4', 'utf8mb3'], true)) {
            return 'utf8';
        }

        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $charset) !== 1) {
            throw new InvalidArgumentException('PostgreSQL character set is invalid.');
        }

        return $charset;
    }
}
