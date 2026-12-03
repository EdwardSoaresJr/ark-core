<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Actions;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\DirectoryPerson;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Gives a customer a directory person without touching the customer.
 *
 * It finds the person already linked to the customer, adopts a person the caller names, or creates one
 * from the customer's own contact fields. It never matches by phone, email, or name.
 */
final class EnsureCustomerDirectoryPerson
{
    public function __construct(private readonly SyncDirectoryEndpoints $endpoints) {}

    public function handle(Customer $customer, ?DirectoryPerson $adopt = null): DirectoryPerson
    {
        return DB::transaction(function () use ($customer, $adopt): DirectoryPerson {
            $linked = DirectoryPerson::query()->where('linked_customer_id', $customer->id)->whereNull('merged_into_id')->orderBy('id')->first();
            if ($linked !== null) {
                return $linked;
            }

            if ($adopt !== null) {
                if ($adopt->linked_customer_id !== null && (int) $adopt->linked_customer_id !== (int) $customer->id) {
                    throw new InvalidArgumentException('That contact is already linked to a different customer.');
                }

                $adopt->forceFill(['linked_customer_id' => $customer->id])->save();

                return $adopt;
            }

            $person = DirectoryPerson::query()->create([
                'first_name' => $customer->isBusiness()
                    ? (trim((string) $customer->business_name) !== '' ? trim((string) $customer->business_name) : 'Business')
                    : (trim((string) $customer->first_name) !== '' ? trim((string) $customer->first_name) : 'Customer'),
                'last_name' => $customer->isBusiness()
                    ? 'Account'
                    : trim((string) $customer->last_name),
                'linked_customer_id' => $customer->id,
            ]);

            $address = collect([
                $customer->address_line_1,
                $customer->address_line_2,
                trim(implode(' ', array_filter([$customer->city, $customer->state, $customer->postal_code]))),
            ])->filter(fn ($part) => filled($part))->implode(', ');

            $this->endpoints->handle($person, [
                ['channel' => 'phone', 'label' => 'mobile', 'value' => $customer->phone, 'is_primary' => true],
                ['channel' => 'email', 'label' => 'personal', 'value' => $customer->email, 'is_primary' => true],
                ['channel' => 'address', 'label' => 'home', 'value' => $address],
            ]);

            return $person;
        });
    }
}
