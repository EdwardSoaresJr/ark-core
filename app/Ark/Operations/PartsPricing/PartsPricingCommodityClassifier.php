<?php

namespace App\Ark\Operations\PartsPricing;

/**
 * Commodity labels for live category policies and historical simulation.
 * Prefer assigned matrix keys and structured supplier metadata.
 * Ambiguous descriptions stay unclassified and do not trigger category pricing.
 */
final class PartsPricingCommodityClassifier
{
    public const FLUIDS = 'fluids';

    public const SPARK_PLUGS = 'spark_plugs';

    public const BRAKE_PADS = 'brake_pads';

    public const BRAKE_ROTORS = 'brake_rotors';

    public const BATTERIES = 'batteries';

    public const WIPER_BLADES = 'wiper_blades';

    public const OIL_FILTERS = 'oil_filters';

    public const AIR_FILTERS = 'air_filters';

    public const CABIN_FILTERS = 'cabin_filters';

    public const HARDWARE = 'hardware_seals';

    public const GENERAL = 'general_replacement';

    public const HIGH_COST = 'high_cost_assemblies';

    public const UNCLASSIFIED = 'unclassified';

    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<array<string, mixed>>  $categoryPolicies
     * @return array{category: string, confidence: 'matrix'|'structured'|'high'|'low'|'none', reason: string}
     */
    public function classify(?string $matrixKey, ?string $description, array $metadata = [], array $categoryPolicies = []): array
    {
        return $this->withoutArchived(
            $this->matchCategory($matrixKey, $description, $metadata, $categoryPolicies),
            $categoryPolicies,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<array<string, mixed>>  $categoryPolicies
     * @return array{category: string, confidence: 'matrix'|'structured'|'high'|'low'|'none', reason: string}
     */
    private function matchCategory(?string $matrixKey, ?string $description, array $metadata, array $categoryPolicies): array
    {
        $key = strtolower(trim((string) $matrixKey));
        if ($key === 'fluids') {
            return ['category' => self::FLUIDS, 'confidence' => 'matrix', 'reason' => 'pricing_matrix_key=fluids'];
        }
        if ($key === 'warranty-no-markup') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'matrix', 'reason' => 'warranty-no-markup matrix preserved'];
        }

        $structured = $this->structuredCategory($metadata, $description);
        if ($structured !== null) {
            return $structured;
        }

        $text = strtolower(trim((string) $description));
        if ($key === 'filters') {
            $filter = $text === '' ? null : $this->filterCategory($text);
            if ($filter !== null) {
                return ['category' => $filter, 'confidence' => 'matrix', 'reason' => 'pricing_matrix_key=filters'];
            }

            return ['category' => self::UNCLASSIFIED, 'confidence' => 'matrix', 'reason' => 'filters matrix is not a fluids overlay'];
        }

        $custom = $this->customMatrixCategory($key, $categoryPolicies);
        if ($custom !== null) {
            return $custom;
        }

        if ($text === '') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'none', 'reason' => 'empty description'];
        }

        $filter = $this->filterCategory($text);
        if ($filter !== null) {
            return ['category' => $filter, 'confidence' => 'high', 'reason' => 'filter description'];
        }

        if ($this->isHighCostAssembly($text)) {
            return ['category' => self::HIGH_COST, 'confidence' => 'high', 'reason' => 'high-cost assembly description'];
        }

        if ($this->isAmbiguous($text)) {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'none', 'reason' => 'ambiguous commodity description'];
        }

        foreach ($this->patterns() as $category => $rules) {
            foreach ($rules['high'] as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    return ['category' => $category, 'confidence' => 'high', 'reason' => $pattern];
                }
            }
        }

        $keyword = $this->customKeywordCategory($text, $categoryPolicies);
        if ($keyword !== null) {
            return $keyword;
        }

        foreach ($this->patterns() as $category => $rules) {
            foreach ($rules['low'] as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    return ['category' => $category, 'confidence' => 'low', 'reason' => $pattern];
                }
            }
        }

        return ['category' => self::UNCLASSIFIED, 'confidence' => 'none', 'reason' => 'no commodity pattern matched'];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<array<string, mixed>>  $categoryPolicies
     * @return array{category: string, confidence: string, reason: string, overlaps: list<array{category: string, reason: string}>}
     */
    public function explain(?string $matrixKey, ?string $description, array $metadata = [], array $categoryPolicies = []): array
    {
        $matched = $this->classify($matrixKey, $description, $metadata, $categoryPolicies);
        $overlaps = [];
        $text = strtolower(trim((string) $description));

        foreach ($categoryPolicies as $policy) {
            if (! is_array($policy) || ($policy['archived'] ?? false) === true) {
                continue;
            }
            foreach ($policy['classification_keywords'] ?? [] as $keyword) {
                $keyword = strtolower(trim((string) $keyword));
                if ($keyword !== '' && $text !== '' && str_contains($text, $keyword) && ($policy['key'] ?? '') !== $matched['category']) {
                    $overlaps[] = [
                        'category' => (string) $policy['key'],
                        'reason' => 'keyword "'.$keyword.'" also matches, but '.$matched['reason'].' takes precedence',
                    ];
                }
            }
        }

        return [
            ...$matched,
            'overlaps' => $overlaps,
        ];
    }

    /**
     * Flat markup matrix using existing Parts Matrix brackets (one open-ended row).
     *
     * @return array<string, mixed>
     */
    public static function flatMarkupMatrix(string $key, string $name, string $markupPercentage): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'pricing_method' => PartsPricingMethod::Matrix->value,
            'rows' => [[
                'min_cost' => '0.00',
                'max_cost' => null,
                'markup_percentage' => $markupPercentage,
                'sort_order' => 1,
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{category: string, confidence: 'structured', reason: string}|null
     */
    private function structuredCategory(array $metadata, ?string $description): ?array
    {
        $candidates = [
            $metadata['commodity_category'] ?? null,
            $metadata['part_type'] ?? null,
            $metadata['category'] ?? null,
        ];

        $snapshot = $metadata['parts_cart_snapshot'] ?? null;
        if (is_string($snapshot) && $snapshot !== '') {
            $decoded = json_decode($snapshot, true);
            $snapshot = is_array($decoded) ? $decoded : null;
        }
        if (is_array($snapshot)) {
            $candidates[] = $snapshot['commodity_category'] ?? null;
            $candidates[] = $snapshot['part_type'] ?? null;
            $candidates[] = $snapshot['category'] ?? null;
            $candidates[] = $snapshot['product_category'] ?? null;
        }

        $text = strtolower(trim((string) $description));

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeStructured((string) $candidate, $text);
            if ($normalized !== null) {
                return [
                    'category' => $normalized,
                    'confidence' => 'structured',
                    'reason' => 'structured supplier metadata',
                ];
            }
        }

        return null;
    }

    private function normalizeStructured(string $value, string $description): ?string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return null;
        }

        if (in_array($value, ['oil'], true)) {
            return null;
        }

        if (in_array($value, ['batteries', 'battery'], true) && $this->isHighVoltageBattery($description)) {
            return self::HIGH_COST;
        }

        return match (true) {
            in_array($value, ['fluids', 'fluid', 'lubricant', 'coolant', 'motor oil', 'engine oil'], true) => self::FLUIDS,
            in_array($value, ['spark_plugs', 'spark plug', 'spark plugs'], true) => self::SPARK_PLUGS,
            in_array($value, ['brake_pads', 'brake pad', 'brake pads'], true) => self::BRAKE_PADS,
            in_array($value, ['brake_rotors', 'brake rotor', 'brake rotors', 'brake disc', 'brake discs'], true) => self::BRAKE_ROTORS,
            in_array($value, ['batteries', 'battery'], true) => self::BATTERIES,
            in_array($value, ['wiper_blades', 'wiper', 'wiper blade', 'wiper blades'], true) => self::WIPER_BLADES,
            in_array($value, ['oil_filters', 'oil filter', 'oil filters'], true) => self::OIL_FILTERS,
            in_array($value, ['air_filters', 'air filter', 'air filters', 'engine air filter'], true) => self::AIR_FILTERS,
            in_array($value, ['cabin_filters', 'cabin filter', 'cabin filters', 'cabin air filter'], true) => self::CABIN_FILTERS,
            in_array($value, ['hardware_seals', 'hardware', 'seal', 'gasket'], true) => self::HARDWARE,
            in_array($value, ['high_cost_assemblies', 'engine assembly', 'transmission', 'high voltage battery'], true) => self::HIGH_COST,
            default => null,
        };
    }

    private function filterCategory(string $text): ?string
    {
        if (preg_match('/\b(housings?|lines?|coolers?)\b/', $text) === 1) {
            return null;
        }

        if (preg_match('/\bcabin\s+(?:air\s+)?filters?\b/', $text) === 1) {
            return self::CABIN_FILTERS;
        }
        if (preg_match('/\b(?:engine\s+)?air\s+filters?\b/', $text) === 1
            && preg_match('/\bcabin\b/', $text) !== 1) {
            return self::AIR_FILTERS;
        }
        if (preg_match('/\b(?:engine\s+)?oil\s+filters?\b/', $text) === 1) {
            return self::OIL_FILTERS;
        }

        return null;
    }

    private function isHighCostAssembly(string $text): bool
    {
        if ($this->isHighVoltageBattery($text)) {
            return true;
        }

        $lookalike = preg_match('/\b(oil|fluid|filter|mount|gasket|seal|sensor|hose|line|cooler|pump|solenoid|thermostat|housing|grommet|sprocket|tensioner|manifold)\b/', $text) === 1;
        if ($lookalike) {
            return false;
        }

        $normalized = trim(preg_replace('/[^a-z0-9]+/', ' ', $text) ?? $text);

        return preg_match('/\b(?:engine|motor)\s+assembly\b/', $text) === 1
            || preg_match('/\b(?:long|short)\s+block\b/', $text) === 1
            || preg_match('/\bcrate\s+engine\b/', $text) === 1
            || preg_match('/\bremanufactured\s+engine\b/', $text) === 1
            || preg_match('/\btransmission\s+assembly\b/', $text) === 1
            || preg_match('/\bremanufactured\s+transmission\b/', $text) === 1
            || preg_match('/\btransfer\s+case(?:\s+assembly)?\b/', $text) === 1
            || preg_match('/\bjdm\s+engine\b/', $text) === 1
            || preg_match('/\bmechatronic(?:\s+unit)?\b/', $text) === 1
            || in_array($normalized, ['engine', 'motor', 'transmission', 'used transmission', 'transmission used'], true)
            || preg_match('/^used\s+transmission\b/', $normalized) === 1
            || preg_match('/^transmission\s+used\b/', $normalized) === 1;
    }

    private function isHighVoltageBattery(string $text): bool
    {
        return preg_match('/\bbatter(?:y|ies)\b/', $text) === 1
            && preg_match('/\b(hv|hybrid|high[\s-]?voltage|traction)\b/', $text) === 1;
    }

    private function isAmbiguous(string $text): bool
    {
        $sparkAccessory = preg_match('/\bspark\s*plugs?\b/', $text) === 1
            && preg_match('/\b(wires?|coils?|boots?|cables?|sockets?|gap|tubes?|seals?)\b/', $text) === 1;
        $oilComponent = preg_match('/\boil\b/', $text) === 1
            && preg_match('/\b(filters?|lines?|housings?|coolers?|pumps?|seals?|gaskets?|pans?|drains?|sensors?|caps?|pressure|switches?)\b/', $text) === 1;
        $batteryAccessory = preg_match('/\bbatter(?:y|ies)\b/', $text) === 1
            && preg_match('/\b(cables?|terminals?|trays?|holds?|chargers?|testers?)\b/', $text) === 1;
        $fluidComponent = preg_match('/\b(coolant|antifreeze|fluid)\b/', $text) === 1
            && preg_match('/\b(housings?|filters?|lines?|pumps?|caps?|sensors?)\b/', $text) === 1;
        $brakeLookalike = preg_match('/\bbrake\b/', $text) === 1
            && preg_match('/\b(fluid|hose|line|sensor|hardware|clip)\b/', $text) === 1
            && preg_match('/\b(pads?|rotors?|discs?)\b/', $text) !== 1;

        return $sparkAccessory || $oilComponent || $batteryAccessory || $fluidComponent || $brakeLookalike;
    }

    /**
     * @param  list<array<string, mixed>>  $categoryPolicies
     * @return array{category: string, confidence: 'matrix', reason: string}|null
     */
    private function customMatrixCategory(string $matrixKey, array $categoryPolicies): ?array
    {
        if ($matrixKey === '') {
            return null;
        }

        foreach ($categoryPolicies as $policy) {
            if (! is_array($policy) || ($policy['archived'] ?? false) === true) {
                continue;
            }
            $keys = $policy['match_matrix_keys'] ?? [];
            if (in_array($matrixKey, $keys, true) || (($policy['assigned_matrix_key'] ?? null) === $matrixKey && ($policy['custom'] ?? false))) {
                return [
                    'category' => (string) $policy['key'],
                    'confidence' => 'matrix',
                    'reason' => 'custom category matrix assignment',
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $categoryPolicies
     * @return array{category: string, confidence: 'high', reason: string}|null
     */
    private function customKeywordCategory(string $text, array $categoryPolicies): ?array
    {
        foreach ($categoryPolicies as $policy) {
            if (! is_array($policy) || ($policy['archived'] ?? false) === true) {
                continue;
            }
            foreach ($policy['classification_keywords'] ?? [] as $keyword) {
                $keyword = strtolower(trim((string) $keyword));
                if ($keyword !== '' && str_contains($text, $keyword)) {
                    return [
                        'category' => (string) $policy['key'],
                        'confidence' => 'high',
                        'reason' => (($policy['custom'] ?? false) === true ? 'custom category keyword' : 'category keyword').' "'.$keyword.'"',
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @param  array{category: string, confidence: string, reason: string}  $classified
     * @param  list<array<string, mixed>>  $categoryPolicies
     * @return array{category: string, confidence: string, reason: string}
     */
    private function withoutArchived(array $classified, array $categoryPolicies): array
    {
        if ($classified['category'] === self::UNCLASSIFIED) {
            return $classified;
        }

        if (PartsPricingCategoryCatalog::isArchived($classified['category'], $categoryPolicies)) {
            return [
                'category' => self::UNCLASSIFIED,
                'confidence' => 'none',
                'reason' => $classified['category'].' is archived, so the assigned pricing group applies',
            ];
        }

        return $classified;
    }

    /**
     * @return array<string, array{high: list<string>, low: list<string>}>
     */
    private function patterns(): array
    {
        return [
            self::SPARK_PLUGS => [
                'high' => ['/\bspark\s*plugs?\b/', '/\biridium\s*plug\b/', '/\bplatinum\s*plug\b/'],
                'low' => ['/\bplug\b/'],
            ],
            self::BRAKE_PADS => [
                'high' => ['/\bbrake\s+pads?\b/', '/\bdisc\s+brake\s+pads?\b/'],
                'low' => [],
            ],
            self::BRAKE_ROTORS => [
                'high' => ['/\bbrake\s+rotors?\b/', '/\bbrake\s+discs?\b/'],
                'low' => [],
            ],
            self::BATTERIES => [
                'high' => ['/\bbatter(?:y|ies)\b/', '/\bagm\s*batter/', '/\bgroup\s*\d{1,3}\s*batter/'],
                'low' => [],
            ],
            self::WIPER_BLADES => [
                'high' => ['/\bwiper\s*blades?\b/', '/\bwiper\s*insert/', '/\bwindshield\s*wiper/'],
                'low' => ['/\bwiper\b/'],
            ],
            self::HARDWARE => [
                'high' => ['/\bo[\-\s]?rings?\b/', '/\bgasket\b/', '/\bseal\b/', '/\bhardware\b/', '/\bclip\b/', '/\bfasteners?\b/'],
                'low' => [],
            ],
            self::FLUIDS => [
                'high' => [
                    '/\b(?:motor|engine|gear|differential)\s+oil\b/',
                    '/\b(?:transmission|brake|power\s+steering)\s+fluid\b/',
                    '/\batf\b/',
                    '/\bcoolant\b/',
                    '/\bantifreeze\b/',
                    '/\bbrake\s*fluid\b/',
                ],
                'low' => [],
            ],
        ];
    }
}
