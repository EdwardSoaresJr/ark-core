<?php

namespace App\Ark\Operations\PartsPricing;

/**
 * Suggested commodity categories and policy normalization.
 * The catalog is a starting set. Owners may add categories. No markup is mandatory.
 */
final class PartsPricingCategoryCatalog
{
    public const POLICY_INHERIT = 'inherit';

    public const POLICY_MATRIX = 'matrix';

    public const POLICY_TARGET_GROSS_MARGIN = 'target_gross_margin';

    public const POLICY_PROGRESSIVE = 'progressive';

    public const POLICY_PRESERVE_HISTORICAL = 'preserve_historical';

    /**
     * @return list<array{key: string, name: string, assigned_matrix_key: string|null, notes: string}>
     */
    public static function suggested(): array
    {
        return [
            ['key' => 'spark_plugs', 'name' => 'Spark Plugs', 'assigned_matrix_key' => null, 'notes' => 'Ignition plugs. Wire sets and coils stay unclassified.'],
            ['key' => 'brake_pads', 'name' => 'Brake Pads', 'assigned_matrix_key' => null, 'notes' => 'Friction pads. Brake fluid stays in fluids.'],
            ['key' => 'brake_rotors', 'name' => 'Brake Rotors', 'assigned_matrix_key' => null, 'notes' => 'Rotors and discs.'],
            ['key' => 'batteries', 'name' => 'Batteries', 'assigned_matrix_key' => null, 'notes' => 'Conventional starting batteries. High-voltage packs are assemblies.'],
            ['key' => 'wiper_blades', 'name' => 'Wiper Blades', 'assigned_matrix_key' => null, 'notes' => 'Windshield wiper blades and inserts.'],
            ['key' => 'oil_filters', 'name' => 'Oil Filters', 'assigned_matrix_key' => 'filters', 'notes' => 'Oil filters. Housings, lines, and coolers stay unclassified.'],
            ['key' => 'air_filters', 'name' => 'Air Filters', 'assigned_matrix_key' => 'filters', 'notes' => 'Engine air filters.'],
            ['key' => 'cabin_filters', 'name' => 'Cabin Filters', 'assigned_matrix_key' => 'filters', 'notes' => 'Cabin air filters.'],
            ['key' => 'fluids', 'name' => 'Fluids', 'assigned_matrix_key' => 'fluids', 'notes' => 'Assigned fluids matrix takes precedence over description heuristics.'],
            ['key' => 'hardware_seals', 'name' => 'Hardware, Seals, and Gaskets', 'assigned_matrix_key' => null, 'notes' => 'Hardware, seals, gaskets, and similar small parts.'],
            ['key' => 'general_replacement', 'name' => 'General Replacement Parts', 'assigned_matrix_key' => null, 'notes' => 'Reliable replacement parts that are not a more specific category.'],
            ['key' => 'high_cost_assemblies', 'name' => 'Engines, Transmissions, and Other High-Cost Assemblies', 'assigned_matrix_key' => null, 'notes' => 'Engines, transmissions, transfer cases, and high-voltage battery assemblies.'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function suggestedKeys(): array
    {
        return array_column(self::suggested(), 'key');
    }

    /**
     * @return list<string>
     */
    public static function policyMethods(): array
    {
        return [
            self::POLICY_INHERIT,
            self::POLICY_MATRIX,
            self::POLICY_TARGET_GROSS_MARGIN,
            self::POLICY_PROGRESSIVE,
            self::POLICY_PRESERVE_HISTORICAL,
        ];
    }

    /**
     * @param  list<array<string, mixed>>|array<string, mixed>|null  $stored
     * @return list<array<string, mixed>>
     */
    public static function normalizePolicies(mixed $stored): array
    {
        $incoming = [];
        if (is_array($stored)) {
            $rows = array_is_list($stored) ? $stored : array_values($stored);
            foreach ($rows as $row) {
                if (! is_array($row) || ! filled($row['key'] ?? null)) {
                    continue;
                }
                $incoming[self::normalizeKey((string) $row['key'])] = $row;
            }
        }

        $policies = [];
        foreach (self::suggested() as $suggested) {
            $policies[] = self::normalizePolicy([
                ...$suggested,
                ...($incoming[$suggested['key']] ?? []),
                'key' => $suggested['key'],
                'name' => self::staffCategoryName(
                    $suggested['key'],
                    filled($incoming[$suggested['key']]['name'] ?? null)
                        ? (string) $incoming[$suggested['key']]['name']
                        : $suggested['name'],
                ),
            ]);
            unset($incoming[$suggested['key']]);
        }

        foreach ($incoming as $key => $row) {
            if ($key === '' || $key === PartsPricingCommodityClassifier::UNCLASSIFIED) {
                continue;
            }
            $policies[] = self::normalizePolicy([
                ...$row,
                'key' => $key,
                'name' => filled($row['name'] ?? null) ? (string) $row['name'] : $key,
                'custom' => true,
            ]);
        }

        return $policies;
    }

    /**
     * @param  array<string, mixed>  $policy
     * @return array<string, mixed>
     */
    public static function normalizePolicy(array $policy): array
    {
        $method = (string) ($policy['policy'] ?? $policy['pricing_method'] ?? self::POLICY_INHERIT);
        if (! in_array($method, self::policyMethods(), true)) {
            $method = self::POLICY_INHERIT;
        }

        $normalized = [
            'key' => self::normalizeKey((string) ($policy['key'] ?? '')),
            'name' => self::staffCategoryName(
                self::normalizeKey((string) ($policy['key'] ?? '')),
                trim((string) ($policy['name'] ?? $policy['key'] ?? '')),
            ),
            'enabled' => (bool) ($policy['enabled'] ?? false),
            'policy' => $method,
            'assigned_matrix_key' => filled($policy['assigned_matrix_key'] ?? null)
                ? (string) $policy['assigned_matrix_key']
                : null,
            'match_matrix_keys' => self::stringList($policy['match_matrix_keys'] ?? []),
            'classification_keywords' => self::stringList($policy['classification_keywords'] ?? []),
            'include_low_confidence' => (bool) ($policy['include_low_confidence'] ?? false),
            'custom' => (bool) ($policy['custom'] ?? false),
            'system' => in_array(self::normalizeKey((string) ($policy['key'] ?? '')), self::suggestedKeys(), true),
            'archived' => (bool) ($policy['archived'] ?? false),
            'notes' => filled($policy['notes'] ?? null) ? (string) $policy['notes'] : null,
        ];

        if ($normalized['archived'] === true) {
            $normalized['enabled'] = false;
        }

        if ($method === self::POLICY_MATRIX) {
            $normalized['rows'] = collect($policy['rows'] ?? [])
                ->filter(fn ($row): bool => is_array($row))
                ->values()
                ->all();
            if ($normalized['rows'] === [] && filled($policy['markup_percentage'] ?? null)) {
                $normalized['rows'] = [[
                    'min_cost' => '0.00',
                    'max_cost' => null,
                    'markup_percentage' => (string) $policy['markup_percentage'],
                    'sort_order' => 1,
                ]];
            }
        }

        if ($method === self::POLICY_TARGET_GROSS_MARGIN) {
            $normalized['target_gross_margin'] = (string) ($policy['target_gross_margin'] ?? '');
        }

        if ($method === self::POLICY_PROGRESSIVE) {
            $normalized['progressive_points'] = collect($policy['progressive_points'] ?? [])
                ->filter(fn ($point): bool => is_array($point))
                ->values()
                ->all();
            $normalized['gross_profit_adjustment'] = (string) ($policy['gross_profit_adjustment'] ?? '100.00');
            $normalized['extrapolation'] = (string) ($policy['extrapolation'] ?? PartsPricingCalculator::EXTRAPOLATION_FINAL_RATIO);
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $policies
     * @return array<string, array<string, mixed>>
     */
    public static function keyed(array $policies): array
    {
        $keyed = [];
        foreach (self::normalizePolicies($policies) as $policy) {
            $keyed[$policy['key']] = $policy;
        }

        return $keyed;
    }

    public static function appliesOverlay(array $policy): bool
    {
        return ($policy['archived'] ?? false) !== true
            && ($policy['enabled'] ?? false) === true
            && ($policy['policy'] ?? self::POLICY_INHERIT) !== self::POLICY_INHERIT;
    }

    public static function isSystemKey(string $key): bool
    {
        return in_array(self::normalizeKey($key), self::suggestedKeys(), true);
    }

    /**
     * @param  list<array<string, mixed>>  $policies
     */
    public static function isArchived(string $key, array $policies): bool
    {
        $policy = self::keyed($policies)[self::normalizeKey($key)] ?? null;

        return is_array($policy) && ($policy['archived'] ?? false) === true;
    }

    /**
     * @param  array<string, mixed>  $policy
     * @param  array<string, mixed>  $assignedMatrix
     * @return array<string, mixed>
     */
    public static function calculatorMatrix(array $policy, array $assignedMatrix): array
    {
        $method = (string) ($policy['policy'] ?? self::POLICY_INHERIT);
        $base = [
            ...$assignedMatrix,
            'key' => 'category-'.$policy['key'],
            'name' => (string) ($policy['name'] ?? $policy['key']),
        ];

        return match ($method) {
            self::POLICY_MATRIX => [
                ...$base,
                'pricing_method' => PartsPricingMethod::Matrix->value,
                'rows' => (($policy['rows'] ?? []) !== []) ? $policy['rows'] : ($assignedMatrix['rows'] ?? []),
            ],
            self::POLICY_TARGET_GROSS_MARGIN => [
                ...$base,
                'pricing_method' => PartsPricingMethod::TargetGrossMargin->value,
                'target_gross_margin' => $policy['target_gross_margin'] ?? null,
            ],
            self::POLICY_PROGRESSIVE => [
                ...$base,
                'pricing_method' => PartsPricingMethod::Progressive->value,
                'progressive_points' => $policy['progressive_points'] ?? [],
                'gross_profit_adjustment' => $policy['gross_profit_adjustment'] ?? '100.00',
                'extrapolation' => $policy['extrapolation'] ?? PartsPricingCalculator::EXTRAPOLATION_FINAL_RATIO,
            ],
            default => $assignedMatrix,
        };
    }

    public static function normalizeKey(string $key): string
    {
        $key = strtolower(trim($key));
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';

        return trim($key, '_');
    }

    private static function staffCategoryName(string $key, string $name): string
    {
        $suggested = collect(self::suggested())->firstWhere('key', $key);
        if (! is_array($suggested)) {
            return $name;
        }

        return strcasecmp($name, (string) $suggested['name']) === 0
            ? (string) $suggested['name']
            : $name;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\n,]+/', $value) ?: [];
        }
        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->map(fn ($item): string => strtolower(trim((string) $item)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
