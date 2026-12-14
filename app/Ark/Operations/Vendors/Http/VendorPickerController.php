<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors\Http;

use App\Ark\Operations\Vendors\Actions\UpsertVendor;
use App\Ark\Operations\Vendors\Vendor;
use App\Ark\Operations\Vendors\VendorNameNormalizer;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Search + inline create for repair-order part/sublet selectors.
 * Creating a vendor persists to the directory independently of saving the line.
 */
final class VendorPickerController
{
    public function search(Request $request): JsonResponse
    {
        $this->authorizeLineAuthor();

        $q = trim($request->string('q')->toString());
        $includeId = (int) $request->input('include_id', 0);

        $vendors = Vendor::query()
            ->active()
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('account_number', 'like', $like);
                });
            })
            ->orderBy('name')
            ->limit(40)
            ->get();

        $rows = $vendors->map(fn (Vendor $vendor): array => $vendor->pickerRow())->values()->all();

        if ($includeId > 0 && ! collect($rows)->contains(fn (array $row): bool => $row['id'] === $includeId)) {
            $extra = Vendor::query()->whereKey($includeId)->first();
            if ($extra !== null) {
                array_unshift($rows, $extra->pickerRow());
            }
        }

        return response()->json([
            'vendors' => $rows,
            'q' => $q,
        ]);
    }

    public function store(Request $request, UpsertVendor $upsert): JsonResponse
    {
        $this->authorizeLineAuthor();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ]);

        $name = trim((string) $data['name']);
        $normalized = VendorNameNormalizer::normalize($name);

        if ($normalized !== '' && ! ($data['confirm_duplicate'] ?? false)) {
            $matches = Vendor::query()
                ->where('name_normalized', $normalized)
                ->orderBy('name')
                ->limit(8)
                ->get()
                ->map(fn (Vendor $vendor): array => $vendor->pickerRow())
                ->values()
                ->all();

            if ($matches !== []) {
                return response()->json([
                    'message' => 'A vendor with this name already exists. Select it from the list instead of creating a duplicate.',
                    'errors' => [
                        'name' => ['A vendor with this name already exists. Select it from the list instead of creating a duplicate.'],
                    ],
                    'matches' => $matches,
                ], 422);
            }
        }

        $vendor = $upsert->handle(['name' => $name]);

        return response()->json($vendor->pickerRow(), 201);
    }

    private function authorizeLineAuthor(): void
    {
        $user = auth()->user();
        if ($user === null) {
            abort(403);
        }

        if (
            $user->can(ArkCapability::RepairOrdersManage->value)
            || $user->can(ArkCapability::EstimatesManage->value)
            || $user->can(ArkCapability::SettingsManage->value)
        ) {
            return;
        }

        abort(403);
    }
}
