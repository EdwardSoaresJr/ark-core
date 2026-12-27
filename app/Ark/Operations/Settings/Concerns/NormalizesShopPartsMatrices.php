<?php

namespace App\Ark\Operations\Settings\Concerns;

use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Validation\ValidationException;

trait NormalizesShopPartsMatrices
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function partsMatrixValidationRules(): array
    {
        return [
            'parts_matrices' => ['required', 'array', 'min:1', 'max:20'],
            'parts_matrices.*.key' => ['required', 'string', 'max:255'],
            'parts_matrices.*.name' => ['required', 'string', 'max:255'],
            'parts_matrices.*.is_default' => ['nullable', 'boolean'],
            'parts_matrices.*.rows' => ['required', 'array', 'min:1', 'max:30'],
            'parts_matrices.*.rows.*.min_cost' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'parts_matrices.*.rows.*.max_cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'parts_matrices.*.rows.*.markup_percentage' => ['required', 'numeric', 'min:0', 'max:9999.99'],
            'parts_matrices.*.rows.*.sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'parts_matrices.*.pricing_method' => ['nullable', 'string', 'max:40'],
            'parts_matrices.*.target_gross_margin' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'parts_matrices.*.progressive_points' => ['nullable', 'array', 'max:30'],
            'parts_matrices.*.progressive_points.*.cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'parts_matrices.*.progressive_points.*.sell' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'parts_matrices.*.gross_profit_adjustment' => ['nullable', 'numeric', 'min:50', 'max:150'],
            'parts_matrices.*.extrapolation' => ['nullable', 'string', 'max:40'],
            'parts_matrices.*.pricing_revision' => ['nullable', 'integer', 'min:1', 'max:999999'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $matrices
     * @return array<int, array<string, mixed>>
     */
    protected function normalizePartsMatrices(array $matrices, ?string $defaultMatrixKey = null): array
    {
        return collect($matrices)
            ->values()
            ->map(function (array $matrix) use ($defaultMatrixKey): array {
                $isActive = array_key_exists('is_active', $matrix)
                    ? (bool) $matrix['is_active']
                    : true;

                return [
                    'key' => $matrix['key'],
                    'name' => $matrix['name'],
                    'is_default' => $isActive && ($defaultMatrixKey !== null
                        ? $matrix['key'] === $defaultMatrixKey
                        : (bool) ($matrix['is_default'] ?? false)),
                    'is_active' => $isActive,
                    'rows' => collect($matrix['rows'])
                        ->map(fn (array $row): array => [
                            'min_cost' => number_format((float) $row['min_cost'], 2, '.', ''),
                            'max_cost' => filled($row['max_cost'] ?? null) ? number_format((float) $row['max_cost'], 2, '.', '') : null,
                            'markup_percentage' => number_format((float) $row['markup_percentage'], 2, '.', ''),
                            'margin_percentage' => null,
                            'sort_order' => (int) $row['sort_order'],
                        ])
                        ->sortBy(fn (array $row): float => (float) $row['min_cost'])
                        ->values()
                        ->all(),
                    ...\App\Ark\Operations\PartsPricing\PartsPricingConfiguration::methodFields($matrix),
                ];
            })
            ->sortBy(fn (array $matrix): string => mb_strtolower($matrix['name']))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $customerTypes
     * @param  array<int, array<string, mixed>>  $partsMatrices
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeCustomerTypes(array $customerTypes, array $partsMatrices): array
    {
        return ShopSettings::current()->normalizeCustomerTypesInput($customerTypes, $partsMatrices);
    }

    /**
     * @param  array<int, array<string, mixed>>  $matrices
     */
    protected function ensureNoConflictingDefaultPartsMatrices(array $matrices): void
    {
        $defaultCount = collect($matrices)
            ->filter(fn (array $matrix): bool => (bool) ($matrix['is_default'] ?? false))
            ->count();

        if ($defaultCount > 1) {
            throw ValidationException::withMessages([
                'parts_matrices' => 'Only one parts matrix can be the default.',
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $matrices
     */
    protected function ensureSingleDefaultPartsMatrix(array $matrices): void
    {
        $defaultCount = collect($matrices)
            ->filter(fn (array $matrix): bool => (bool) ($matrix['is_default'] ?? false))
            ->count();

        if ($defaultCount !== 1) {
            throw ValidationException::withMessages([
                'parts_matrices' => 'Select exactly one default parts matrix.',
            ]);
        }
    }
}
