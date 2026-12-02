<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use Illuminate\Support\Str;

/**
 * Resolves a customer from a contact only when exactly one shop customer matches.
 * Shared phone numbers or emails stay ambiguous so conversations are not wrongly merged.
 */
final class UnambiguousCustomerLookup
{
    public function forPhone(?string $phone): ?Customer
    {
        $normalized = PhoneNumber::normalize((string) $phone);

        if ($normalized === null) {
            return null;
        }

        $ids = Customer::query()->where('phone', $normalized)->limit(2)->pluck('id');

        if ($ids->count() !== 1) {
            return null;
        }

        return Customer::query()->find((int) $ids->first());
    }

    public function forEmail(?string $email): ?Customer
    {
        $normalized = Str::lower(trim((string) $email));

        if ($normalized === '' || ! filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $ids = Customer::query()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->limit(2)
            ->pluck('id');

        if ($ids->count() !== 1) {
            return null;
        }

        return Customer::query()->find((int) $ids->first());
    }
}
