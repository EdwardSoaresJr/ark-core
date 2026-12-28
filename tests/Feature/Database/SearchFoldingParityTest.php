<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerDuplicateQuery;
use App\Ark\Operations\Customers\CustomerSearchQuery;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Vehicles\VehicleSearchQuery;
use App\Support\Database\DatabaseDialect;
use Illuminate\Support\Facades\DB;

test('customer and vehicle search fold case and accents on mysql and postgresql', function (): void {
    $driver = DB::connection()->getDriverName();
    if (! in_array($driver, ['mysql', 'pgsql'], true)) {
        $this->markTestSkipped('Accent folding parity is qualified on MySQL and PostgreSQL.');
    }

    if ($driver === 'pgsql') {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        DatabaseDialect::forgetUnaccentCache();
    }

    Customer::query()->create([
        'first_name' => 'José',
        'last_name' => 'Núñez',
        'email' => 'jose.nunez@dual-db.example.test',
        'phone' => '7195550199',
    ]);

    $customer = Customer::query()->where('email', 'jose.nunez@dual-db.example.test')->firstOrFail();
    Vehicle::query()->create([
        'customer_id' => $customer->id,
        'vin' => 'SYNTHETICACCENT01',
        'normalized_vin' => 'SYNTHETICACCENT01',
        'plate' => 'ACCENT1',
        'year' => 2021,
        'make' => 'Citroën',
        'model' => 'Mégane',
    ]);

    expect(CustomerSearchQuery::matching('jose')->pluck('email')->all())
        ->toBe(['jose.nunez@dual-db.example.test'])
        ->and(CustomerSearchQuery::matching('JOSE')->pluck('email')->all())
        ->toBe(['jose.nunez@dual-db.example.test'])
        ->and(CustomerSearchQuery::matching('nunez')->pluck('email')->all())
        ->toBe(['jose.nunez@dual-db.example.test'])
        ->and(VehicleSearchQuery::matching('citroen')->pluck('plate')->all())
        ->toBe(['ACCENT1'])
        ->and(VehicleSearchQuery::matching('megane')->pluck('plate')->all())
        ->toBe(['ACCENT1']);

    $duplicates = CustomerDuplicateQuery::potentialDuplicates('jose', 'nunez', '', 'JOSE.NUNEZ@dual-db.example.test');
    expect($duplicates)->not->toBeEmpty()
        ->and($duplicates->first()['reasons'])->toContain('Email')
        ->and($duplicates->first()['reasons'])->toContain('Name');
});
