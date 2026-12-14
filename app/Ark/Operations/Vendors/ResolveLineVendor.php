<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors;

use Illuminate\Validation\ValidationException;

/**
 * Server-side resolution of vendor_id for part/sublet lines.
 * Trusts shop-scoped Vendor rows only; snapshots display name onto vendor_name.
 *
 * @return array{vendor_id: int|null, vendor_name: string|null}
 */
final class ResolveLineVendor
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{vendor_id: int|null, vendor_name: string|null}
     */
    public function fromRequest(array $data, bool $allowInactiveSelected = true): array
    {
        $rawId = $data['vendor_id'] ?? null;
        if ($rawId === null || $rawId === '' || (int) $rawId === 0) {
            // Clearing selection: ignore leftover free-text unless explicitly migrating.
            return [
                'vendor_id' => null,
                'vendor_name' => null,
            ];
        }

        $id = (int) $rawId;
        $query = Vendor::query()->whereKey($id);
        $vendor = $query->first();

        if ($vendor === null) {
            throw ValidationException::withMessages([
                'vendor_id' => ['The selected vendor is not available in this shop.'],
            ]);
        }

        if (! $allowInactiveSelected && ! $vendor->isActive()) {
            throw ValidationException::withMessages([
                'vendor_id' => ['That vendor is inactive. Choose an active vendor or clear the selection.'],
            ]);
        }

        return [
            'vendor_id' => (int) $vendor->id,
            'vendor_name' => $vendor->displayName(),
        ];
    }
}
