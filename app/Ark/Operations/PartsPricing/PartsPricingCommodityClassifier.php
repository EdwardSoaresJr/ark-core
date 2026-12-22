<?php

namespace App\Ark\Operations\PartsPricing;

/**
 * Heuristic commodity labels for historical simulation overlays.
 * Never invents certainty: unmatched or ambiguous lines stay unclassified.
 * Existing matrix keys (fluids, warranty-no-markup) take precedence over description guesses.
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
     * @return array{category: string, confidence: 'matrix'|'high'|'low'|'none', reason: string}
     */
    public function classify(?string $matrixKey, ?string $description): array
    {
        $key = strtolower(trim((string) $matrixKey));
        if ($key === 'fluids') {
            return ['category' => self::FLUIDS, 'confidence' => 'matrix', 'reason' => 'pricing_matrix_key=fluids'];
        }
        if ($key === 'warranty-no-markup') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'matrix', 'reason' => 'warranty-no-markup matrix preserved'];
        }

        $text = strtolower(trim((string) $description));
        if ($text === '') {
            return ['category' => self::UNCLASSIFIED, 'confidence' => 'none', 'reason' => 'empty description'];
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
                'high' => ['/\boil\b/', '/\bcoolant\b/', '/\bantifreeze\b/', '/\bfluid\b/', '/\bbrake\s*fluid\b/', '/\btransmission\s*fluid\b/'],
                'low' => [],
            ],
        ];
    }
}
