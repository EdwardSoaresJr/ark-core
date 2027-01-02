<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Appointments\SchedulingHours;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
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
});

test('schedule keeps the day board, month rail, and unassigned waiting list together', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-15 08:00:00', 'America/Denver'));
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Linda',
        'last_name' => 'Patel',
        'phone' => '5550199077',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Toyota',
        'model' => 'RAV4',
    ]);
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'created_by_user_id' => $advisor->id,
        'advisor_user_id' => $advisor->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 11:00')->utc(),
        'concern' => 'Front brakes',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $html = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-ark-schedule')
        ->toContain('data-schedule-header')
        ->toContain('data-schedule-count')
        ->toContain('1 appointment')
        ->not->toContain('ark-page-context__subtitle')
        ->toContain('Schedule')
        ->toContain('data-schedule-board="day"')
        ->toContain('data-schedule-view-switch')
        ->toContain('data-schedule-mini-month')
        ->toContain('Waiting list')
        ->toContain('Linda Patel')
        ->toContain('Front brakes')
        ->toContain('Appointment')
        ->toContain('Week View')
        ->toContain('Today, Tuesday, Sep 15, 2026')
        ->toContain('data-schedule-now')
        ->toContain('data-schedule-day-now')
        ->toContain('data-schedule-phone-now')
        ->toContain('Current shop time · 8:00 AM')
        ->not->toContain('data-schedule-board-now')
        ->toContain('8:00 AM');

    $week = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'week']))
        ->assertOk()
        ->getContent();

    expect($week)
        ->toContain('data-schedule-board="week"')
        ->toContain('Linda Patel')
        ->toContain('data-schedule-week-now')
        ->toContain('data-schedule-board-now')
        ->toContain('Current shop time · 8:00 AM')
        ->not->toContain('data-schedule-phone-now');

    $month = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'month']))
        ->assertOk()
        ->getContent();

    expect($month)
        ->toContain('data-schedule-board="month"')
        ->toContain('data-schedule-month-now')
        ->toContain('data-schedule-board-now')
        ->toContain('Current shop time · 8:00 AM');

    $laterWeek = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-10-15', 'view' => 'week']))
        ->assertOk()
        ->getContent();

    expect($laterWeek)
        ->toContain('data-schedule-board="week"')
        ->not->toContain('data-schedule-week-now')
        ->not->toContain('data-schedule-board-now');

    $laterMonth = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-10-15', 'view' => 'month']))
        ->assertOk()
        ->getContent();

    expect($laterMonth)
        ->toContain('data-schedule-board="month"')
        ->not->toContain('data-schedule-month-now')
        ->not->toContain('data-schedule-board-now');

    $otherDay = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-09-16', 'view' => 'day']))
        ->assertOk()
        ->getContent();

    expect($otherDay)
        ->toContain('data-schedule-board="day"')
        ->not->toContain('data-schedule-now')
        ->not->toContain('data-schedule-day-now')
        ->not->toContain('data-schedule-phone-now')
        ->not->toContain('data-schedule-board-now');

    Carbon::setTestNow(Carbon::parse('2026-09-15 20:00:00', 'America/Denver'));

    $afterHours = $this->actingAs($advisor)
        ->withSession([WorkstationPresence::SESSION_BIND_DISMISSED => true])
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']))
        ->assertOk()
        ->getContent();

    expect($afterHours)
        ->toContain('data-schedule-board="day"')
        ->toContain('data-schedule-day-now')
        ->toContain('data-schedule-phone-now')
        ->toContain('Current shop time · 8:00 PM')
        ->not->toContain('data-schedule-now');

    Carbon::setTestNow();
});
