<?php

declare(strict_types=1);

/**
 * Prove table listing stays inside the active database when another database
 * contains identically named tables. Local synthetic databases only.
 */
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Database\DatabaseDialect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$driver = DB::connection()->getDriverName();
$name = (string) DB::connection()->getDatabaseName();
$host = (string) DB::connection()->getConfig('host');
if (! in_array('--synthetic', $argv, true)
    || ! $app->environment('testing')
    || ! in_array($driver, ['mysql', 'pgsql'], true)
    || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
    || ! preg_match('/\Aark_[a-z0-9_]+\z/', $name)) {
    fwrite(STDERR, "Use --synthetic with an isolated local testing database.\n");
    exit(2);
}

$other = 'ark_schema_'.bin2hex(random_bytes(3));
$admin = $driver === 'mysql'
    ? new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, DB::connection()->getConfig('port')),
        (string) DB::connection()->getConfig('username'),
        (string) DB::connection()->getConfig('password'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    )
    : new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=postgres', $host, DB::connection()->getConfig('port')),
        (string) DB::connection()->getConfig('username'),
        (string) DB::connection()->getConfig('password'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
$quoted = $driver === 'mysql' ? '`'.$other.'`' : '"'.$other.'"';
$admin->exec('CREATE DATABASE '.$quoted.($driver === 'mysql' ? ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' : " ENCODING 'UTF8' TEMPLATE template0"));

try {
    Schema::dropIfExists('schema_listing_shared');
    Schema::create('schema_listing_shared', function ($table): void {
        $table->id();
        $table->string('marker', 20);
    });
    DB::table('schema_listing_shared')->insert(['marker' => 'active']);

    $otherPdo = $driver === 'mysql'
        ? new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, DB::connection()->getConfig('port'), $other),
            (string) DB::connection()->getConfig('username'),
            (string) DB::connection()->getConfig('password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        )
        : new PDO(
            sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, DB::connection()->getConfig('port'), $other),
            (string) DB::connection()->getConfig('username'),
            (string) DB::connection()->getConfig('password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    $otherPdo->exec('CREATE TABLE schema_listing_shared (id integer primary key, marker varchar(20) not null)');
    $otherPdo->exec("INSERT INTO schema_listing_shared (id, marker) VALUES (1, 'other')");
    $otherPdo->exec('CREATE TABLE schema_listing_only_other (id integer primary key)');

    $listed = DatabaseDialect::tableNames();
    $unscoped = Schema::getTableListing(schemaQualified: false);
    $activeCount = $driver === 'mysql'
        ? (int) DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = ?', ['BASE TABLE'])->n
        : (int) DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'")->n;

    if (! in_array('schema_listing_shared', $listed, true) || in_array('schema_listing_only_other', $listed, true)) {
        throw new RuntimeException('Scoped listing included another database or missed the active table.');
    }
    if (array_count_values($listed)['schema_listing_shared'] !== 1) {
        throw new RuntimeException('Scoped listing repeated a table name.');
    }
    if ((string) DB::table('schema_listing_shared')->value('marker') !== 'active') {
        throw new RuntimeException('Active database read the other database row.');
    }
    if (count(array_unique($listed)) !== count($listed)) {
        throw new RuntimeException('Scoped listing returned duplicate names.');
    }

    echo json_encode([
        'driver' => $driver,
        'database' => $name,
        'scoped_tables' => count($listed),
        'unscoped_entries' => count($unscoped),
        'unscoped_unique' => count(array_unique($unscoped)),
        'information_schema_base_tables' => $activeCount,
        'current_schema' => DatabaseDialect::currentSchema(),
    ], JSON_THROW_ON_ERROR)."\n";
} finally {
    Schema::dropIfExists('schema_listing_shared');
    unset($otherPdo);
    if ($driver === 'pgsql') {
        $admin->exec("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ".$admin->quote($other)." AND pid <> pg_backend_pid()");
    }
    $admin->exec('DROP DATABASE IF EXISTS '.$quoted);
}
