<?php

namespace App\Ark\Runtime\Authorization;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * One-shot SettingsManage catalog-author backfill. Later deploys must not
 * scan settings.manage holders again.
 */
final class CannedJobsAuthorizationBackfill
{
    public const MARKER = 'canned_jobs.v1';

    /**
     * @return array{ran: bool, users_granted: int, already_complete: bool}
     */
    public function run(): array
    {
        if (! Schema::hasTable('ark_authorization_backfills')) {
            return ['ran' => false, 'users_granted' => 0, 'already_complete' => false];
        }

        if ($this->completed()) {
            return ['ran' => false, 'users_granted' => 0, 'already_complete' => true];
        }

        app(AdditiveAuthorizationSynchronizer::class)->sync();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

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

        DB::table('ark_authorization_backfills')->insert([
            'key' => self::MARKER,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['ran' => true, 'users_granted' => $granted, 'already_complete' => false];
    }

    public function completed(): bool
    {
        if (! Schema::hasTable('ark_authorization_backfills')) {
            return false;
        }

        return DB::table('ark_authorization_backfills')->where('key', self::MARKER)->exists();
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
}
