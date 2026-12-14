<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors\Actions;

use App\Ark\Operations\Vendors\Enums\VendorCategory;
use App\Ark\Operations\Vendors\Vendor;
use App\Ark\Operations\Vendors\VendorNameNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpsertVendor
{
    /**
     * @param  array{
     *     name: string,
     *     category?: string|null,
     *     account_number?: string|null,
     *     contact_name?: string|null,
     *     phone?: string|null,
     *     email?: string|null,
     *     website?: string|null,
     *     ordering_portal_url?: string|null,
     *     address?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function handle(array $data, ?Vendor $vendor = null): Vendor
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Vendor name is required.'],
            ]);
        }

        $normalized = VendorNameNormalizer::normalize($name);
        $duplicate = Vendor::query()
            ->where('name_normalized', $normalized)
            ->when($vendor !== null, fn ($q) => $q->whereKeyNot($vendor->id))
            ->first();

        if ($duplicate !== null) {
            throw ValidationException::withMessages([
                'name' => ['A vendor with this name already exists in this shop.'],
            ]);
        }

        $category = null;
        if (filled($data['category'] ?? null)) {
            $category = VendorCategory::tryFrom((string) $data['category']);
        }

        $attributes = [
            'name' => $name,
            'category' => $category,
            'account_number' => $this->nullableString($data['account_number'] ?? null),
            'contact_name' => $this->nullableString($data['contact_name'] ?? null),
            'phone' => $this->nullableString($data['phone'] ?? null),
            'email' => $this->nullableString($data['email'] ?? null),
            'website' => $this->nullableString($data['website'] ?? null),
            'ordering_portal_url' => $this->nullableString($data['ordering_portal_url'] ?? null),
            'address' => $this->nullableString($data['address'] ?? null),
            'notes' => $this->nullableString($data['notes'] ?? null),
        ];

        return DB::transaction(function () use ($vendor, $attributes): Vendor {
            if ($vendor === null) {
                return Vendor::query()->create($attributes);
            }

            $vendor->fill($attributes)->save();

            return $vendor->refresh();
        });
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
