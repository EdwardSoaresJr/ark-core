<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors;

use App\Ark\Operations\RepairOrders\RepairOrderLine;
use Illuminate\Validation\ValidationException;

/**
 * Server-side resolution of vendor_id / vendor_name for part and sublet lines.
 *
 * - Directory renames must not rewrite historical acquisition snapshots on unchanged lines.
 * - Explicit vendor selection snapshots the vendor's current directory name.
 * - Legacy imports may send vendor_name without vendor_id; exact active matches may associate.
 * - Never auto-create vendors from unverified external supplier strings.
 *
 * @return array{vendor_id: int|null, vendor_name: string|null}
 */
final class ResolveLineVendor
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{vendor_id: int|null, vendor_name: string|null}
     */
    public function forLine(array $data, ?RepairOrderLine $existingLine = null): array
    {
        if (! array_key_exists('vendor_id', $data)) {
            return $this->fromLegacyNameOnly($data, $existingLine);
        }

        return $this->fromVendorId($data, $existingLine);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{vendor_id: int|null, vendor_name: string|null}
     *
     * @deprecated Prefer forLine(); kept for call sites that only pass an id.
     */
    public function fromRequest(array $data, bool $allowInactiveSelected = true): array
    {
        // allowInactiveSelected is derived from existing-line sameness in forLine().
        unset($allowInactiveSelected);

        return $this->forLine($data, null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{vendor_id: int|null, vendor_name: string|null}
     */
    private function fromVendorId(array $data, ?RepairOrderLine $existingLine): array
    {
        $rawId = $data['vendor_id'] ?? null;
        if ($rawId === null || $rawId === '' || (int) $rawId === 0) {
            return [
                'vendor_id' => null,
                'vendor_name' => null,
            ];
        }

        $id = (int) $rawId;
        $vendor = Vendor::query()->whereKey($id)->first();

        if ($vendor === null) {
            throw ValidationException::withMessages([
                'vendor_id' => ['The selected vendor is not available in this shop.'],
            ]);
        }

        $sameAsExisting = $existingLine !== null
            && $existingLine->vendor_id !== null
            && (int) $existingLine->vendor_id === $id;

        if (! $sameAsExisting && ! $vendor->isActive()) {
            throw ValidationException::withMessages([
                'vendor_id' => ['That vendor is inactive. Choose an active vendor or clear the selection.'],
            ]);
        }

        if ($sameAsExisting) {
            // Keep the historical acquisition name even if the directory was renamed.
            $snapshot = filled($existingLine->vendor_name)
                ? (string) $existingLine->vendor_name
                : $vendor->displayName();

            return [
                'vendor_id' => $id,
                'vendor_name' => $snapshot,
            ];
        }

        return [
            'vendor_id' => $id,
            'vendor_name' => $vendor->displayName(),
        ];
    }

    /**
     * PartsTech / dealer quote / reprice paths that supply supplier text without vendor_id.
     *
     * @param  array<string, mixed>  $data
     * @return array{vendor_id: int|null, vendor_name: string|null}
     */
    private function fromLegacyNameOnly(array $data, ?RepairOrderLine $existingLine): array
    {
        $incoming = filled($data['vendor_name'] ?? null)
            ? trim((string) $data['vendor_name'])
            : null;

        if ($incoming === null || $incoming === '') {
            return [
                'vendor_id' => $existingLine?->vendor_id,
                'vendor_name' => $existingLine?->vendor_name,
            ];
        }

        $normalized = VendorNameNormalizer::normalize($incoming);

        if ($existingLine?->vendor_id !== null) {
            $linked = Vendor::query()->whereKey((int) $existingLine->vendor_id)->first();

            if ($linked !== null) {
                $linkedMatchesIncoming = VendorNameNormalizer::normalize($linked->name) === $normalized;
                $snapshotMatchesIncoming = VendorNameNormalizer::normalize((string) $existingLine->vendor_name) === $normalized;

                if ($linkedMatchesIncoming || $snapshotMatchesIncoming) {
                    return [
                        'vendor_id' => (int) $linked->id,
                        'vendor_name' => $snapshotMatchesIncoming && filled($existingLine->vendor_name)
                            ? (string) $existingLine->vendor_name
                            : $incoming,
                    ];
                }
            }

            // Acquisition source changed to a different supplier string — drop the stale FK.
        }

        $exact = Vendor::query()
            ->active()
            ->where('name_normalized', $normalized)
            ->orderBy('id')
            ->first();

        if ($exact !== null) {
            return [
                'vendor_id' => (int) $exact->id,
                'vendor_name' => $incoming,
            ];
        }

        return [
            'vendor_id' => null,
            'vendor_name' => $incoming,
        ];
    }
}
