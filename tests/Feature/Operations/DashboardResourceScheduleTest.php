<?php

use App\Ark\Operations\Scheduling\DashboardResourceSchedule;
use App\Ark\Operations\Scheduling\ServiceOperationMode;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Today\Surface\TodayProjectionBuilder;
use App\Ark\Operations\Workstations\Workstation;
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
        ->and($board['service_schedule']['rows'][0]['name'])->toBe('Alignment rack');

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
