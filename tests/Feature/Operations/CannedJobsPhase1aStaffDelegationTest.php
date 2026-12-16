<?php

use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Runtime\Authorization\AdditiveAuthorizationSynchronizer;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('staff additional permissions show inherited and direct canned job grants', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $advisor->givePermissionTo(ArkCapability::CannedJobsCreate->value);

    User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'staff']))
        ->assertOk()
        ->assertSee('Additional permissions')
        ->assertSee('Create canned jobs')
        ->assertSee('Included with role')
        ->assertSee('Canned jobs: none from role');
});

test('staff manager can grant create to another advisor', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($admin)
        ->patch(route('operations.settings.staff.update', $advisor), [
            'name' => $advisor->name,
            'email' => $advisor->email,
            'roles' => [ArkRole::Advisor->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertRedirect();

    expect($advisor->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value))->toBeTrue()
        ->and($advisor->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeFalse();
});

test('actor cannot grant extras to self or grant a capability they do not hold', function (): void {
    $manager = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $manager->givePermissionTo([
        ArkCapability::SettingsManage->value,
        ArkCapability::StaffManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($manager)
        ->patch(route('operations.settings.staff.update', $manager), [
            'name' => $manager->name,
            'email' => $manager->email,
            'roles' => [ArkRole::Advisor->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('operations.settings.staff.update', $advisor), [
            'name' => $advisor->name,
            'email' => $advisor->email,
            'roles' => [ArkRole::Advisor->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::CannedJobsPricing->value],
        ])
        ->assertForbidden();

    expect($advisor->fresh()->can(ArkCapability::CannedJobsPricing->value))->toBeFalse();
});

test('forged non allowlisted extras are rejected', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($admin)
        ->patch(route('operations.settings.staff.update', $advisor), [
            'name' => $advisor->name,
            'email' => $advisor->email,
            'roles' => [ArkRole::Advisor->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::SettingsManage->value],
        ])
        ->assertForbidden();

    expect($advisor->fresh()->can(ArkCapability::SettingsManage->value))->toBeFalse();
});

test('inherited admin catalog caps cannot be removed through extras', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $other = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($admin)
        ->patch(route('operations.settings.staff.update', $other), [
            'name' => $other->name,
            'email' => $other->email,
            'roles' => [ArkRole::Admin->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [],
        ])
        ->assertRedirect();

    expect($other->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeTrue();
});

test('non admin staff manager cannot invite or promote admin including self', function (): void {
    $manager = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $manager->givePermissionTo([
        ArkCapability::SettingsManage->value,
        ArkCapability::StaffManage->value,
    ]);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($manager)
        ->post(route('operations.settings.staff.store'), [
            'name' => 'Would be admin',
            'email' => 'would-admin@ark.test',
            'roles' => [ArkRole::Admin->value],
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('operations.settings.staff.update', $advisor), [
            'name' => $advisor->name,
            'email' => $advisor->email,
            'roles' => [ArkRole::Admin->value],
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('operations.settings.staff.update', $manager), [
            'name' => $manager->name,
            'email' => $manager->email,
            'roles' => [ArkRole::Admin->value, ArkRole::Advisor->value],
        ])
        ->assertForbidden();

    expect(User::query()->where('email', 'would-admin@ark.test')->exists())->toBeFalse()
        ->and($advisor->fresh()->hasRole(ArkRole::Admin->value))->toBeFalse()
        ->and($manager->fresh()->hasRole(ArkRole::Admin->value))->toBeFalse();
});

test('admin can still invite a second admin', function (): void {
    usePlatformPortalMail();
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($admin)
        ->post(route('operations.settings.staff.store'), [
            'name' => 'Second Admin',
            'email' => 'second-admin@ark.test',
            'roles' => [ArkRole::Admin->value],
        ])
        ->assertRedirect();

    expect(User::query()->where('email', 'second-admin@ark.test')->firstOrFail()->hasRole(ArkRole::Admin->value))->toBeTrue();
});

test('role default mutation is not a phase 1a route and does not change role permissions', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $role = Role::findByName(ArkRole::Advisor->value, 'web');
    $before = $role->permissions()->pluck('name')->sort()->values()->all();

    $this->actingAs($admin)
        ->post('/app/settings/staff/role-defaults', [
            'role' => ArkRole::Advisor->value,
            'permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertNotFound();

    expect($role->fresh()->permissions()->pluck('name')->sort()->values()->all())->toBe($before);
});

test('one shot backfill grants catalog caps to direct settings holders and does not restore later revokes', function (): void {
    DB::table('ark_authorization_backfills')->delete();

    $settingsAuthor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $settingsAuthor->givePermissionTo(ArkCapability::SettingsManage->value);
    $plainAdvisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $first = app(CannedJobsAuthorizationBackfill::class)->run();
    expect($first['ran'])->toBeTrue()
        ->and($settingsAuthor->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeTrue()
        ->and($settingsAuthor->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeTrue()
        ->and($settingsAuthor->fresh()->can(ArkCapability::CannedJobsPricing->value))->toBeTrue()
        ->and($plainAdvisor->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse();

    $settingsAuthor->revokePermissionTo(ArkCapability::CannedJobsCreate->value);
    $settingsAuthor->revokePermissionTo(ArkCapability::CannedJobsManage->value);
    $settingsAuthor->revokePermissionTo(ArkCapability::CannedJobsPricing->value);

    $second = app(CannedJobsAuthorizationBackfill::class)->run();
    app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($second['already_complete'])->toBeTrue()
        ->and($settingsAuthor->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse()
        ->and($settingsAuthor->fresh()->can(ArkCapability::SettingsManage->value))->toBeTrue();
});

test('additive sync honors an existing canned job deny row', function (): void {
    $adminRole = Role::findByName(ArkRole::Admin->value, 'web');
    $adminRole->revokePermissionTo(ArkCapability::CannedJobsManage->value);
    DB::table('ark_role_permission_denies')->insert([
        'role' => ArkRole::Admin->value,
        'permission' => ArkCapability::CannedJobsManage->value,
        'reason' => 'shop removed manage',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $summary = app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($summary['grants_skipped_deny'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CannedJobsManage->value)
        ->and($adminRole->fresh()->hasPermissionTo(ArkCapability::CannedJobsManage->value))->toBeFalse();
});

test('shop isolation: backfill markers stay on the current shop database', function (): void {
    expect(DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->exists())->toBeTrue();

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $advisor->givePermissionTo(ArkCapability::CannedJobsCreate->value);

    $original = config('database.default');
    config([
        'database.connections.tenant_b' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    $this->artisan('migrate', ['--database' => 'tenant_b', '--force' => true]);

    expect(DB::connection('tenant_b')->table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->exists())->toBeTrue()
        ->and(DB::connection($original)->table('ark_authorization_backfills')->count())->toBe(1)
        ->and($advisor->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value))->toBeTrue();
});

test('advisor without staff authority cannot post extras', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $other = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->patch(route('operations.settings.staff.update', $other), [
            'name' => $other->name,
            'email' => $other->email,
            'roles' => [ArkRole::Advisor->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertForbidden();

    expect($other->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse();
});

test('staff manager who receives create can grant create and the advisor cannot update', function (): void {
    $manager = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $manager->givePermissionTo([
        ArkCapability::SettingsManage->value,
        ArkCapability::StaffManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($manager)
        ->patch(route('operations.settings.staff.update', $advisor), [
            'name' => $advisor->name,
            'email' => $advisor->email,
            'roles' => [ArkRole::Advisor->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertRedirect();

    expect($advisor->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value))->toBeTrue();

    $template = WorkTemplate::query()->create([
        'title' => 'Delegated job',
        'position' => 1,
    ]);

    $this->actingAs($advisor->fresh())
        ->put(route('operations.canned-jobs.update', $template), [
            'title' => 'Hacked',
            'updated_at' => $template->updated_at?->toJSON(),
            'lock_version' => (int) ($template->lock_version ?? 1),
            'lines' => [['type' => 'labor', 'description' => 'x', 'quantity' => '1']],
        ])
        ->assertForbidden();
});

test('mixed advisor technician roles inherit the union and can still receive create extras', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $mixed = User::factory()->create();
    $mixed->assignRole([ArkRole::Advisor->value, ArkRole::Technician->value]);

    expect($mixed->can(ArkCapability::RepairOrdersManage->value))->toBeTrue()
        ->and($mixed->can(ArkCapability::CannedJobsCreate->value))->toBeFalse();

    $this->actingAs($admin)
        ->patch(route('operations.settings.staff.update', $mixed), [
            'name' => $mixed->name,
            'email' => $mixed->email,
            'roles' => [ArkRole::Advisor->value, ArkRole::Technician->value],
            'extra_permissions_submitted' => '1',
            'extra_permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertRedirect();

    expect($mixed->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeTrue()
        ->and($mixed->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeFalse();
});

test('non admin cannot remove admin from another user', function (): void {
    $manager = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $manager->givePermissionTo([
        ArkCapability::SettingsManage->value,
        ArkCapability::StaffManage->value,
    ]);
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($manager)
        ->patch(route('operations.settings.staff.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'roles' => [ArkRole::Advisor->value],
        ])
        ->assertForbidden();

    expect($admin->fresh()->hasRole(ArkRole::Admin->value))->toBeTrue();
});

test('last admin and master admin still cannot lose admin', function (): void {
    $master = User::factory()->create(['is_master_admin' => true])->assignRole(ArkRole::Admin->value);
    $other = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($master)
        ->from(route('operations.settings.shop.edit', ['section' => 'staff']))
        ->patch(route('operations.settings.staff.update', $master), [
            'name' => $master->name,
            'email' => $master->email,
            'roles' => [ArkRole::Advisor->value],
        ])
        ->assertRedirect(route('operations.settings.shop.edit', ['section' => 'staff']))
        ->assertSessionHasErrors('roles');

    $this->actingAs($other)
        ->from(route('operations.settings.shop.edit', ['section' => 'staff']))
        ->patch(route('operations.settings.staff.update', $master), [
            'name' => $master->name,
            'email' => $master->email,
            'roles' => [ArkRole::Advisor->value],
        ])
        ->assertRedirect(route('operations.settings.shop.edit', ['section' => 'staff']))
        ->assertSessionHasErrors('roles');

    expect($master->fresh()->hasRole(ArkRole::Admin->value))->toBeTrue();
});

test('staff manager with canned job create still cannot mutate role defaults', function (): void {
    $manager = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $manager->givePermissionTo([
        ArkCapability::SettingsManage->value,
        ArkCapability::StaffManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $role = Role::findByName(ArkRole::Advisor->value, 'web');
    $before = $role->permissions()->pluck('name')->sort()->values()->all();

    $this->actingAs($manager)
        ->post('/app/settings/staff/role-defaults', [
            'role' => ArkRole::Advisor->value,
            'permissions' => [ArkCapability::CannedJobsCreate->value],
        ])
        ->assertNotFound();

    expect($role->fresh()->permissions()->pluck('name')->sort()->values()->all())->toBe($before);
});

test('settings manage granted after the upgrade marker does not imply catalog write', function (): void {
    $later = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $later->givePermissionTo(ArkCapability::SettingsManage->value);

    app(CannedJobsAuthorizationBackfill::class)->run();
    app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($later->fresh()->can(ArkCapability::SettingsManage->value))->toBeTrue()
        ->and($later->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse()
        ->and($later->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeFalse()
        ->and($later->fresh()->can(ArkCapability::CannedJobsPricing->value))->toBeFalse();
});
