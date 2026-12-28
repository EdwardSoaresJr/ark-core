<?php

namespace App\Ark\ShopArchive;

use App\Support\Database\DatabaseDialect;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enforces a single logical DB snapshot for portable archive table exports.
 */
final class ShopArchiveExportSnapshotCoordinator
{
    /**
     * Must run immediately before {@see DB::transaction()} on MySQL/MariaDB.
     */
    public function ensureRepeatableReadForNextTransaction(): void
    {
        $connection = DB::connection();
        if ($this->supportsRepeatableRead($connection)) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
    }

    /**
     * Call at the start of the export DB transaction (after begin).
     *
     * @param  list<string>  $tables
     * @return array{
     *     snapshot_at: string,
     *     transaction_isolation: string,
     *     table_row_counts: array<string, int>
     * }
     */
    public function captureSnapshotMeta(array $tables): array
    {
        $connection = DB::connection();
        $postgres = DatabaseDialect::isPostgres($connection);

        // PostgreSQL applies SET TRANSACTION to the current transaction, before its first query.
        if ($postgres && $connection->transactionLevel() > 0) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        $isolation = $this->readIsolationLevel($connection);
        if (($this->supportsRepeatableRead($connection) || $postgres) && ! $this->isolationIsRepeatableRead($isolation)) {
            $database = $postgres ? 'PostgreSQL' : 'MySQL';

            throw ShopArchiveException::integrityFailure(
                $database.' export requires REPEATABLE READ; got '.$isolation.'.'
            );
        }

        return [
            'snapshot_at' => now()->utc()->toIso8601String(),
            'transaction_isolation' => $isolation,
            'table_row_counts' => $this->tableRowCounts($tables),
        ];
    }

    /**
     * @param  array<string, int>  $baseline
     * @param  list<string>  $tables
     */
    public function assertTableCountsUnchanged(array $baseline, array $tables): void
    {
        $current = $this->tableRowCounts($tables);
        $drift = [];
        foreach ($baseline as $table => $expected) {
            $actual = $current[$table] ?? null;
            if ($actual !== $expected) {
                $drift[] = $table.':'.$expected.'→'.(string) $actual;
            }
        }

        if ($drift !== []) {
            throw ShopArchiveException::integrityFailure(
                'export snapshot drift detected (concurrent write or inconsistent read): '.implode(', ', $drift)
            );
        }
    }

    /**
     * @param  array<string, int>  $baseline
     * @param  list<string>  $tables
     */
    public function assertPostCommitCountsUnchanged(array $baseline, array $tables): void
    {
        $this->assertTableCountsUnchanged($baseline, $tables);
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    public function tableRowCounts(array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                $counts[$table] = 0;

                continue;
            }
            $counts[$table] = (int) DB::table($table)->count();
        }

        return $counts;
    }

    private function supportsRepeatableRead(Connection $connection): bool
    {
        return in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function readIsolationLevel(Connection $connection): string
    {
        if (DatabaseDialect::isPostgres($connection)) {
            $row = $connection->selectOne("SELECT current_setting('transaction_isolation') AS isolation", [], false);

            return strtoupper(str_replace('-', ' ', (string) ($row->isolation ?? 'UNKNOWN')));
        }

        if ($this->supportsRepeatableRead($connection)) {
            $row = $connection->selectOne('SELECT @@transaction_isolation AS isolation');

            return strtoupper(str_replace('-', ' ', (string) ($row->isolation ?? 'UNKNOWN')));
        }

        return 'NOT_APPLICABLE';
    }

    private function isolationIsRepeatableRead(string $isolation): bool
    {
        return strtoupper($isolation) === 'REPEATABLE READ';
    }
}