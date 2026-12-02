<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryPerson;

function backfillCustomer(string $first, ?string $phone, ?string $email, array $extra = []): Customer
{
    return Customer::query()->create(array_merge([
        'first_name' => $first,
        'last_name' => 'Tester',
        'phone' => $phone,
        'email' => $email,
    ], $extra));
}

test('backfill is a dry run by default and writes nothing', function () {
    backfillCustomer('Ann', '719-555-0101', 'ann@example.test');

    $this->artisan('ark:directory:backfill-customer-people')
        ->expectsOutputToContain('DRY RUN')
        ->assertSuccessful();

    expect(DirectoryPerson::query()->count())->toBe(0)->and(DirectoryEndpoint::query()->count())->toBe(0);
});

test('backfill creates a linked person with endpoints once and is idempotent', function () {
    $customer = backfillCustomer('Ann', '719-555-0101', 'Ann@Example.test', [
        'address_line_1' => '12 Main St',
        'city' => 'Pueblo',
        'state' => 'CO',
        'postal_code' => '81003',
    ]);
    $linked = backfillCustomer('Already', '719-555-0102', null);
    app(\App\Ark\Operations\Directory\Actions\EnsureCustomerDirectoryPerson::class)->handle($linked);
    backfillCustomer('', null, null, ['last_name' => '']);

    $this->artisan('ark:directory:backfill-customer-people', ['--dry-run' => 'false'])->assertSuccessful();

    $person = DirectoryPerson::query()->where('linked_customer_id', $customer->id)->firstOrFail();
    expect($person->first_name)->toBe('Ann')
        ->and($person->endpoints->pluck('channel.value')->sort()->values()->all())->toBe(['address', 'email', 'phone'])
        ->and($person->endpoints->firstWhere('channel.value', 'email')->normalized_value)->toBe('ann@example.test')
        ->and(DirectoryPerson::query()->count())->toBe(2);

    $this->artisan('ark:directory:backfill-customer-people', ['--dry-run' => 'false'])->assertSuccessful();
    expect(DirectoryPerson::query()->count())->toBe(2)
        ->and(DirectoryEndpoint::query()->where('owner_id', $person->id)->count())->toBe(3);
});

test('shared phones and emails are reported and never merged', function () {
    $a = backfillCustomer('Husband', '719-555-0200', 'family@example.test');
    $b = backfillCustomer('Wife', '(719) 555-0200', 'family@example.test');
    backfillCustomer('Solo', '719-555-0300', 'solo@example.test');

    $this->artisan('ark:directory:backfill-customer-people', ['--dry-run' => 'false'])
        ->expectsOutputToContain('Shared endpoints were not merged')
        ->assertSuccessful();

    $people = DirectoryPerson::query()->whereIn('linked_customer_id', [$a->id, $b->id])->get();
    expect($people)->toHaveCount(2)
        ->and($people->pluck('id')->unique())->toHaveCount(2)
        ->and(app(\App\Ark\Operations\Directory\Correspondence\UnambiguousDirectoryLookup::class)->forPhone('7195550200'))->toBeNull()
        ->and(app(\App\Ark\Operations\Directory\Correspondence\UnambiguousDirectoryLookup::class)->forPhone('7195550300'))->not->toBeNull();
});
