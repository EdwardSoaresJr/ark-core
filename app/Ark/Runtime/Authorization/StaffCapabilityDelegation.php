<?php

namespace App\Ark\Runtime\Authorization;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Individual canned-job extras on existing Staff members. Role-default writes
 * are out of Phase 1a.
 */
final class StaffCapabilityDelegation
{
    /**
     * @return list<string>
     */
    public function allowlist(): array
    {
        return [
            ArkCapability::CannedJobsCreate->value,
            ArkCapability::CannedJobsManage->value,
            ArkCapability::CannedJobsPricing->value,
        ];
    }

    /**
     * @return array{
     *     inherited: list<string>,
     *     direct: list<string>,
     *     inherited_labels: list<array{value: string, label: string}>,
     *     extras: list<array{value: string, label: string, inherited: bool, direct: bool}>
     * }
     */
    public function snapshot(User $user): array
    {
        $inherited = $user->getPermissionsViaRoles()
            ->pluck('name')
            ->unique()
            ->values();
        $direct = $user->getDirectPermissions()
            ->pluck('name')
            ->unique()
            ->values();

        $labels = $this->cannedJobLabels();

        $extras = [];
        foreach ($this->allowlist() as $capability) {
            $extras[] = [
                'value' => $capability,
                'label' => $labels[$capability],
                'inherited' => $inherited->contains($capability),
                'direct' => $direct->contains($capability),
            ];
        }

        return [
            'inherited' => $inherited->all(),
            'direct' => $direct->all(),
            'inherited_labels' => $this->inheritedLabels($user, $inherited),
            'extras' => $extras,
        ];
    }

    /**
     * @param  list<string>  $requested
     */
    public function apply(User $actor, User $target, array $requested): void
    {
        abort_unless($actor->can(ArkCapability::SettingsManage->value), 403);
        abort_unless($actor->can(ArkCapability::StaffManage->value), 403);
        abort_if($actor->is($target), 403);

        $requested = array_values(array_unique(array_filter($requested, fn (mixed $value): bool => is_string($value) && $value !== '')));

        foreach ($requested as $capability) {
            if (! in_array($capability, $this->allowlist(), true)) {
                abort(403);
            }
        }

        foreach ($this->allowlist() as $capability) {
            $wantsDirect = in_array($capability, $requested, true);
            $hasDirect = $target->hasDirectPermission($capability);

            if ($wantsDirect === $hasDirect) {
                continue;
            }

            if (! $actor->can($capability)) {
                abort(403);
            }

            if ($wantsDirect) {
                $target->givePermissionTo($capability);
            } else {
                $target->revokePermissionTo($capability);
            }
        }

        $target->unsetRelation('permissions')->unsetRelation('roles');
    }

    /**
     * @param  Collection<int, string>  $inherited
     * @return list<array{value: string, label: string}>
     */
    private function inheritedLabels(User $user, Collection $inherited): array
    {
        $user->loadMissing('roles.permissions');
        $labels = [];

        foreach ($user->roles as $role) {
            $roleLabel = ArkRole::tryFrom($role->name)?->label() ?? $role->name;

            foreach ($role->permissions as $permission) {
                if (! $inherited->contains($permission->name)) {
                    continue;
                }

                $labels[] = [
                    'value' => $permission->name,
                    'label' => $this->capabilityLabel($permission->name).' ('.$roleLabel.')',
                ];
            }
        }

        $inheritsCannedJobs = collect($this->allowlist())->contains(
            fn (string $capability): bool => $inherited->contains($capability),
        );

        if (! $inheritsCannedJobs) {
            $labels[] = [
                'value' => 'canned_jobs.none',
                'label' => 'Canned jobs: none from role',
            ];
        }

        return $labels;
    }

    /**
     * @return array<string, string>
     */
    public function cannedJobLabels(): array
    {
        return [
            ArkCapability::CannedJobsCreate->value => 'Create canned jobs',
            ArkCapability::CannedJobsManage->value => 'Manage existing canned jobs',
            ArkCapability::CannedJobsPricing->value => 'Manage canned job pricing',
        ];
    }

    public function capabilityLabel(string $capability): string
    {
        return $this->cannedJobLabels()[$capability] ?? str_replace(['_', '.'], [' ', ' '], $capability);
    }
}
