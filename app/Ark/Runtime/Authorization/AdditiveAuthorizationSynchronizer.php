<?php

namespace App\Ark\Runtime\Authorization;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Deploy-safe authorization sync: create missing capability rows and add only
 * missing default role grants. Never revokes, never syncPermissions(), and never
 * auto-grants permanent purge review/execute.
 */
final class AdditiveAuthorizationSynchronizer
{
    public const GUARD = 'web';

    /** @var list<string> */
    public const NEVER_AUTO_GRANT = [
        ArkCapability::CommunicationsReviewPurge->value,
        ArkCapability::CommunicationsExecutePurge->value,
    ];

    /**
     * @return array{
     *     permissions_created: list<string>,
     *     grants_added: list<string>,
     *     grants_skipped_deny: list<string>,
     *     grants_skipped_elevated: list<string>,
     *     dry_run: bool
     * }
     */
    public function sync(bool $dryRun = false): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $created = [];
        $grantsAdded = [];
        $skippedDeny = [];
        $skippedElevated = [];

        $permissions = [];
        foreach (ArkCapability::cases() as $capability) {
            try {
                $permissions[$capability->value] = Permission::findByName($capability->value, self::GUARD);
            } catch (PermissionDoesNotExist) {
                if (! $dryRun) {
                    $permissions[$capability->value] = Permission::create([
                        'name' => $capability->value,
                        'guard_name' => self::GUARD,
                    ]);
                } else {
                    $permissions[$capability->value] = null;
                }
                $created[] = $capability->value;
            }
        }

        $roleDefaults = config('ark-permissions.roles', []);
        $denies = $this->denyMap();

        foreach (ArkRole::cases() as $arkRole) {
            $role = $dryRun
                ? Role::query()->where('name', $arkRole->value)->where('guard_name', self::GUARD)->first()
                : Role::findOrCreate($arkRole->value, self::GUARD);
            $defaults = $roleDefaults[$arkRole->value] ?? [];

            foreach ($defaults as $capability) {
                if (in_array($capability, self::NEVER_AUTO_GRANT, true)) {
                    $skippedElevated[] = $arkRole->value.':'.$capability;

                    continue;
                }

                if (isset($denies[$arkRole->value][$capability])) {
                    $skippedDeny[] = $arkRole->value.':'.$capability;

                    continue;
                }

                if ($role !== null && $this->roleHasPermission($role, $capability)) {
                    continue;
                }

                if (! $dryRun) {
                    $permission = $permissions[$capability] ?? null;
                    if ($permission === null) {
                        $permission = Permission::findOrCreate($capability, self::GUARD);
                        $permissions[$capability] = $permission;
                    }
                    $role->givePermissionTo($permission);
                }

                $grantsAdded[] = $arkRole->value.':'.$capability;
            }
        }

        // Belt-and-suspenders: never leave elevated purge caps on roles via this path,
        // even if someone adds them to config/ark-permissions.php later.
        foreach (self::NEVER_AUTO_GRANT as $elevated) {
            foreach (ArkRole::cases() as $arkRole) {
                if (in_array($elevated, $roleDefaults[$arkRole->value] ?? [], true)) {
                    $skippedElevated[] = $arkRole->value.':'.$elevated;
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [
            'permissions_created' => $created,
            'grants_added' => $grantsAdded,
            'grants_skipped_deny' => $skippedDeny,
            'grants_skipped_elevated' => array_values(array_unique($skippedElevated)),
            'dry_run' => $dryRun,
        ];
    }

    private function roleHasPermission(Role $role, string $capability): bool
    {
        try {
            return $role->hasPermissionTo($capability);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    /**
     * @return array<string, array<string, true>>
     */
    private function denyMap(): array
    {
        if (! Schema::hasTable('ark_role_permission_denies')) {
            return [];
        }

        $map = [];
        foreach (DB::table('ark_role_permission_denies')->get(['role', 'permission']) as $row) {
            $map[(string) $row->role][(string) $row->permission] = true;
        }

        return $map;
    }
}
