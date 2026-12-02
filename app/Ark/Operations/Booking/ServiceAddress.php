<?php

namespace App\Ark\Operations\Booking;

use App\Ark\Operations\Customers\Customer;

/**
 * Canonical service-address shape for appointments and online booking.
 *
 * Structured JSON (line1/line2/city/state/postal_code/notes) is geocode-ready later.
 * Customer mailing/billing identity address is separate; use fromCustomer() only as a prefill hint.
 */
final class ServiceAddress
{
    /**
     * Map a customer's mailing/billing record into the appointment service-address shape.
     *
     * @return array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string}|null
     */
    public static function fromCustomer(?Customer $customer): ?array
    {
        if ($customer === null) {
            return null;
        }

        return self::normalize([
            'line1' => $customer->address_line_1,
            'line2' => $customer->address_line_2,
            'city' => $customer->city,
            'state' => $customer->state,
            'postal_code' => $customer->postal_code,
        ]);
    }

    /**
     * @param  array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, notes?: string}|null  $address
     */
    public static function label(?array $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $parts = collect([
            trim((string) ($address['line1'] ?? '')),
            trim((string) ($address['line2'] ?? '')),
            trim((string) ($address['city'] ?? '')),
            trim(trim((string) ($address['state'] ?? '')).' '.trim((string) ($address['postal_code'] ?? ''))),
        ])->filter()->values();

        return $parts->isEmpty() ? null : $parts->implode(', ');
    }

    /**
     * @param  array<string, mixed>|null  $address
     * @return array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, notes?: string}|null
     */
    public static function normalize(?array $address): ?array
    {
        if ($address === null) {
            return null;
        }

        $normalized = [];
        foreach (['line1', 'line2', 'city', 'state', 'postal_code', 'notes'] as $key) {
            if (! array_key_exists($key, $address)) {
                continue;
            }

            $value = trim((string) $address[$key]);
            if ($value !== '') {
                $normalized[$key] = $value;
            }
        }

        return $normalized === [] ? null : $normalized;
    }
}