<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Booking\ServiceLocationType;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update([
        'appointments_enabled' => true,
        'scheduling_hours' => \App\Ark\Operations\Appointments\SchedulingHours::defaultWeekly(),
    ]);
    ShopSettings::forgetCurrent();
});

test('staff can schedule an on-site appointment with a service address', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Field',
        'last_name' => 'Customer',
        'phone' => '7195557001',
    ]);

    $day = \App\Ark\Operations\Settings\ShopDisplayTimezone::now()->startOfDay()->addDay();
    while (! (\App\Ark\Operations\Appointments\SchedulingHours::defaultWeekly()[strtolower($day->englishDayOfWeek)]['enabled'] ?? false)) {
        $day = $day->addDay();
    }
    $startsAt = $day->copy()->setTime(10, 0);
    $endsAt = $startsAt->copy()->addHour();

    $this->actingAs($advisor)
        ->post(route('operations.appointments.store'), [
            'customer_id' => $customer->id,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $endsAt->format('Y-m-d\TH:i'),
            'concern' => 'Fleet battery swap at yard',
            'service_location_type' => ServiceLocationType::FleetSite->value,
            'service_address_line1' => '420 Fleet Yard Rd',
            'service_address_city' => 'Colorado Springs',
            'service_address_state' => 'CO',
            'service_address_postal_code' => '80911',
        ])
        ->assertRedirect();

    $appointment = Appointment::query()->latest('id')->first();

    expect($appointment->service_location_type)->toBe(ServiceLocationType::FleetSite)
        ->and($appointment->service_address['line1'])->toBe('420 Fleet Yard Rd')
        ->and($appointment->service_address['postal_code'])->toBe('80911');
});

test('schedule form offers customer mailing address for on-site prefill', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Prefill',
        'last_name' => 'Customer',
        'phone' => '7195557002',
        'address_line_1' => '77 Mailing Blvd',
        'city' => 'Colorado Springs',
        'state' => 'CO',
        'postal_code' => '80920',
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.schedule', ['customer_id' => $customer->id]))
        ->assertOk()
        ->assertSee('Use customer mailing address', false)
        ->assertSee('mailing / billing address', false)
        ->assertSee('77 Mailing Blvd', false);
});

test('on-site appointments require a street line', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Field',
        'last_name' => 'Customer',
        'phone' => '7195557001',
    ]);

    $day = \App\Ark\Operations\Settings\ShopDisplayTimezone::now()->startOfDay()->addDay();
    while (! (\App\Ark\Operations\Appointments\SchedulingHours::defaultWeekly()[strtolower($day->englishDayOfWeek)]['enabled'] ?? false)) {
        $day = $day->addDay();
    }
    $startsAt = $day->copy()->setTime(11, 0);

    $this->actingAs($advisor)
        ->post(route('operations.appointments.store'), [
            'customer_id' => $customer->id,
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $startsAt->copy()->addHour()->format('Y-m-d\TH:i'),
            'concern' => 'Mobile oil change',
            'service_location_type' => ServiceLocationType::CustomerSite->value,
            'service_address_city' => 'Colorado Springs',
        ])
        ->assertSessionHasErrors('service_address_line1');
});