<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    ShopSettings::current()->update(['appointments_enabled' => true]);
    ShopSettings::forgetCurrent();
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

test('customer profile keeps contact actions, vehicles, and recent activity together', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $customer = Customer::query()->create([
        'first_name' => 'Linda',
        'last_name' => 'Patel',
        'phone' => '4155550184',
        'email' => 'linda.patel@example.test',
        'notes' => 'Usually waits for jobs under two hours.',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Toyota',
        'model' => 'RAV4',
        'vin' => '2T3RFREV9KW123456',
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.customers.show', $customer))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-ark-customer')
        ->toContain('data-customer-header')
        ->toContain('Linda Patel')
        ->toContain('Customer #'.$customer->id)
        ->toContain('data-customer-summary')
        ->toContain('Usually waits for jobs under two hours.')
        ->toContain('Call')
        ->toContain('Text')
        ->toContain('Schedule')
        ->toContain('Create RO')
        ->toContain('Edit Customer')
        ->toContain('aria-label="Customer Commands"')
        ->toContain('aria-label="Customer Hub Sections"')
        ->toContain('Vehicles')
        ->toContain('Work')
        ->toContain('History')
        ->toContain('Documents')
        ->toContain('View vehicle')
        ->toContain('data-customer-vehicle-link="'.$vehicle->id.'"')
        ->toContain(route('operations.vehicles.show', $vehicle))
        ->toContain('Recent activity')
        ->toContain('2019 Toyota RAV4')
        ->toContain('Mileage not recorded');
});
