<?php

declare(strict_types=1);

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerIdentityType;
use App\Ark\Operations\Customers\CustomerSearchQuery;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
});

test('business customers display business name and keep billing class independent', function () {
    $customer = Customer::query()->create([
        'identity_type' => CustomerIdentityType::Business,
        'business_name' => 'Summit Fleet Solutions',
        'first_name' => '',
        'last_name' => 'Summit Fleet Solutions',
        'email' => 'fleet-identity@example.test',
        'phone' => '7195550100',
        'billing_class_key' => 'retail',
        'customer_type' => 'Retail',
    ]);

    expect($customer->fresh()->name)->toBe('Summit Fleet Solutions')
        ->and($customer->isBusiness())->toBeTrue()
        ->and($customer->billingClassName())->toBe('Retail');

    $this->patch(route('operations.customers.update', $customer), [
        'identity_type' => CustomerIdentityType::Business->value,
        'business_name' => 'Summit Fleet Solutions LLC',
        'billing_class_key' => 'retail',
        'phone' => '7195550100',
        'email' => 'fleet-identity@example.test',
    ])->assertRedirect();

    expect($customer->fresh()->name)->toBe('Summit Fleet Solutions LLC')
        ->and($customer->fresh()->billingClassKey())->toBe('retail');

    $this->get(route('operations.customers.show', $customer->fresh()))
        ->assertOk()
        ->assertSee('data-customer-display-name', false)
        ->assertSee('Summit Fleet Solutions LLC', false)
        ->assertSee('Business', false);
});

test('individual customers keep first and last name behavior', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Morgan',
        'last_name' => 'Retail',
        'email' => 'morgan-identity@example.test',
        'phone' => '7195550101',
    ]);

    expect($customer->name)->toBe('Morgan Retail')
        ->and($customer->isIndividual())->toBeTrue();

    $this->patch(route('operations.customers.update', $customer), [
        'identity_type' => CustomerIdentityType::Individual->value,
        'first_name' => 'Morgan',
        'last_name' => 'Retailson',
        'billing_class_key' => 'retail',
        'phone' => '7195550101',
        'email' => 'morgan-identity@example.test',
    ])->assertRedirect();

    expect($customer->fresh()->name)->toBe('Morgan Retailson');

    $this->get(route('operations.customers.show', $customer->fresh()))
        ->assertOk()
        ->assertSee('data-customer-display-name', false)
        ->assertSee('Morgan Retailson', false)
        ->assertSee('Individual', false);
});

test('customer search matches business names', function () {
    Customer::query()->create([
        'identity_type' => CustomerIdentityType::Business,
        'business_name' => 'Harbor Point Logistics',
        'first_name' => '',
        'last_name' => 'Harbor Point Logistics',
        'email' => 'harbor-search@example.test',
        'phone' => '7195550102',
    ]);

    $hits = CustomerSearchQuery::matching('Harbor Point');

    expect($hits->pluck('email')->all())->toContain('harbor-search@example.test');
});

test('staff must provide business name when classifying as business', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Casey',
        'last_name' => 'Person',
        'email' => 'casey-classify@example.test',
        'phone' => '7195550103',
    ]);

    $this->from(route('operations.customers.show', $customer))
        ->patch(route('operations.customers.update', $customer), [
            'identity_type' => CustomerIdentityType::Business->value,
            'business_name' => '',
            'billing_class_key' => 'retail',
            'phone' => '7195550103',
            'email' => 'casey-classify@example.test',
        ])
        ->assertSessionHasErrors('business_name');

    expect($customer->fresh()->isIndividual())->toBeTrue();
});
