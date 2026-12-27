<?php

namespace App\Ark\Operations\PartsPricing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Normalizes pricing-method fields stored on a parts matrix definition.
 * Missing method means the traditional Parts Matrix, so existing shops stay unchanged.
 */
final class PartsPricingConfiguration
{
    public const METHOD_FIELDS = [
        'pricing_method',
        'target_gross_margin',
        'progressive_points',
        'gross_profit_adjustment',
        'extrapolation',
        'pricing_revision',
    ];

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    public static function methodFields(array $matrix): array
    {
        $method = PartsPricingMethod::tryFrom((string) ($matrix['pricing_method'] ?? '')) ?? PartsPricingMethod::Matrix;

        if ($method === PartsPricingMethod::Matrix && ! self::hasExplicitMethod($matrix)) {
            return [];
        }

        $fields = [
            'pricing_method' => $method->value,
            'pricing_revision' => max(1, (int) ($matrix['pricing_revision'] ?? 1)),
        ];

        if ($method === PartsPricingMethod::TargetGrossMargin) {
            $fields['target_gross_margin'] = self::money((string) ($matrix['target_gross_margin'] ?? '0'));
        }

        if ($method === PartsPricingMethod::Progressive) {
            $fields['progressive_points'] = collect($matrix['progressive_points'] ?? [])
                ->filter(fn ($point): bool => is_array($point))
                ->map(fn (array $point): array => [
                    'cost' => self::money((string) ($point['cost'] ?? '0')),
                    'sell' => self::money((string) ($point['sell'] ?? '0')),
                ])
                ->values()
                ->all();
            $fields['gross_profit_adjustment'] = self::money((string) ($matrix['gross_profit_adjustment'] ?? '100.00'));
            $fields['extrapolation'] = (string) ($matrix['extrapolation'] ?? PartsPricingCalculator::EXTRAPOLATION_FINAL_RATIO);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public static function preserveStoredMethod(array $matrix, array $stored): array
    {
        if (self::hasExplicitMethod($matrix)) {
            return [...$matrix, ...self::methodFields($matrix)];
        }

        foreach (self::METHOD_FIELDS as $field) {
            if (array_key_exists($field, $stored)) {
                $matrix[$field] = $stored[$field];
            }
        }

        return $matrix;
    }

    /**
     * @param  array<string, mixed>  $matrix
     */
    public static function hasExplicitMethod(array $matrix): bool
    {
        return array_key_exists('pricing_method', $matrix) && filled($matrix['pricing_method']);
    }

    /**
     * @param  array<string, mixed>  $suggestion
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    public static function provenance(?array $suggestion, array $preview): array
    {
        return [
            'pricing_method' => $suggestion['pricing_method'] ?? PartsPricingMethod::Matrix->value,
            'pricing_matrix_key' => $preview['pricing_matrix_key'] ?? null,
            'pricing_matrix_name' => $preview['pricing_matrix_name'] ?? null,
            'pricing_revision' => $suggestion['pricing_revision'] ?? 1,
            'acquisition_cost_cents' => $preview['part_cost_cents'] ?? null,
            'computed_selling_price_cents' => $preview['matrix_suggested_price_cents'] ?? null,
            'stored_selling_price_cents' => $preview['unit_price_cents'] ?? null,
            'is_overridden' => (bool) ($preview['is_overridden'] ?? false),
            'pricing_mode' => $preview['pricing_mode'] ?? null,
            'category' => $suggestion['category'] ?? null,
            'category_confidence' => $suggestion['category_confidence'] ?? null,
            'category_policy' => $suggestion['category_policy'] ?? null,
            'category_policy_applied' => (bool) ($suggestion['category_policy_applied'] ?? false),
        ];
    }

    private static function money(string $value): string
    {
        return BigDecimal::of($value)->toScale(2, RoundingMode::HALF_UP)->__toString();
    }
}
