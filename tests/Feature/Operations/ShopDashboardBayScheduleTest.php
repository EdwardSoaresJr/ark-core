<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Appointments\SchedulingHours;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\TelephonyExtensionLegDial;
use App\Ark\Operations\Today\Surface\TodayProjectionBuilder;
use App\Ark\Operations\Workstations\Workstation;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    ShopSettings::current()->update([
        'appointments_enabled' => true,
        'shop_timezone' => 'America/Denver',
        'scheduling_hours' => SchedulingHours::defaultWeekly(),
    ]);
    ShopSettings::forgetCurrent();
    $this->seed(ArkAuthorizationSeeder::class);
    Workstation::query()->update(['accepts_scheduled_work' => false]);
    Carbon::setTestNow(Carbon::parse('2026-09-15 10:00:00', 'America/Denver'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function dashboardBay(string $name): Workstation
{
    return Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => $name,
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
}

function dashboardAppointment(?int $workstationId, string $start, string $end, string $concern, string $phone): Appointment
{
    $customer = Customer::query()->create([
        'first_name' => 'Bay',
        'last_name' => $concern,
        'phone' => $phone,
    ]);

    return Appointment::query()->create([
        'customer_id' => $customer->id,
        'created_by_user_id' => actingAsLearnCurrentAdvisor()->id,
        'workstation_id' => $workstationId,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 '.$start)->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 '.$end)->utc(),
        'concern' => $concern,
        'status' => AppointmentStatus::Scheduled,
    ]);
}

test('one bay names the next opening and keeps the booked duration', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $bay = dashboardBay('Bay 1');
    dashboardAppointment($bay->id, '09:00', '10:30', 'Brakes', '5550102001');

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    $row = $board['bays']['rows'][0];

    expect($board['bays']['configured'])->toBe(1)
        ->and($row['name'])->toBe('Bay 1')
        ->and($row['blocks'])->toHaveCount(1)
        ->and($row['blocks'][0]['width'])->toBe(16.67)
        ->and($row['blocks'][0]['bar'])->toContain('Brakes')
        ->and($row['blocks'][0]['bar'])->toContain('9:00 AM')
        ->and($board['bays']['next_opening'])->toBe('Next opening: Bay 1 at 10:30 AM')
        ->and($board['bays']['next_opening'])->not->toBe('A bay is open now');

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('ark-shop-dashboard__bay-head', false)
        ->assertSee('Brakes · 9:00 AM–10:30 AM')
        ->assertSee('ark-shop-dashboard__bay-caption', false)
        ->assertSee('Next opening: Bay 1 at 10:30 AM')
        ->assertDontSee('A bay is open now');
});

test('a late long job keeps its full name on the bay caption', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $bay = dashboardBay('Bay 1');
    dashboardAppointment($bay->id, '16:00', '17:00', 'Transmission cooler line replacement and road test', '5550102006');

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    $block = $board['bays']['rows'][0]['blocks'][0];

    expect($block['left'])->toBeGreaterThan(70)
        ->and($block['bar'])->toContain('Transmission cooler line replacement and road test')
        ->and($block['width'])->toBe(11.11);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Transmission cooler line replacement and road test · 4:00 PM–5:00 PM')
        ->assertSee('ark-shop-dashboard__bay-caption', false);
});

test('two bays report the free bay and time', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $bayOne = dashboardBay('Bay 1');
    dashboardBay('Bay 2');
    dashboardAppointment($bayOne->id, '09:00', '10:30', 'Alignment', '5550102002');

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;

    expect($board['bays']['configured'])->toBe(2)
        ->and(array_column($board['bays']['rows'], 'name'))->toBe(['Bay 1', 'Bay 2'])
        ->and($board['bays']['next_opening'])->toBe('Next opening: Bay 2 at 10:00 AM');
});

test('several bays unassigned work and overlapping appointments stay on the board', function (): void {
    $advisor = actingAsLearnCurrentAdvisor();
    $bayOne = dashboardBay('Bay 1');
    dashboardBay('Bay 2');
    dashboardBay('Bay 3');
    dashboardAppointment($bayOne->id, '09:00', '10:30', 'Front brakes', '5550102003');
    dashboardAppointment($bayOne->id, '09:30', '11:00', 'Rear brakes', '5550102004');
    dashboardAppointment(null, '13:00', '14:00', 'Diagnostic', '5550102005');

    $board = app(TodayProjectionBuilder::class)->forUser($advisor)->todayBoard;
    $names = array_column($board['bays']['rows'], 'name');
    $bayOneRow = collect($board['bays']['rows'])->firstWhere('name', 'Bay 1');
    $unassigned = collect($board['bays']['rows'])->firstWhere('name', 'Unassigned');

    expect($board['bays']['configured'])->toBe(3)
        ->and($names)->toContain('Bay 1', 'Bay 2', 'Bay 3', 'Unassigned')
        ->and($bayOneRow['blocks'])->toHaveCount(2)
        ->and($bayOneRow['lanes'])->toBe(2)
        ->and($bayOneRow['blocks'][0]['width'])->toBe(16.67)
        ->and($bayOneRow['blocks'][1]['width'])->toBe(16.67)
        ->and($unassigned['blocks'])->toHaveCount(1)
        ->and($unassigned['blocks'][0]['bar'])->toContain('Diagnostic')
        ->and($board['bays']['next_opening'])->toBe('Next opening: Bay 2 at 10:00 AM');

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Unassigned')
        ->assertSee('Front brakes · 9:00 AM–10:30 AM')
        ->assertSee('Rear brakes · 9:30 AM–11:00 AM')
        ->assertSee('ark-shop-dashboard__row-go', false);
});

test('internal extension calls stay out of the customer inbox without deleting the call', function (): void {
    $session = new CallSession;
    $session->forceFill([
        'customer_id' => null,
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '1001',
        'to_number' => '2001',
        'normalized_from' => '1001',
        'normalized_to' => '2001',
    ]);

    $customer = new CallSession;
    $customer->forceFill([
        'customer_id' => null,
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '7195550182',
        'to_number' => '2001',
        'normalized_from' => '7195550182',
        'normalized_to' => '2001',
    ]);

    expect(TelephonyExtensionLegDial::isInboxGhostSession($session))->toBeTrue()
        ->and(TelephonyExtensionLegDial::isInboxGhostSession($customer))->toBeFalse();
});
