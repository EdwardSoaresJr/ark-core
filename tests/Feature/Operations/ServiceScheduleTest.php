<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentConflictDetector;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Scheduling\ServiceOperationMode;
use App\Ark\Operations\Scheduling\ServiceTruck;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Today\Surface\TodayProjectionBuilder;
use App\Ark\Operations\Workstations\Workstation;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update([
        'appointments_enabled' => true,
        'shop_timezone' => 'America/Denver',
        'service_operation_mode' => ServiceOperationMode::Shop->value,
        'service_travel_buffer_minutes' => 0,
    ]);
    ShopSettings::forgetCurrent();
    Carbon::setTestNow(Carbon::parse('2026-09-15 08:00:00', 'America/Denver'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function serviceScheduleCustomer(string $phone): Customer
{
    return Customer::query()->create([
        'first_name' => 'Service',
        'last_name' => $phone,
        'phone' => $phone,
    ]);
}

test('an existing shop stays on bays with nothing to configure', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();

    expect(ShopSettings::current()->serviceOperationMode())->toBe(ServiceOperationMode::Shop);

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($board['service_schedule']['mode'])->toBe('shop')
        ->and($board['service_schedule']['views'])->toBe(['bays'])
        ->and($board['service_schedule']['show_bays'])->toBeTrue();

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Service Schedule')
        ->assertDontSee('Today\'s route')
        ->assertDontSee('Add truck');

    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $this->actingAs($admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'service-operations']))
        ->assertOk()
        ->assertSee('Service Operations')
        ->assertSee('Traditional bay shop');
});

test('solo mobile shows the route and hides bay controls', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::SoloMobile->value]);
    ShopSettings::forgetCurrent();

    $customer = serviceScheduleCustomer('5550103001');
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'concern' => 'Mobile brakes',
        'status' => AppointmentStatus::Scheduled,
        'service_location_type' => 'customer_site',
        'service_address' => ['line1' => '12 Oak St', 'city' => 'Denver'],
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Service Schedule')
        ->assertSee('Mobile brakes')
        ->assertSee('12 Oak St')
        ->assertDontSee('No bays are configured for scheduled work.');
});

test('fleet defaults to trucks and hybrid can switch views', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Fleet->value]);
    ShopSettings::forgetCurrent();

    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Truck 1')
        ->assertSee('schedule_view=appointments', false);

    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Hybrid->value]);
    ShopSettings::forgetCurrent();

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('schedule_view=bays', false)
        ->assertSee('schedule_view=trucks', false)
        ->assertSee('schedule_view=appointments', false);

    expect($truck->id)->toBeGreaterThan(0);
});

test('adding a truck does not create a location, and a truck conflict is refused', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $locations = Workstation::query()->count();

    $this->actingAs($admin)
        ->post(route('operations.settings.shop.service-trucks.store'), ['name' => 'Van 2'])
        ->assertRedirect();

    expect(Workstation::query()->count())->toBe($locations);

    $truck = ServiceTruck::query()->where('name', 'Van 2')->firstOrFail();
    $customer = serviceScheduleCustomer('5550103002');
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'service_truck_id' => $truck->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:30')->utc(),
        'concern' => 'First stop',
        'status' => AppointmentStatus::Scheduled,
    ]);

    expect(fn () => app(AppointmentConflictDetector::class)->assertTruckAndBlocks(
        ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        ShopDisplayTimezone::parseLocal('2026-09-15 11:00')->utc(),
        null,
        null,
        $truck->id,
    ))->toThrow(ValidationException::class);
});

test('travel buffer refuses a stop that starts too soon after the previous one', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_travel_buffer_minutes' => 30]);
    ShopSettings::forgetCurrent();

    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck buffer',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $customer = serviceScheduleCustomer('5550103003');
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'service_truck_id' => $truck->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'concern' => 'Morning stop',
        'status' => AppointmentStatus::Scheduled,
    ]);

    expect(fn () => app(AppointmentConflictDetector::class)->assertTruckAndBlocks(
        ShopDisplayTimezone::parseLocal('2026-09-15 10:15')->utc(),
        ShopDisplayTimezone::parseLocal('2026-09-15 11:00')->utc(),
        null,
        null,
        $truck->id,
    ))->toThrow(ValidationException::class);

    app(AppointmentConflictDetector::class)->assertTruckAndBlocks(
        ShopDisplayTimezone::parseLocal('2026-09-15 10:30')->utc(),
        ShopDisplayTimezone::parseLocal('2026-09-15 11:30')->utc(),
        null,
        null,
        $truck->id,
    );
});
