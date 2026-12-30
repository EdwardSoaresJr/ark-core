<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentConflictDetector;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Appointments\OperationalCapacityProjection;
use App\Ark\Operations\Appointments\SchedulingCapacityCalculator;
use App\Ark\Operations\Appointments\SchedulingHours;
use App\Ark\Operations\Appointments\SchedulingWorkspaceProjection;
use App\Ark\Operations\Appointments\WeekAllocate;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Scheduling\ScheduleBlock;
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
        'scheduling_hours' => SchedulingHours::defaultWeekly(),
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
        ->assertSee("At the customer's location")
        ->assertDontSee('Type unknown')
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

function serviceScheduleBay(string $name): Workstation
{
    return Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => $name,
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
}

test('a traditional shop keeps bay and technician week views and hides trucks', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    serviceScheduleBay('Bay 1');
    serviceScheduleBay('Bay 2');

    $week = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'week',
        'agenda',
        $advisor,
        false,
        null,
        WeekAllocate::Day,
    );

    expect(collect($week['allocate_options'])->pluck('label')->all())->toBe(['By day', 'Technicians', 'Bays']);

    $this->actingAs($advisor)
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'week']))
        ->assertOk()
        ->assertSee('Bays', false)
        ->assertDontSee('Trucks', false);
});

test('fleet day and week views show truck lanes and keep unassigned work visible', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Fleet->value]);
    ShopSettings::forgetCurrent();

    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $assigned = serviceScheduleCustomer('5550103011');
    $open = serviceScheduleCustomer('5550103012');
    Appointment::query()->create([
        'customer_id' => $assigned->id,
        'created_by_user_id' => $advisor->id,
        'service_truck_id' => $truck->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'concern' => 'Fleet brakes',
        'status' => AppointmentStatus::Scheduled,
    ]);
    Appointment::query()->create([
        'customer_id' => $open->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 11:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 12:00')->utc(),
        'concern' => 'Unassigned fleet stop',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $day = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'day',
        'agenda',
        $advisor,
    );
    $week = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'week',
        'agenda',
        $advisor,
        false,
        null,
        WeekAllocate::Truck,
    );

    expect(collect($day['chips'])->pluck('label')->all())->toContain('Truck 1', 'Unassigned')
        ->and(collect($day['chips'])->pluck('label')->all())->not->toContain('Bay 1')
        ->and(collect($week['allocate_options'])->pluck('label')->all())->toBe(['By day', 'Technicians', 'Trucks'])
        ->and(collect($week['week_allocation']['rows'])->pluck('label')->all())->toContain('Unassigned', 'Truck 1')
        ->and(collect($week['week_allocation']['rows'])->firstWhere('label', 'Truck 1')['week_count'])->toBe(1)
        ->and(collect($week['week_allocation']['rows'])->firstWhere('label', 'Truck 1')['labor_hours'])->toBe(1.0)
        ->and(collect($week['week_allocation']['rows'])->firstWhere('label', 'Unassigned')['week_count'])->toBe(1)
        ->and(collect($week['week_allocation']['rows'])->firstWhere('label', 'Unassigned')['labor_hours'])->toBe(1.0);

    $this->actingAs($advisor)
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'week', 'allocate' => 'truck']))
        ->assertOk()
        ->assertSee('Trucks', false)
        ->assertSee('Truck 1')
        ->assertSee('Unassigned')
        ->assertDontSee('>Bays<', false);
});

test('hybrid week views offer bays and trucks', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Hybrid->value]);
    ShopSettings::forgetCurrent();
    serviceScheduleBay('Bay 1');
    ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Hybrid truck',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $week = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'week',
        'agenda',
        $advisor,
    );

    expect(collect($week['allocate_options'])->pluck('label')->all())->toBe(['By day', 'Technicians', 'Bays', 'Trucks']);
});

test('solo mobile week views offer trucks and hide bays', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::SoloMobile->value]);
    ShopSettings::forgetCurrent();
    ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Solo van',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $week = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'week',
        'agenda',
        $advisor,
    );

    expect(collect($week['allocate_options'])->pluck('label')->all())->toBe(['By day', 'Technicians', 'Trucks']);
});

test('blocked time is chosen by bay truck or technician name', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $bay = serviceScheduleBay('Bay 1');
    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);

    $this->actingAs($admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'service-operations']))
        ->assertOk()
        ->assertSee('Name', false)
        ->assertSee('Bay 1')
        ->assertSee($technician->name)
        ->assertDontSee('Resource id');

    $this->actingAs($admin)
        ->post(route('operations.settings.shop.schedule-blocks.store'), [
            'resource_type' => 'bay',
            'resource_id' => $bay->id,
            'starts_at' => '2026-09-15T12:00',
            'ends_at' => '2026-09-15T13:00',
            'reason' => 'Bay wash',
        ])
        ->assertRedirect();

    $block = ScheduleBlock::query()->sole();
    expect($block->resourceLabel())->toBe('Bay 1');

    $this->actingAs($admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'service-operations']))
        ->assertOk()
        ->assertSee('Bay 1')
        ->assertSee('Bay wash');
});

test('appointments can be created rescheduled and canceled, overlap is refused, and a closed shop names the next opening', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Fleet->value]);
    ShopSettings::forgetCurrent();
    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $customer = serviceScheduleCustomer('5550103013');

    $this->actingAs($advisor)
        ->post(route('operations.appointments.store'), [
            'customer_id' => $customer->id,
            'advisor_user_id' => $advisor->id,
            'service_truck_id' => $truck->id,
            'starts_at' => '2026-09-15T09:00',
            'ends_at' => '2026-09-15T10:00',
            'concern' => 'Mobile inspection',
        ])
        ->assertRedirect();

    $appointment = Appointment::query()->sole();
    expect($appointment->service_truck_id)->toBe($truck->id);

    $this->actingAs($advisor)
        ->post(route('operations.appointments.store'), [
            'customer_id' => $customer->id,
            'advisor_user_id' => $advisor->id,
            'service_truck_id' => $truck->id,
            'starts_date' => '2026-09-15',
            'starts_time' => '14:00',
            'duration_minutes' => 30,
            'concern' => 'Afternoon mobile stop',
        ])
        ->assertRedirect();

    expect(Appointment::query()->count())->toBe(2);

    $this->actingAs($advisor)
        ->patch(route('operations.appointments.update', $appointment), [
            'customer_id' => $customer->id,
            'service_truck_id' => $truck->id,
            'starts_at' => '2026-09-15T10:00',
            'ends_at' => '2026-09-15T11:00',
            'concern' => 'Mobile inspection',
        ])
        ->assertRedirect();

    expect(ShopDisplayTimezone::present($appointment->fresh()->starts_at)->format('H:i'))->toBe('10:00');

    $this->actingAs($advisor)
        ->post(route('operations.appointments.store'), [
            'customer_id' => serviceScheduleCustomer('5550103014')->id,
            'advisor_user_id' => $advisor->id,
            'service_truck_id' => $truck->id,
            'starts_at' => '2026-09-15T10:30',
            'ends_at' => '2026-09-15T11:30',
            'concern' => 'Overlap stop',
        ])
        ->assertSessionHasErrors('service_truck_id');

    $this->actingAs($advisor)
        ->patch(route('operations.appointments.status', $appointment), [
            'status' => AppointmentStatus::Canceled->value,
        ])
        ->assertRedirect();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Canceled);

    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Shop->value]);
    ShopSettings::forgetCurrent();
    serviceScheduleBay('Bay 1');
    Carbon::setTestNow(Carbon::parse('2026-09-15 18:00:00', 'America/Denver'));
    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($board['bays']['next_opening'])->toBe('The shop is closed for today.');
});

test('two-bay and three-bay shops keep every bay on the dashboard', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    Workstation::query()->update(['accepts_scheduled_work' => false]);
    serviceScheduleBay('Bay 1');
    serviceScheduleBay('Bay 2');

    $two = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($two['bays']['configured'])->toBe(2)
        ->and(collect($two['bays']['rows'])->pluck('name')->all())->toBe(['Bay 1', 'Bay 2']);

    serviceScheduleBay('Bay 3');
    $three = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    expect($three['bays']['configured'])->toBe(3)
        ->and(collect($three['bays']['rows'])->pluck('name')->all())->toBe(['Bay 1', 'Bay 2', 'Bay 3']);
});

test('a fleet with trucks has a capacity figure and the dashboard lists the same appointments as the day board', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Fleet->value]);
    ShopSettings::forgetCurrent();

    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 2',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $assigned = serviceScheduleCustomer('5550103021');
    $open = serviceScheduleCustomer('5550103022');
    Appointment::query()->create([
        'customer_id' => $assigned->id,
        'created_by_user_id' => $advisor->id,
        'service_truck_id' => $truck->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'concern' => 'Fleet brakes',
        'status' => AppointmentStatus::Scheduled,
    ]);
    Appointment::query()->create([
        'customer_id' => $open->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 11:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 12:00')->utc(),
        'concern' => 'Unassigned fleet stop',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $snapshot = app(SchedulingCapacityCalculator::class)->forDay(Carbon::parse('2026-09-15', 'America/Denver'));
    $rail = app(OperationalCapacityProjection::class)->resolve(Carbon::parse('2026-09-15', 'America/Denver'), 'day');
    $day = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'day',
        'agenda',
        $advisor,
    );
    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;

    expect($snapshot->available)->toBeTrue()
        ->and($snapshot->baseCapacityHours)->toBe(18.0)
        ->and($snapshot->basisUsed)->toBe('trucks')
        ->and($rail['shop']['available'])->toBeTrue()
        ->and($rail['warnings'])->toBeEmpty()
        ->and(collect($day['cards'])->pluck('concern')->all())->toBe(['Fleet brakes', 'Unassigned fleet stop'])
        ->and(collect($board['appointments'])->pluck('service')->all())->toBe(['Fleet brakes', 'Unassigned fleet stop'])
        ->and(collect($board['service_schedule']['trucks'])->firstWhere('name', 'Truck 1')['stops'])->toHaveCount(1);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Fleet brakes')
        ->assertSee('Unassigned fleet stop')
        ->assertDontSee('No appointments are scheduled today.');

    $this->actingAs($advisor)
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']))
        ->assertOk()
        ->assertSee('18 hrs', false)
        ->assertDontSee('Capacity unavailable');
});

test('a truck shop with no trucks or technicians names what capacity is missing', function (): void {
    actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::SoloMobile->value]);
    ShopSettings::forgetCurrent();

    $rail = app(OperationalCapacityProjection::class)->resolve(Carbon::parse('2026-09-15', 'America/Denver'), 'day');

    expect($rail['shop']['available'])->toBeFalse()
        ->and($rail['warnings'][0] ?? '')->toContain('add trucks or technicians');
});

test('a two-bay dashboard lists the same appointment as the day board', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    Workstation::query()->update(['accepts_scheduled_work' => false]);
    $bay = serviceScheduleBay('Bay 1');
    serviceScheduleBay('Bay 2');
    $customer = serviceScheduleCustomer('5550103023');
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'workstation_id' => $bay->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'concern' => 'Bay 1 brakes',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $day = app(SchedulingWorkspaceProjection::class)->resolve(
        Carbon::parse('2026-09-15', 'America/Denver'),
        'day',
        'agenda',
        $advisor,
    );
    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;

    expect(collect($day['cards'])->pluck('concern')->all())->toBe(['Bay 1 brakes'])
        ->and(collect($board['appointments'])->pluck('service')->all())->toBe(['Bay 1 brakes']);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Bay 1 brakes')
        ->assertDontSee('No appointments are scheduled today.');
});

test('a hybrid dashboard keeps a truck stop off the unassigned bay row', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Hybrid->value]);
    ShopSettings::forgetCurrent();
    Workstation::query()->update(['accepts_scheduled_work' => false]);
    $bay = serviceScheduleBay('Bay 1');
    serviceScheduleBay('Bay 2');
    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $customer = serviceScheduleCustomer('5550103024');
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'workstation_id' => $bay->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'concern' => 'Hybrid bay job',
        'status' => AppointmentStatus::Scheduled,
    ]);
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'service_truck_id' => $truck->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 11:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 12:00')->utc(),
        'concern' => 'Hybrid truck stop',
        'status' => AppointmentStatus::Scheduled,
    ]);
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 13:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 14:00')->utc(),
        'concern' => 'Unassigned hybrid stop',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    $unassigned = collect($board['bays']['rows'])->firstWhere('unassigned', true);
    $truckStops = collect($board['service_schedule']['trucks'])->firstWhere('name', 'Truck 1')['stops'] ?? [];

    $unassignedStop = collect($board['service_schedule']['unassigned'] ?? [])->first();

    expect(collect($unassigned['blocks'] ?? [])->pluck('service')->all())->toBe(['Unassigned hybrid stop'])
        ->and(collect($truckStops)->pluck('service')->all())->toBe(['Hybrid truck stop'])
        ->and(collect($board['appointments'])->pluck('service')->all())->toBe([
            'Hybrid bay job',
            'Hybrid truck stop',
            'Unassigned hybrid stop',
        ])
        ->and($unassignedStop['type_label'] ?? null)->toBe('Scheduled');

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Hybrid bay job')
        ->assertSee('Unassigned hybrid stop')
        ->assertSee('Not assigned to a bay');

    $this->actingAs($advisor)
        ->get(route('operations.today', ['schedule_view' => 'trucks']))
        ->assertOk()
        ->assertSee('Hybrid truck stop')
        ->assertSee('Truck 1')
        ->assertSee('ark-shop-dashboard__track', false);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Scheduled')
        ->assertDontSee('Type unknown')
        ->assertSee('Assign');

    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);
    $this->actingAs($technician)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertDontSee('>Assign</button>', false);
});

test('dashboard assign stays on today and does not move the appointment', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);
    ShopSettings::current()->update(['service_operation_mode' => ServiceOperationMode::Hybrid->value]);
    ShopSettings::forgetCurrent();
    $bay = serviceScheduleBay('Bay 1');
    $customer = serviceScheduleCustomer('5550103025');
    $starts = ShopDisplayTimezone::parseLocal('2026-09-15 13:00')->utc();
    $ends = ShopDisplayTimezone::parseLocal('2026-09-15 14:00')->utc();
    $appointment = Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => $starts,
        'ends_at' => $ends,
        'concern' => 'Unassigned hybrid stop',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $this->actingAs($advisor)
        ->patch(route('operations.appointments.assign', $appointment), [
            'technician_user_id' => $technician->id,
            'workstation_id' => $bay->id,
            'return' => 'today',
        ])
        ->assertRedirect(route('operations.today'));

    $appointment->refresh();
    expect((int) $appointment->technician_user_id)->toBe((int) $technician->id)
        ->and((int) $appointment->workstation_id)->toBe((int) $bay->id)
        ->and($appointment->starts_at?->equalTo($starts))->toBeTrue()
        ->and($appointment->ends_at?->equalTo($ends))->toBeTrue();

    $this->actingAs($technician)
        ->patch(route('operations.appointments.assign', $appointment), [
            'workstation_id' => $bay->id,
            'return' => 'today',
        ])
        ->assertForbidden();
});
