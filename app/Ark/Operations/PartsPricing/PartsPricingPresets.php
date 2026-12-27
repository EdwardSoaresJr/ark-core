<?php

namespace App\Ark\Operations\PartsPricing;

use App\Ark\Operations\Settings\ShopSettings;

/**
 * Central preset catalog. Loading a preset never activates pricing.
 * Curves are editable starting points, not profitability guarantees.
 */
final class PartsPricingPresets
{
    public const LUGSNPLUGS_RECOMMENDED = 'lugsnplugs-recommended';

    public const BALANCED_GENERAL_REPAIR = 'balanced-general-repair';

    public const ACTIVE_MATRIX = 'active-matrix';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $presets = [];

        foreach (self::definitions() as $preset) {
            $presets[$preset['key']] = $preset;
        }

        return $presets;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        if ($key === self::LUGSNPLUGS_RECOMMENDED) {
            $key = self::BALANCED_GENERAL_REPAIR;
        }

        return self::all()[$key] ?? null;
    }

    /**
     * Shop-aware catalog for the settings screen.
     *
     * @param  array<string, mixed>|null  $activeMatrix
     * @return list<array<string, mixed>>
     */
    public static function catalog(?array $activeMatrix = null): array
    {
        $calculator = app(PartsPricingCalculator::class);
        $activeMatrix ??= ShopSettings::current()->defaultPartsMatrix();

        return collect(self::definitions())
            ->map(function (array $preset) use ($calculator, $activeMatrix): array {
                if (($preset['source'] ?? null) === 'active_matrix') {
                    $preset['rows'] = self::normalizeRows($activeMatrix['rows'] ?? []);
                    $preset['description'] = 'Copies the currently active '.($activeMatrix['name'] ?? 'pricing group').' brackets into the draft. The active matrix stays unchanged until activation.';
                }

                $preset['examples'] = self::examples($calculator, $preset, $activeMatrix);
                $preset['replaces_label'] = self::replacesLabel($preset);

                return $preset;
            })
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function acceptedKeys(): array
    {
        return [...array_keys(self::all()), self::LUGSNPLUGS_RECOMMENDED];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function definitions(): array
    {
        return [
            self::progressive(
                'competitive-retail',
                'Competitive Retail',
                'Lower selling prices for shops that compete on common replacement parts. Markup still declines as cost rises.',
                'Pricing group',
                self::points([
                    ['0.00', '0.00'],
                    ['1.00', '3.20'],
                    ['2.00', '5.60'],
                    ['5.00', '11.50'],
                    ['10.00', '20.50'],
                    ['25.00', '44.00'],
                    ['50.00', '81.00'],
                    ['100.00', '152.00'],
                    ['200.00', '288.00'],
                    ['500.00', '665.00'],
                    ['1000.00', '1260.00'],
                    ['2500.00', '3025.00'],
                    ['5000.00', '5850.00'],
                ]),
            ),
            self::progressive(
                self::BALANCED_GENERAL_REPAIR,
                'Balanced General Repair',
                'The existing recommended progressive curve for general repair. Nearby costs stay continuous, and markup declines as parts get more expensive.',
                'Pricing group',
                self::balancedPoints(),
            ),
            self::progressive(
                'higher-service-overhead',
                'Higher Service Overhead',
                'Higher parts contribution for shops whose overhead is recovered partly through parts. The increase is larger on mid-cost replacement parts than on expensive assemblies.',
                'Pricing group',
                self::points([
                    ['0.00', '0.00'],
                    ['1.00', '4.80'],
                    ['2.00', '8.40'],
                    ['5.00', '17.00'],
                    ['10.00', '29.00'],
                    ['25.00', '64.00'],
                    ['50.00', '118.00'],
                    ['100.00', '218.00'],
                    ['200.00', '418.00'],
                    ['500.00', '940.00'],
                    ['1000.00', '1720.00'],
                    ['2500.00', '3975.00'],
                    ['5000.00', '7550.00'],
                ]),
            ),
            self::progressive(
                'high-cost-assemblies',
                'High-Cost Assemblies',
                'A declining assembly curve. Expensive engines and transmissions keep a lower markup than general replacement parts, without using the general curve.',
                'Pricing group',
                self::assemblyPoints(),
            ),
            self::matrix(
                'matrix-competitive-retail',
                'Competitive Retail',
                'Traditional brackets with lower markups for price-sensitive retail work.',
                'Pricing group',
                self::rows([
                    ['0.00', '10.00', '120.00'],
                    ['10.01', '25.00', '90.00'],
                    ['25.01', '50.00', '70.00'],
                    ['50.01', '100.00', '55.00'],
                    ['100.01', '250.00', '45.00'],
                    ['250.01', '500.00', '38.00'],
                    ['500.01', '1000.00', '32.00'],
                    ['1000.01', '2500.00', '28.00'],
                    ['2500.01', null, '24.00'],
                ]),
            ),
            self::matrix(
                'matrix-balanced-general-repair',
                'Balanced General Repair',
                'A traditional declining bracket matrix for general repair. Bracket edges can still change price when cost crosses a band.',
                'Pricing group',
                self::rows([
                    ['0.00', '5.00', '180.00'],
                    ['5.01', '10.00', '150.00'],
                    ['10.01', '25.00', '120.00'],
                    ['25.01', '50.00', '110.00'],
                    ['50.01', '100.00', '95.00'],
                    ['100.01', '200.00', '85.00'],
                    ['200.01', '500.00', '70.00'],
                    ['500.01', '1000.00', '55.00'],
                    ['1000.01', '2500.00', '45.00'],
                    ['2500.01', null, '38.00'],
                ]),
            ),
            self::matrix(
                'matrix-higher-service-overhead',
                'Higher Service Overhead',
                'Traditional brackets with higher markups for shops that need more parts contribution.',
                'Pricing group',
                self::rows([
                    ['0.00', '5.00', '220.00'],
                    ['5.01', '10.00', '180.00'],
                    ['10.01', '25.00', '150.00'],
                    ['25.01', '50.00', '130.00'],
                    ['50.01', '100.00', '115.00'],
                    ['100.01', '200.00', '100.00'],
                    ['200.01', '500.00', '85.00'],
                    ['500.01', '1000.00', '70.00'],
                    ['1000.01', '2500.00', '55.00'],
                    ['2500.01', null, '45.00'],
                ]),
            ),
            self::matrix(
                'matrix-high-cost-assemblies',
                'High-Cost Assemblies',
                'Traditional brackets with a lower declining markup for expensive assemblies.',
                'Pricing group',
                self::rows([
                    ['0.00', '100.00', '55.00'],
                    ['100.01', '500.00', '45.00'],
                    ['500.01', '1000.00', '38.00'],
                    ['1000.01', '2500.00', '32.00'],
                    ['2500.01', '5000.00', '26.00'],
                    ['5000.01', null, '22.00'],
                ]),
            ),
            [
                'key' => self::ACTIVE_MATRIX,
                'name' => 'Current Active Matrix',
                'description' => 'Copies the shop’s currently active brackets into the draft.',
                'method' => PartsPricingMethod::Matrix->value,
                'scope' => 'group',
                'category_keys' => [],
                'category_label' => 'Pricing group',
                'source' => 'active_matrix',
                'replaces' => ['brackets'],
                'rows' => [],
            ],
            self::margin('35.00', 'A 35% line margin sells a $100 part for $153.85. This is a line-level target, not a blended historical margin.'),
            self::margin('40.00', 'A 40% line margin sells a $100 part for $166.67. This is a line-level target, not a blended historical margin.'),
            self::margin('45.00', 'A 45% line margin sells a $100 part for $181.82. This is a line-level target, not a blended historical margin.'),
            self::margin('50.00', 'A 50% line margin sells a $100 part for $200.00. This is a line-level target, not a blended historical margin.'),
            ...self::categoryPresets(),
        ];
    }

    /**
     * @return list<array{cost: string, sell: string}>
     */
    public static function balancedPoints(): array
    {
        return self::points([
            ['0.00', '0.00'],
            ['1.00', '4.00'],
            ['2.00', '7.00'],
            ['5.00', '14.00'],
            ['10.00', '24.00'],
            ['25.00', '52.00'],
            ['50.00', '98.00'],
            ['100.00', '185.00'],
            ['200.00', '355.00'],
            ['500.00', '795.00'],
            ['1000.00', '1480.00'],
            ['2500.00', '3500.00'],
            ['5000.00', '6800.00'],
        ]);
    }

    /**
     * @return list<array{cost: string, sell: string}>
     */
    public static function assemblyPoints(): array
    {
        return self::points([
            ['0.00', '0.00'],
            ['25.00', '48.00'],
            ['100.00', '168.00'],
            ['500.00', '760.00'],
            ['1000.00', '1420.00'],
            ['1750.00', '2380.00'],
            ['2500.00', '3275.00'],
            ['3500.00', '4410.00'],
            ['5000.00', '6100.00'],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function categoryPresets(): array
    {
        return [
            self::categoryMarkup('batteries-50', 'Starting Battery 50% Markup', 'A flat 50% markup for conventional starting batteries. This is a candidate starting point, not a required battery price.', ['batteries'], '50.00'),
            self::categoryMarkup('batteries-65', 'Starting Battery 65% Markup', 'A higher starting-battery markup for shops that do not price batteries as a loss leader.', ['batteries'], '65.00'),
            self::categoryMarkup('spark-plugs-45', 'Spark Plug 45% Markup', 'A moderate spark-plug markup. Adjust it after comparing local retail prices.', ['spark_plugs'], '45.00'),
            self::categoryMarkup('spark-plugs-70', 'Spark Plug 70% Markup', 'A higher spark-plug markup when the shop is not matching discount retail.', ['spark_plugs'], '70.00'),
            self::categoryMarkup('brake-pads-40', 'Brake Pad 40% Markup', 'A moderate brake-pad markup. Pads do not have to use a low commodity markup.', ['brake_pads'], '40.00'),
            self::categoryMarkup('brake-pads-60', 'Brake Pad 60% Markup', 'A higher brake-pad markup for shops that price friction parts closer to general repair.', ['brake_pads'], '60.00'),
            self::categoryMarkup('brake-rotors-35', 'Brake Rotor 35% Markup', 'A moderate rotor markup. Rotors can stay independent of pad pricing.', ['brake_rotors'], '35.00'),
            self::categoryMarkup('brake-rotors-55', 'Brake Rotor 55% Markup', 'A higher rotor markup when the shop is not matching discount retail.', ['brake_rotors'], '55.00'),
            self::categoryMarkup('wipers-50', 'Wiper Blade 50% Markup', 'A moderate wiper markup. Wipers can be priced above a low commodity markup.', ['wiper_blades'], '50.00'),
            self::categoryMarkup('wipers-80', 'Wiper Blade 80% Markup', 'A higher wiper markup for shops that treat blades as a convenience item.', ['wiper_blades'], '80.00'),
            self::categoryMarkup('filters-40', 'Filter 40% Markup', 'A moderate filter markup for oil, air, and cabin filters.', ['oil_filters', 'air_filters', 'cabin_filters'], '40.00'),
            self::categoryMarkup('filters-65', 'Filter 65% Markup', 'A higher filter markup. Filters do not have to be priced as low-markup commodities.', ['oil_filters', 'air_filters', 'cabin_filters'], '65.00'),
            [
                'key' => 'fluids-assigned-matrix',
                'name' => 'Use Assigned Fluids Matrix',
                'description' => 'Keeps fluids on the assigned fluids matrix instead of the general replacement rule.',
                'method' => PartsPricingCategoryCatalog::POLICY_INHERIT,
                'scope' => 'category',
                'category_keys' => ['fluids'],
                'category_label' => 'Fluids',
                'replaces' => ['category policy'],
                'policy' => PartsPricingCategoryCatalog::POLICY_INHERIT,
            ],
            self::categoryMarkup('fluids-30', 'Fluids 30% Markup', 'A flat 30% fluids markup. This is one starting point, not a required fluids price.', ['fluids'], '30.00'),
            self::categoryMarkup('fluids-45', 'Fluids 45% Markup', 'A higher fluids markup for shops that do not use a low fluids markup.', ['fluids'], '45.00'),
            self::categoryMarkup('hardware-80', 'Hardware 80% Markup', 'A moderate markup for hardware, seals, gaskets, and similar consumables.', ['hardware_seals'], '80.00'),
            self::categoryMarkup('hardware-120', 'Hardware 120% Markup', 'A higher consumables markup. Small hardware often carries more markup than expensive assemblies.', ['hardware_seals'], '120.00'),
            [
                'key' => 'assemblies-declining-curve',
                'name' => 'High-Cost Assembly Curve',
                'description' => 'A dedicated declining progressive curve for engines, transmissions, and other high-cost assemblies.',
                'method' => PartsPricingMethod::Progressive->value,
                'scope' => 'category',
                'category_keys' => ['high_cost_assemblies'],
                'category_label' => 'Engines, Transmissions, and Other High-Cost Assemblies',
                'replaces' => ['category policy', 'reference points', 'gross profit adjustment'],
                'policy' => PartsPricingCategoryCatalog::POLICY_PROGRESSIVE,
                'points' => self::assemblyPoints(),
                'gross_profit_adjustment' => '100.00',
            ],
            [
                'key' => 'assemblies-declining-matrix',
                'name' => 'High-Cost Assembly Brackets',
                'description' => 'Traditional declining brackets for expensive assemblies.',
                'method' => PartsPricingMethod::Matrix->value,
                'scope' => 'category',
                'category_keys' => ['high_cost_assemblies'],
                'category_label' => 'Engines, Transmissions, and Other High-Cost Assemblies',
                'replaces' => ['category policy', 'brackets'],
                'policy' => PartsPricingCategoryCatalog::POLICY_MATRIX,
                'rows' => self::rows([
                    ['0.00', '100.00', '55.00'],
                    ['100.01', '500.00', '45.00'],
                    ['500.01', '1000.00', '38.00'],
                    ['1000.01', '2500.00', '32.00'],
                    ['2500.01', '5000.00', '26.00'],
                    ['5000.01', null, '22.00'],
                ]),
                'markup_percentage' => '',
            ],
            self::categoryMarkup('no-markup', 'No-Markup Work', 'Prices matching parts at acquisition cost. Use this for warranty or other no-markup work.', [], '0.00', 'Any Category'),
            [
                'key' => 'preserve-historical',
                'name' => 'Preserve Historical Prices',
                'description' => 'Keeps the recorded selling price for matching parts instead of calculating a new price.',
                'method' => PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL,
                'scope' => 'category',
                'category_keys' => [],
                'category_label' => 'Warranty or No-Markup Work',
                'replaces' => ['category policy'],
                'policy' => PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL,
            ],
        ];
    }

    /**
     * @param  list<array{cost: string, sell: string}>  $points
     * @return array<string, mixed>
     */
    private static function progressive(string $key, string $name, string $description, string $categoryLabel, array $points): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'description' => $description,
            'method' => PartsPricingMethod::Progressive->value,
            'scope' => 'group',
            'category_keys' => [],
            'category_label' => $categoryLabel,
            'replaces' => ['reference points', 'gross profit adjustment'],
            'points' => $points,
            'gross_profit_adjustment' => '100.00',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private static function matrix(string $key, string $name, string $description, string $categoryLabel, array $rows): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'description' => $description,
            'method' => PartsPricingMethod::Matrix->value,
            'scope' => 'group',
            'category_keys' => [],
            'category_label' => $categoryLabel,
            'replaces' => ['brackets'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function margin(string $margin, string $description): array
    {
        return [
            'key' => 'margin-'.str_replace('.00', '', $margin),
            'name' => $margin.'% Gross Margin',
            'description' => $description,
            'method' => PartsPricingMethod::TargetGrossMargin->value,
            'scope' => 'group',
            'category_keys' => [],
            'category_label' => 'Pricing group',
            'replaces' => ['target gross margin'],
            'target_gross_margin' => $margin,
        ];
    }

    /**
     * @param  list<string>  $categoryKeys
     * @return array<string, mixed>
     */
    private static function categoryMarkup(string $key, string $name, string $description, array $categoryKeys, string $markup, ?string $categoryLabel = null): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'description' => $description,
            'method' => PartsPricingMethod::Matrix->value,
            'scope' => 'category',
            'category_keys' => $categoryKeys,
            'category_label' => $categoryLabel ?? implode(', ', $categoryKeys),
            'replaces' => ['category policy', 'markup'],
            'policy' => PartsPricingCategoryCatalog::POLICY_MATRIX,
            'markup_percentage' => $markup,
            'rows' => [[
                'min_cost' => '0.00',
                'max_cost' => null,
                'markup_percentage' => $markup,
                'sort_order' => 1,
            ]],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{cost: string, sell: string}>
     */
    private static function points(array $pairs): array
    {
        return array_map(fn (array $pair): array => ['cost' => $pair[0], 'sell' => $pair[1]], $pairs);
    }

    /**
     * @param  list<array{0: string, 1: string|null, 2: string}>  $rows
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows): array
    {
        return array_map(fn (array $row, int $index): array => [
            'min_cost' => $row[0],
            'max_cost' => $row[1],
            'markup_percentage' => $row[2],
            'sort_order' => $index + 1,
        ], $rows, array_keys($rows));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function normalizeRows(array $rows): array
    {
        return collect($rows)
            ->filter(fn ($row): bool => is_array($row))
            ->values()
            ->map(fn (array $row, int $index): array => [
                'min_cost' => (string) ($row['min_cost'] ?? '0.00'),
                'max_cost' => filled($row['max_cost'] ?? null) ? (string) $row['max_cost'] : null,
                'markup_percentage' => (string) ($row['markup_percentage'] ?? '0.00'),
                'sort_order' => $index + 1,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  array<string, mixed>  $activeMatrix
     * @return list<array{cost: string, sell: string, markup: string|null, margin: string|null}>
     */
    private static function examples(PartsPricingCalculator $calculator, array $preset, array $activeMatrix): array
    {
        $matrix = self::exampleMatrix($preset, $activeMatrix);
        if ($matrix === null) {
            return [];
        }

        $examples = [];
        foreach ([1000, 10000, 100000] as $costCents) {
            $suggestion = $calculator->suggest($costCents, $matrix);
            if ($suggestion === null) {
                continue;
            }
            $examples[] = [
                'cost' => number_format($costCents / 100, 2, '.', ''),
                'sell' => number_format($suggestion['suggested_price_cents'] / 100, 2, '.', ''),
                'markup' => $suggestion['markup_percentage'],
                'margin' => $suggestion['margin_percentage'],
            ];
        }

        return $examples;
    }

    /**
     * @param  array<string, mixed>  $preset
     * @param  array<string, mixed>  $activeMatrix
     * @return array<string, mixed>|null
     */
    private static function exampleMatrix(array $preset, array $activeMatrix): ?array
    {
        if (($preset['policy'] ?? null) === PartsPricingCategoryCatalog::POLICY_INHERIT
            || ($preset['policy'] ?? null) === PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL) {
            return null;
        }

        $method = (string) ($preset['method'] ?? PartsPricingMethod::Matrix->value);

        return [
            'key' => 'preset-example',
            'name' => (string) ($preset['name'] ?? 'Preset'),
            'pricing_method' => in_array($method, [PartsPricingMethod::Matrix->value, PartsPricingMethod::TargetGrossMargin->value, PartsPricingMethod::Progressive->value], true)
                ? $method
                : PartsPricingMethod::Matrix->value,
            'rows' => $preset['rows'] ?? ($activeMatrix['rows'] ?? []),
            'progressive_points' => $preset['points'] ?? [],
            'gross_profit_adjustment' => $preset['gross_profit_adjustment'] ?? '100.00',
            'target_gross_margin' => $preset['target_gross_margin'] ?? '40.00',
            'extrapolation' => 'final_ratio',
        ];
    }

    /**
     * @param  array<string, mixed>  $preset
     */
    private static function replacesLabel(array $preset): string
    {
        $replaces = $preset['replaces'] ?? [];

        return $replaces === []
            ? 'Loading this preset updates only the selected draft.'
            : 'Loading replaces '.implode(', ', $replaces).' on the selected draft only.';
    }
}
