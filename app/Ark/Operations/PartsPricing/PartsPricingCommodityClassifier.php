<?php

namespace App\Ark\Operations\PartsPricing;

/**
 * Commodity labels for historical simulation overlays.
 * Prefer assigned matrix keys and structured supplier metadata.
 * Ambiguous descriptions stay unclassified and do not trigger commodity pricing.
 */
final class PartsPricingCommodityClassifier
{
    public const FLUIDS = 'fluids';

    public const SPARK_PLUGS = 'spark_plugs';

    public const BATTERIES = 'batteries';

    public const WIPER_BLADES = 'wiper_blades';

    public const HARDWARE = 'hardware_seals';

    public const GENERAL = 'general_replacement';

    public const UNCLASSIFIED = 'unclassified';

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{category: string, confidence: 'matrix'|'structured'|'high'|'low'|'none', reason: string}
     */
    public function classify(?string $matrixKey, ?string $description, array $metadata = []): array
    {
        $key = strtolower(trim((string) $matrixKey));
        if ($key === 'fluids') {
            return ['category' => self::FLUIDS, 'confidence' => 'matrix', 'reason' => 'pricing_matrix_key=fluids'];
        }
        if ($key === 'warranty-no-markup') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'matrix', 'reason' => 'warranty-no-markup matrix preserved'];
        }
        if ($key === 'filters') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'matrix', 'reason' => 'filters matrix is not a commodity overlay'];
        }

        $structured = $this->structuredCategory($metadata);
        if ($structured !== null) {
            return $structured;
        }

        $text = strtolower(trim((string) $description));
        if ($text === '') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'none', 'reason' => 'empty description'];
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
    private function structuredCategory(array $metadata): ?array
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

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeStructured((string) $candidate);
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

    private function normalizeStructured(string $value): ?string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return null;
        }

        return match (true) {
            in_array($value, ['fluids', 'fluid', 'lubricant', 'coolant', 'motor oil', 'engine oil'], true) => self::FLUIDS,
            in_array($value, ['spark_plugs', 'spark plug', 'spark plugs'], true) => self::SPARK_PLUGS,
            in_array($value, ['batteries', 'battery'], true) => self::BATTERIES,
            in_array($value, ['wiper_blades', 'wiper', 'wiper blade', 'wiper blades'], true) => self::WIPER_BLADES,
            in_array($value, ['hardware_seals', 'hardware', 'seal', 'gasket'], true) => self::HARDWARE,
            default => null,
        };
    }

    private function isAmbiguous(string $text): bool
    {
        $sparkAccessory = preg_match('/\bspark\s*plugs?\b/', $text) === 1
            && preg_match('/\b(wires?|coils?|boots?|cables?|sockets?|gap)\b/', $text) === 1;
        $oilComponent = preg_match('/\boil\b/', $text) === 1
            && preg_match('/\b(filters?|lines?|housings?|coolers?|pumps?|seals?|gaskets?|pans?|drains?|sensors?|caps?|pressure|switches?)\b/', $text) === 1;
        $batteryAccessory = preg_match('/\bbatter(?:y|ies)\b/', $text) === 1
            && preg_match('/\b(cables?|terminals?|trays?|holds?|chargers?|testers?)\b/', $text) === 1;
        $highVoltageBattery = preg_match('/\bbatter(?:y|ies)\b/', $text) === 1
            && preg_match('/\b(hv|hybrid|high[\s-]?voltage|traction)\b/', $text) === 1;
        $fluidComponent = preg_match('/\b(coolant|antifreeze|fluid)\b/', $text) === 1
            && preg_match('/\b(housings?|filters?|lines?|pumps?|caps?|sensors?)\b/', $text) === 1;

        return $sparkAccessory || $oilComponent || $batteryAccessory || $highVoltageBattery || $fluidComponent;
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
