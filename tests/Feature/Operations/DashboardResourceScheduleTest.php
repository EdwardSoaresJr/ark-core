<?php

use App\Ark\Operations\Scheduling\DashboardResourceSchedule;
use App\Ark\Operations\Scheduling\ScheduleBlock;
use App\Ark\Operations\Scheduling\ServiceOperationMode;
use App\Ark\Operations\Scheduling\ServiceTruck;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Today\Surface\TodayProjectionBuilder;
use App\Ark\Operations\Workstations\Workstation;
use App\Ark\Runtime\Authorization\ArkRole;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    ShopSettings::current()->update([
        'appointments_enabled' => true,
        'shop_timezone' => 'America/Denver',
        'service_operation_mode' => ServiceOperationMode::Shop->value,
        'dashboard_schedule' => null,
    ]);
    ShopSettings::forgetCurrent();
    $this->seed(ArkAuthorizationSeeder::class);
    Workstation::query()->update(['accepts_scheduled_work' => false]);
    Carbon::setTestNow(Carbon::parse('2026-09-15 10:00:00', 'America/Denver'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('a bay-only shop titles the card Bay Schedule and omits tabs', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;

    expect($board['service_schedule']['title'])->toBe('Bay Schedule')
        ->and($board['service_schedule']['show_tabs'])->toBeFalse()
        ->and($board['bays']['rows'][0]['vehicle'])->toBe('')
        ->and($board['bays']['rows'][0]['status'])->toBe('Available')
        ->and($board['bays']['next_opening'])->toBe('Open now: Bay 1');

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Bay Schedule')
        ->assertDontSee('Available · Available')
        ->assertSee('View schedule');
});

test('an owner can save visible groups and the dashboard uses the default view', function (): void {
    $owner = actingAsLearnCurrentAdvisor();
    DashboardResourceSchedule::save([
        'default_view' => 'custom',
        'groups' => [
            ['key' => 'bays', 'kind' => 'bays', 'label' => 'Bays', 'visible' => true, 'order' => 20],
            ['key' => 'custom', 'kind' => 'custom', 'label' => 'Racks', 'visible' => true, 'order' => 10, 'resources' => [['name' => 'Alignment rack']]],
        ],
    ]);

    $saved = DashboardResourceSchedule::current();
    expect($saved['default_view'])->toBe('custom')
        ->and($saved['groups'][0]['label'])->toBe('Racks');

    $board = app(TodayProjectionBuilder::class)->forUser($owner)->todayBoard;
    expect($board['service_schedule']['title'])->toBe('Resource Schedule')
        ->and($board['service_schedule']['show_tabs'])->toBeTrue()
        ->and($board['service_schedule']['view'])->toBe('custom')
        ->and($board['service_schedule']['rows'][0]['name'])->toBe('Alignment rack')
        ->and($board['service_schedule']['rows'][0]['status'])->toBe('No appointment is linked to this resource');

    $this->actingAs($owner)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Resource Schedule')
        ->assertSee('Alignment rack')
        ->assertSee('Racks');
});

test('hiding every group leaves a graceful empty schedule', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    DashboardResourceSchedule::save([
        'default_view' => 'bays',
        'groups' => [
            ['key' => 'bays', 'kind' => 'bays', 'label' => 'Bays', 'visible' => false, 'order' => 10],
        ],
    ]);

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($board['service_schedule']['title'])->toBe('Resource Schedule')
        ->and($board['service_schedule']['groups'])->toBe([])
        ->and($board['service_schedule']['empty'])->toBe('No schedule resources are configured for this shop.');
});

test('a technician cannot change the dashboard schedule settings', function (): void {
    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);

    $this->actingAs($technician)
        ->patch(route('operations.settings.shop.dashboard-schedule.update'), [
            'default_view' => 'bays',
            'groups' => [
                ['key' => 'bays', 'kind' => 'bays', 'label' => 'Bays', 'visible' => 1, 'order' => 10],
            ],
        ])
        ->assertRedirect();

    expect(ShopSettings::current()->dashboard_schedule)->toBeNull();
});

test('an owner can persist the dashboard schedule through shop settings', function (): void {
    $owner = actingAsLearnCurrentStaff(ArkRole::Admin);

    $this->actingAs($owner)
        ->patch(route('operations.settings.shop.dashboard-schedule.update'), [
            'default_view' => 'custom',
            'groups' => [
                ['key' => 'bays', 'kind' => 'bays', 'label' => 'Bays', 'visible' => 0, 'order' => 20],
                ['key' => 'custom', 'kind' => 'custom', 'label' => 'Racks', 'visible' => 1, 'order' => 10],
            ],
            'custom_resources' => "Alignment rack\nTire machine",
        ])
        ->assertRedirect();

    ShopSettings::forgetCurrent();
    $saved = DashboardResourceSchedule::current();
    expect($saved['default_view'])->toBe('custom')
        ->and($saved['groups'][0]['label'])->toBe('Racks')
        ->and($saved['groups'][0]['resources'])->toHaveCount(2);
});

test('a bay block is shown on the dashboard and does not mark the bay available while blocked', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $bay = Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    ScheduleBlock::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'resource_type' => 'bay',
        'resource_id' => $bay->id,
        'starts_at' => Carbon::parse('2026-09-15 09:30:00', 'America/Denver')->utc(),
        'ends_at' => Carbon::parse('2026-09-15 10:30:00', 'America/Denver')->utc(),
        'reason' => 'Bay wash',
    ]);

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    $kinds = array_column($board['bays']['rows'][0]['blocks'], 'kind');

    expect($board['bays']['rows'][0]['status'])->toBe('Unavailable')
        ->and($kinds)->toContain('block');

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Bay wash');
});

test('a mobile-only shop titles the card and a hybrid shop shows resource tabs', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::SoloMobile->value]);
    ShopSettings::forgetCurrent();
    ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Van 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $mobile = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($mobile['service_schedule']['title'])->toBe('Appointment Schedule')
        ->and($mobile['service_schedule']['show_tabs'])->toBeFalse();

    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Hybrid->value]);
    ShopSettings::forgetCurrent();
    Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $hybrid = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($hybrid['service_schedule']['title'])->toBe('Resource Schedule')
        ->and($hybrid['service_schedule']['show_tabs'])->toBeTrue()
        ->and($hybrid['service_schedule']['groups'])->not->toBeEmpty();
});

test('after hours the bay status is closed', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    Carbon::setTestNow(Carbon::parse('2026-09-15 19:00:00', 'America/Denver'));

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($board['bays']['rows'][0]['status'])->toBe('Closed')
        ->and($board['bays']['next_opening'])->toBe('The shop is closed for today.');
});
