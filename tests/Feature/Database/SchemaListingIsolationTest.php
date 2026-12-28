<?php

use App\Support\Database\DatabaseDialect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('table listing stays inside the active database when another database has the same table names', function (): void {
    $driver = DB::connection()->getDriverName();
    if (! in_array($driver, ['mysql', 'pgsql'], true)) {
        Schema::create('schema_listing_fixture', function ($table): void {
            $table->id();
        });

        expect(DatabaseDialect::tableNames())->toContain('schema_listing_fixture');

        return;
    }

    $host = (string) config('database.connections.'.$driver.'.host');
    $database = (string) DB::connection()->getDatabaseName();
    if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || ! preg_match('/\Aark_[a-z0-9_]+\z/', $database)) {
        $this->markTestSkipped('Schema listing isolation needs an isolated local ark_* database.');
    }

    $suffix = bin2hex(random_bytes(3));
    $other = 'ark_schema_'.$suffix;
    $admin = $driver === 'mysql'
        ? new PDO(
            sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, config('database.connections.mysql.port')),
            (string) config('database.connections.mysql.username'),
            (string) config('database.connections.mysql.password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        )
        : new PDO(
            sprintf('pgsql:host=%s;port=%s;dbname=postgres', $host, config('database.connections.pgsql.port')),
            (string) config('database.connections.pgsql.username'),
            (string) config('database.connections.pgsql.password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

    $quoted = $driver === 'mysql' ? '`'.$other.'`' : '"'.$other.'"';
    $admin->exec('CREATE DATABASE '.$quoted.($driver === 'mysql' ? ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' : " ENCODING 'UTF8' TEMPLATE template0"));

    try {
        Schema::create('schema_listing_shared', function ($table): void {
            $table->id();
            $table->string('marker', 20);
        });
        DB::table('schema_listing_shared')->insert(['marker' => 'active']);

        $otherPdo = $driver === 'mysql'
            ? new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, config('database.connections.mysql.port'), $other),
                (string) config('database.connections.mysql.username'),
                (string) config('database.connections.mysql.password'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            )
            : new PDO(
                sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, config('database.connections.pgsql.port'), $other),
                (string) config('database.connections.pgsql.username'),
                (string) config('database.connections.pgsql.password'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        $otherPdo->exec('CREATE TABLE schema_listing_shared (id integer primary key, marker varchar(20) not null)');
        $otherPdo->exec("INSERT INTO schema_listing_shared (id, marker) VALUES (1, 'other')");
        $otherPdo->exec('CREATE TABLE schema_listing_only_other (id integer primary key)');

        $listed = DatabaseDialect::tableNames();
        $unscoped = Schema::getTableListing(schemaQualified: false);

        expect($listed)->toContain('schema_listing_shared')
            ->and($listed)->not->toContain('schema_listing_only_other')
            ->and(array_count_values($listed)['schema_listing_shared'])->toBe(1)
            ->and(DB::table('schema_listing_shared')->value('marker'))->toBe('active');

        if ($driver === 'mysql') {
            expect($unscoped)->toContain('schema_listing_only_other');
        }
    } finally {
        Schema::dropIfExists('schema_listing_shared');
        unset($otherPdo);
        if ($driver === 'pgsql') {
            $admin->exec("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ".$admin->quote($other)." AND pid <> pg_backend_pid()");
        }
        $admin->exec('DROP DATABASE IF EXISTS '.$quoted);
    }
});
