<?php

namespace App\Ark\Runtime\Authorization;

use App\Models\User;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * One-shot SettingsManage catalog-author backfill. Later deploys must not
 * scan settings.manage holders again.
 *
 * Grants and the completion marker commit together on the current shop
 * database. A claim row serializes overlapping migrate/sync runners.
 */
final class CannedJobsAuthorizationBackfill
{
    public const MARKER = 'canned_jobs.v1';

    public const CLAIM = 'canned_jobs.v1.claim';

    private const CLAIM_WAIT_SECONDS = 20;

    /**
     * @param  callable(): void|null  $checkpoint  Test-only failure injection after grants and before the marker insert.
     * @return array{ran: bool, users_granted: int, already_complete: bool}
     */
    public function run(?callable $checkpoint = null): array
    {
        if (! Schema::hasTable('ark_authorization_backfills')) {
            return ['ran' => false, 'users_granted' => 0, 'already_complete' => false];
        }

        if ($this->completed()) {
            return ['ran' => false, 'users_granted' => 0, 'already_complete' => true];
        }

        $this->forgetPermissionCache();

        try {
            $result = DB::transaction(function () use ($checkpoint): array {
                $ownsClaim = $this->claimOrObserveCompletion();

                try {
                    if (! $ownsClaim || $this->completedCurrent()) {
                        return ['ran' => false, 'users_granted' => 0, 'already_complete' => true];
                    }

                    app(AdditiveAuthorizationSynchronizer::class)->sync();
                    $this->forgetPermissionCache();

                    $granted = 0;

                    User::query()->orderBy('id')->each(function (User $user) use (&$granted): void {
                        $user->unsetRelation('roles')->unsetRelation('permissions');

                        if (! $user->can(ArkCapability::SettingsManage->value)) {
                            return;
                        }

                        if ($user->hasRole(ArkRole::Admin->value)) {
                            return;
                        }

                        foreach ($this->capabilities() as $capability) {
                            if (! $user->hasDirectPermission($capability)) {
                                $user->givePermissionTo($capability);
                                $granted++;
                            }
                        }
                    });

                    if ($checkpoint !== null) {
                        $checkpoint();
                    }

                    DB::table('ark_authorization_backfills')->insert([
                        'key' => self::MARKER,
                        'completed_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return ['ran' => true, 'users_granted' => $granted, 'already_complete' => false];
                } finally {
                    if ($ownsClaim) {
                        $this->releaseClaim();
                    }
                }
            }, 5);

            $this->forgetPermissionCache();

            return $result;
        } catch (Throwable $exception) {
            $this->forgetPermissionCache();

            throw $exception;
        }
    }

    public function completed(): bool
    {
        if (! Schema::hasTable('ark_authorization_backfills')) {
            return false;
        }

        return DB::table('ark_authorization_backfills')->where('key', self::MARKER)->exists();
    }

    /**
     * Current/locking read. REPEATABLE READ must not reuse a snapshot taken
     * before this worker acquired the claim.
     */
    private function completedCurrent(): bool
    {
        return DB::table('ark_authorization_backfills')
            ->where('key', self::MARKER)
            ->lockForUpdate()
            ->value('key') !== null;
    }

    /**
     * @return list<string>
     */
    public function capabilities(): array
    {
        return [
            ArkCapability::CannedJobsCreate->value,
            ArkCapability::CannedJobsManage->value,
            ArkCapability::CannedJobsPricing->value,
        ];
    }

    private function claimOrObserveCompletion(): bool
    {
        $deadline = microtime(true) + self::CLAIM_WAIT_SECONDS;

        while (microtime(true) < $deadline) {
            if ($this->completed()) {
                return false;
            }

            try {
                DatabaseDialect::withSavepoint(function () {
                    DB::table('ark_authorization_backfills')->insert([
                        'key' => self::CLAIM,
                        'completed_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });

                return true;
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->transactionStillActive()) {
                    throw $exception;
                }

                usleep(20_000);
            } catch (QueryException $exception) {
                if (! $this->transactionStillActive() || $this->causedByDeadlock($exception) || ! $this->isRetryableContention($exception)) {
                    throw $exception;
                }

                usleep(20_000);
            }
        }

        if ($this->completedCurrent()) {
            return false;
        }

        throw new RuntimeException('Timed out waiting to serialize the canned-job authorization backfill.');
    }

    private function releaseClaim(): void
    {
        DB::table('ark_authorization_backfills')->where('key', self::CLAIM)->delete();
    }

    private function isRetryableContention(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['HY000', '23000'], true)
            || in_array($driverCode, [1205, 3572], true)
            || str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked');
    }

    private function causedByDeadlock(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '40001' || $driverCode === 1213;
    }

    private function transactionStillActive(): bool
    {
        $pdo = DB::connection()->getPdo();

        return $pdo->inTransaction();
    }

    private function forgetPermissionCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
