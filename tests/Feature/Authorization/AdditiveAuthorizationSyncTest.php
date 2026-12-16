<?php

use App\Ark\Runtime\Authorization\AdditiveAuthorizationSynchronizer;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function clearAuthorizationTables(): void
{
    $tableNames = config('permission.table_names');
    DB::table($tableNames['role_has_permissions'])->delete();
    DB::table($tableNames['model_has_roles'])->delete();
    DB::table($tableNames['model_has_permissions'])->delete();
    DB::table($tableNames['roles'])->delete();
    DB::table($tableNames['permissions'])->delete();
    if (Schema::hasTable('ark_role_permission_denies')) {
        DB::table('ark_role_permission_denies')->delete();
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

test('additive sync creates missing capabilities and default grants on a fresh tenant', function (): void {
    clearAuthorizationTables();

    $summary = app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($summary['permissions_created'])->toContain(ArkCapability::CommunicationsSoftDelete->value)
        ->and($summary['permissions_created'])->toContain(ArkCapability::CannedJobsCreate->value)
        ->and($summary['grants_added'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CannedJobsCreate->value)
        ->and($summary['grants_added'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CannedJobsManage->value)
        ->and($summary['grants_added'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CannedJobsPricing->value)
        ->and($summary['grants_added'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CommunicationsSoftDelete->value)
        ->and($summary['grants_added'])->toContain(ArkRole::Technician->value.':'.ArkCapability::CommunicationsInternalView->value)
        ->and($summary['grants_added'])->toContain(ArkRole::Technician->value.':'.ArkCapability::CommunicationsCollaborate->value);

    $admin = Role::findByName(ArkRole::Admin->value, 'web');
    expect($admin->hasPermissionTo(ArkCapability::CommunicationsSoftDelete->value))->toBeTrue()
        ->and($admin->hasPermissionTo(ArkCapability::CommunicationsReviewPurge->value))->toBeFalse()
        ->and($admin->hasPermissionTo(ArkCapability::CommunicationsExecutePurge->value))->toBeFalse();

    $tech = Role::findByName(ArkRole::Technician->value, 'web');
    expect($tech->hasPermissionTo(ArkCapability::CommunicationsInternalView->value))->toBeTrue()
        ->and($tech->hasPermissionTo(ArkCapability::CommunicationsCollaborate->value))->toBeTrue()
        ->and($tech->hasPermissionTo(ArkCapability::CommunicationsInternalManage->value))->toBeFalse();
});

test('additive sync is idempotent and never uses wholesale syncPermissions', function (): void {
    app(AdditiveAuthorizationSynchronizer::class)->sync();
    $admin = Role::findByName(ArkRole::Admin->value, 'web');
    $admin->givePermissionTo(Permission::findOrCreate('custom.shop.grant', 'web'));

    $second = app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($second['permissions_created'])->toBe([])
        ->and($second['grants_added'])->toBe([])
        ->and($admin->fresh()->hasPermissionTo('custom.shop.grant'))->toBeTrue();
});

test('additive sync preserves user-specific grants', function (): void {
    app(AdditiveAuthorizationSynchronizer::class)->sync();
    $user = User::factory()->create();
    $user->givePermissionTo(ArkCapability::CommunicationsSoftDelete->value);

    app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($user->fresh()->hasPermissionTo(ArkCapability::CommunicationsSoftDelete->value))->toBeTrue();
});

test('additive sync honors ark_role_permission_denies instead of restoring removed defaults', function (): void {
    app(AdditiveAuthorizationSynchronizer::class)->sync();
    $admin = Role::findByName(ArkRole::Admin->value, 'web');
    $admin->revokePermissionTo(ArkCapability::CommunicationsSoftDelete->value);

    DB::table('ark_role_permission_denies')->insert([
        'role' => ArkRole::Admin->value,
        'permission' => ArkCapability::CommunicationsSoftDelete->value,
        'reason' => 'shop intentionally removed soft delete from admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $summary = app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($summary['grants_skipped_deny'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CommunicationsSoftDelete->value)
        ->and($admin->fresh()->hasPermissionTo(ArkCapability::CommunicationsSoftDelete->value))->toBeFalse();
});

test('without a deny row, additive sync re-adds a missing default grant', function (): void {
    app(AdditiveAuthorizationSynchronizer::class)->sync();
    $admin = Role::findByName(ArkRole::Admin->value, 'web');
    $admin->revokePermissionTo(ArkCapability::CommunicationsSoftDelete->value);

    $summary = app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($summary['grants_added'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CommunicationsSoftDelete->value)
        ->and($admin->fresh()->hasPermissionTo(ArkCapability::CommunicationsSoftDelete->value))->toBeTrue();
});

test('purge review and execute are never auto-granted even when forced into role defaults', function (): void {
    config([
        'ark-permissions.roles.'.ArkRole::Admin->value => array_merge(
            config('ark-permissions.roles.'.ArkRole::Admin->value),
            [
                ArkCapability::CommunicationsReviewPurge->value,
                ArkCapability::CommunicationsExecutePurge->value,
            ],
        ),
    ]);

    $summary = app(AdditiveAuthorizationSynchronizer::class)->sync();
    $admin = Role::findByName(ArkRole::Admin->value, 'web');

    expect($summary['grants_skipped_elevated'])->not->toBeEmpty()
        ->and($admin->hasPermissionTo(ArkCapability::CommunicationsReviewPurge->value))->toBeFalse()
        ->and($admin->hasPermissionTo(ArkCapability::CommunicationsExecutePurge->value))->toBeFalse()
        ->and($summary['grants_added'])->not->toContain(ArkRole::Admin->value.':'.ArkCapability::CommunicationsReviewPurge->value)
        ->and($summary['grants_added'])->not->toContain(ArkRole::Admin->value.':'.ArkCapability::CommunicationsExecutePurge->value);
});

test('artisan command reports an audit-friendly summary', function (): void {
    $exit = Artisan::call('ark:authorization-sync-additive');
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('authorization_sync=applied')
        ->and($output)->toContain('permissions_created=')
        ->and($output)->toContain('grants_added=');
});

test('dry-run does not write permissions or grants', function (): void {
    clearAuthorizationTables();
    $beforePermissions = Permission::query()->count();
    $beforeRoles = Role::query()->count();

    Artisan::call('ark:authorization-sync-additive', ['--dry-run' => true]);

    expect(Permission::query()->count())->toBe($beforePermissions)
        ->and(Role::query()->count())->toBe($beforeRoles)
        ->and(Role::query()->where('name', ArkRole::Admin->value)->exists())->toBeFalse();
});

test('full ArkAuthorizationSeeder remains available for fresh installs and still omits elevated purge', function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $admin = Role::findByName(ArkRole::Admin->value, 'web');

    expect($admin->hasPermissionTo(ArkCapability::CommunicationsSoftDelete->value))->toBeTrue()
        ->and($admin->hasPermissionTo(ArkCapability::CommunicationsReviewPurge->value))->toBeFalse()
        ->and($admin->hasPermissionTo(ArkCapability::CommunicationsExecutePurge->value))->toBeFalse();
});
