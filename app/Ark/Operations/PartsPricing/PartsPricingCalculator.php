<?php

namespace App\Ark\Operations\PartsPricing;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Canonical automatic parts price calculation.
 *
 * Matrix brackets, flat target gross margin, and progressive interpolation
 * all resolve here. Callers must not reimplement these formulas.
 */
class PartsPricingCalculator
{
    public const ADJUSTMENT_MIN = '50.00';

    public const ADJUSTMENT_MAX = '150.00';

    public const EXTRAPOLATION_FINAL_RATIO = 'final_ratio';

    public const MAX_PROGRESSIVE_POINTS = 30;

    public const MAX_REFERENCE_DOLLARS = '999999.99';

    private const MAX_VALIDATION_SAMPLES = 20000;

    private const EXHAUSTIVE_SEGMENT_CENTS = 250;

    public function __construct(
        private readonly EstimateTotalsCalculator $totals,
    ) {}

    /**
     * @param  array<string, mixed>  $matrix
     * @return array{
     *     matrix_key: string,
     *     matrix_name: string,
     *     pricing_method: string,
     *     pricing_revision: int,
     *     markup_percentage: string|null,
     *     margin_percentage: string|null,
     *     suggested_price_cents: int,
     *     gross_profit_cents: int,
     *     acquisition_cost_cents: int
     * }|null
     */
    public function suggest(int $costCents, array $matrix): ?array
    {
        if ($costCents < 0) {
            return null;
        }

        $method = $this->method($matrix);

        $suggested = match ($method) {
            PartsPricingMethod::Matrix => $this->matrixSuggestion($costCents, $matrix),
            PartsPricingMethod::TargetGrossMargin => $this->targetMarginPriceCents($costCents, $matrix),
            PartsPricingMethod::Progressive => $this->progressivePriceCents($costCents, $matrix),
        };

        if ($suggested === null) {
            return null;
        }

        return [
            'matrix_key' => (string) ($matrix['key'] ?? ''),
            'matrix_name' => (string) ($matrix['name'] ?? ''),
            'pricing_method' => $method->value,
            'pricing_revision' => (int) ($matrix['pricing_revision'] ?? 1),
            'markup_percentage' => $suggested['markup_percentage'],
            'margin_percentage' => $suggested['margin_percentage'],
            'suggested_price_cents' => $suggested['suggested_price_cents'],
            'gross_profit_cents' => $suggested['suggested_price_cents'] - $costCents,
            'acquisition_cost_cents' => $costCents,
        ];
    }

    public function method(array $matrix): PartsPricingMethod
    {
        return PartsPricingMethod::tryFrom((string) ($matrix['pricing_method'] ?? PartsPricingMethod::Matrix->value))
            ?? PartsPricingMethod::Matrix;
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return list<string>
     */
    public function validationErrors(array $matrix): array
    {
        $method = PartsPricingMethod::tryFrom((string) ($matrix['pricing_method'] ?? PartsPricingMethod::Matrix->value));

        if ($method === null) {
            return ['Choose Parts Matrix, Target Gross Margin, or Progressive Pricing.'];
        }

        return match ($method) {
            PartsPricingMethod::Matrix => [],
            PartsPricingMethod::TargetGrossMargin => $this->targetMarginErrors($matrix),
            PartsPricingMethod::Progressive => $this->progressiveErrors($matrix),
        };
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array{suggested_price_cents: int, markup_percentage: string|null, margin_percentage: string|null}|null
     */
    private function matrixSuggestion(int $costCents, array $matrix): ?array
    {
        foreach ($matrix['rows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $suggestedPriceCents = $this->totals->matrixSuggestedPriceCentsForRows($costCents, [$row]);

            if ($suggestedPriceCents === null) {
                continue;
            }

            return [
                'suggested_price_cents' => $suggestedPriceCents,
                'markup_percentage' => isset($row['markup_percentage']) ? (string) $row['markup_percentage'] : null,
                'margin_percentage' => isset($row['margin_percentage']) ? (string) $row['margin_percentage'] : null,
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array{suggested_price_cents: int, markup_percentage: null, margin_percentage: string}|null
     */
    private function targetMarginPriceCents(int $costCents, array $matrix): ?array
    {
        if ($costCents <= 0 || $this->targetMarginErrors($matrix) !== []) {
            return null;
        }

        $margin = BigDecimal::of((string) $matrix['target_gross_margin']);
        $sell = BigDecimal::of($costCents)
            ->dividedBy(
                BigDecimal::one()->minus($margin->dividedBy(100, 8, RoundingMode::HALF_UP)),
                0,
                RoundingMode::HALF_UP,
            )
            ->toInt();

        return [
            'suggested_price_cents' => max($sell, $costCents),
            'markup_percentage' => $this->totals->costMarkupPercentage($costCents, max($sell, $costCents)),
            'margin_percentage' => $margin->toScale(2, RoundingMode::HALF_UP)->__toString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array{suggested_price_cents: int, markup_percentage: string|null, margin_percentage: string|null}|null
     */
    private function progressivePriceCents(int $costCents, array $matrix): ?array
    {
        if ($costCents <= 0 || ! $this->progressivePointsAreCalculable($matrix)) {
            return null;
        }

        $baseline = $this->interpolateSellCents($costCents, $matrix['progressive_points']);
        $sell = $this->applyGrossProfitAdjustment(
            $costCents,
            $baseline,
            (string) ($matrix['gross_profit_adjustment'] ?? '100.00'),
        );

        return [
            'suggested_price_cents' => $sell,
            'markup_percentage' => $this->totals->costMarkupPercentage($costCents, $sell),
            'margin_percentage' => $this->totals->grossMarginPercentage($costCents, $sell, 2),
        ];
    }

    /**
     * Linear interpolation of selling price between adjacent reference points.
     * Costs above the last point continue that point's selling-price-to-cost ratio.
     *
     * @param  list<array{cost: string|int|float, sell: string|int|float}>  $points
     */
    public function interpolateSellCents(int $costCents, array $points): int
    {
        $normalized = $this->normalizedPoints($points);
        $cost = BigDecimal::of($costCents)->dividedBy(100, 4, RoundingMode::UNNECESSARY);
        $first = $normalized[0];
        $last = $normalized[array_key_last($normalized)];

        if ($cost->isLessThanOrEqualTo(BigDecimal::of($first['cost']))) {
            $originCost = BigDecimal::of($first['cost']);

            if ($originCost->isZero()) {
                return $this->dollarsToCents(BigDecimal::of($first['sell']));
            }

            $ratio = $cost->dividedBy($originCost, 8, RoundingMode::HALF_UP);

            return $this->dollarsToCents(BigDecimal::of($first['sell'])->multipliedBy($ratio));
        }

        if ($cost->isGreaterThan(BigDecimal::of($last['cost']))) {
            $ratio = BigDecimal::of($last['sell'])->dividedBy(BigDecimal::of($last['cost']), 8, RoundingMode::HALF_UP);

            return $this->dollarsToCents($cost->multipliedBy($ratio));
        }

        for ($i = 1; $i < count($normalized); $i++) {
            $left = $normalized[$i - 1];
            $right = $normalized[$i];
            $rightCost = BigDecimal::of($right['cost']);

            if ($cost->isGreaterThan($rightCost)) {
                continue;
            }

            $leftCost = BigDecimal::of($left['cost']);
            $span = $rightCost->minus($leftCost);
            $portion = $cost->minus($leftCost)->dividedBy($span, 8, RoundingMode::HALF_UP);
            $sell = BigDecimal::of($left['sell'])->plus(
                BigDecimal::of($right['sell'])->minus(BigDecimal::of($left['sell']))->multipliedBy($portion)
            );

            return $this->dollarsToCents($sell);
        }

        return $this->dollarsToCents(BigDecimal::of($last['sell']));
    }

    public function applyGrossProfitAdjustment(int $costCents, int $baselineSellCents, string $adjustment): int
    {
        $factor = BigDecimal::of($adjustment)->dividedBy(100, 6, RoundingMode::HALF_UP);
        $grossProfit = BigDecimal::of($baselineSellCents - $costCents);
        $adjustedProfit = $grossProfit->multipliedBy($factor)->toScale(0, RoundingMode::HALF_UP);

        return max($costCents + $adjustedProfit->toInt(), $costCents);
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return list<string>
     */
    private function targetMarginErrors(array $matrix): array
    {
        $raw = $matrix['target_gross_margin'] ?? null;

        if (! is_numeric($raw)) {
            return ['Enter a target gross margin below 100%.'];
        }

        $margin = BigDecimal::of((string) $raw);

        if ($margin->isLessThan(0) || $margin->isGreaterThanOrEqualTo(100)) {
            return ['Target gross margin must be at least 0% and below 100%.'];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return list<string>
     */
    private function progressiveErrors(array $matrix): array
    {
        $points = $matrix['progressive_points'] ?? null;

        if (! is_array($points) || count($points) < 2) {
            return ['Progressive Pricing needs at least two reference points.'];
        }

        if (count($points) > self::MAX_PROGRESSIVE_POINTS) {
            return ['Progressive Pricing can use at most '.self::MAX_PROGRESSIVE_POINTS.' reference points.'];
        }

        $errors = [];
        $normalized = [];
        $seen = [];

        foreach ($points as $point) {
            if (! is_array($point) || ! is_numeric($point['cost'] ?? null) || ! is_numeric($point['sell'] ?? null)) {
                $errors[] = 'Each reference point needs an acquisition cost and a selling price.';

                continue;
            }

            $cost = BigDecimal::of((string) $point['cost']);
            $sell = BigDecimal::of((string) $point['sell']);

            if ($cost->isNegative() || $sell->isNegative()) {
                $errors[] = 'Reference points cannot use negative amounts.';
            }

            $limit = BigDecimal::of(self::MAX_REFERENCE_DOLLARS);

            if ($cost->isGreaterThan($limit) || $sell->isGreaterThan($limit)) {
                $errors[] = 'Reference points cannot exceed $'.self::MAX_REFERENCE_DOLLARS.'. Higher costs still use the extrapolation rule.';
            }

            if ($sell->isLessThan($cost)) {
                $errors[] = 'Selling price cannot be below acquisition cost.';
            }

            if ($sell->isGreaterThan(0) && $cost->isGreaterThan(0)) {
                $margin = $sell->minus($cost)->dividedBy($sell, 6, RoundingMode::HALF_UP);

                if ($margin->isGreaterThanOrEqualTo(1)) {
                    $errors[] = 'Gross margin must stay below 100%.';
                }
            }

            $costKey = $cost->toScale(2, RoundingMode::HALF_UP)->__toString();

            if (isset($seen[$costKey])) {
                $errors[] = 'Reference points cannot repeat the same acquisition cost.';
            }

            $seen[$costKey] = true;
            $normalized[] = ['cost' => $cost, 'sell' => $sell];
        }

        if ($errors !== []) {
            return array_values(array_unique($errors));
        }

        for ($i = 1; $i < count($normalized); $i++) {
            $prev = $normalized[$i - 1];
            $curr = $normalized[$i];

            if (! $curr['cost']->isGreaterThan($prev['cost'])) {
                $errors[] = 'Acquisition cost reference points must increase. They are not reordered automatically.';
            }

            if ($curr['sell']->isLessThan($prev['sell'])) {
                $errors[] = 'Selling prices must not decrease as acquisition cost increases.';
            }

            $prevProfit = $prev['sell']->minus($prev['cost']);
            $currProfit = $curr['sell']->minus($curr['cost']);

            if ($currProfit->isLessThan($prevProfit)) {
                $errors[] = 'Gross profit must not decrease as acquisition cost increases.';
            }

            if ($prev['cost']->isGreaterThan(0) && $curr['cost']->isGreaterThan(0)) {
                $prevRatio = $prev['sell']->dividedBy($prev['cost'], 8, RoundingMode::HALF_UP);
                $currRatio = $curr['sell']->dividedBy($curr['cost'], 8, RoundingMode::HALF_UP);

                if ($currRatio->isGreaterThan($prevRatio)) {
                    $errors[] = 'Selling-price-to-cost ratios must not increase as acquisition cost increases.';
                }
            }
        }

        $adjustment = (string) ($matrix['gross_profit_adjustment'] ?? '100.00');

        if (! is_numeric($adjustment)) {
            $errors[] = 'Enter a gross profit adjustment between 50% and 150%.';
        } else {
            $factor = BigDecimal::of($adjustment);

            if ($factor->isLessThan(self::ADJUSTMENT_MIN) || $factor->isGreaterThan(self::ADJUSTMENT_MAX)) {
                $errors[] = 'Gross profit adjustment must be between 50% and 150%.';
            }
        }

        $extrapolation = (string) ($matrix['extrapolation'] ?? self::EXTRAPOLATION_FINAL_RATIO);

        if ($extrapolation !== self::EXTRAPOLATION_FINAL_RATIO) {
            $errors[] = 'Costs above the last reference point continue the final selling-price-to-cost ratio.';
        }

        if ($errors === []) {
            $errors = array_merge($errors, $this->interpolationInvariantErrors($matrix));
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return list<string>
     */
    private function interpolationInvariantErrors(array $matrix): array
    {
        $points = $this->normalizedPoints($matrix['progressive_points']);
        $samples = $this->validationSampleCents($points);

        if ($samples === null) {
            return ['This curve is too large to validate. Use fewer reference points or smaller amounts.'];
        }

        $previousSell = null;
        $adjustment = (string) ($matrix['gross_profit_adjustment'] ?? '100.00');

        foreach ($samples as $costCents) {
            $baseline = $this->interpolateSellCents($costCents, $matrix['progressive_points']);
            $sell = $this->applyGrossProfitAdjustment($costCents, $baseline, $adjustment);

            if ($sell < $costCents) {
                return ['Calculated selling price cannot fall below acquisition cost.'];
            }

            if ($previousSell !== null && $sell < $previousSell) {
                return ['A higher acquisition cost cannot produce a lower selling price.'];
            }

            $previousSell = $sell;
        }

        return [];
    }

    /**
     * Bounded sample set for curve invariants. Cost is checked at every cent on
     * short segments, and at rounding boundaries plus a fixed interior grid on
     * longer segments, so validation time does not grow with the last cost.
     *
     * @param  list<array{cost: string, sell: string}>  $points
     * @return list<int>|null
     */
    private function validationSampleCents(array $points): ?array
    {
        $samples = [1];
        $costs = [];

        foreach ($points as $point) {
            $cents = $this->dollarsToCents(BigDecimal::of($point['cost']));
            $costs[] = $cents;
            $samples[] = max(1, $cents - 1);
            $samples[] = max(1, $cents);
            $samples[] = $cents + 1;
        }

        $lastCostCents = $costs[array_key_last($costs)];
        $samples[] = $lastCostCents + 1;
        $samples[] = $lastCostCents + 10000;

        for ($i = 1; $i < count($costs); $i++) {
            $start = max(1, $costs[$i - 1]);
            $end = $costs[$i];
            $span = $end - $start;

            if ($span <= self::EXHAUSTIVE_SEGMENT_CENTS) {
                for ($cents = $start; $cents <= $end; $cents++) {
                    $samples[] = $cents;
                }

                continue;
            }

            $step = max(1, intdiv($span, 32));

            for ($cents = $start; $cents <= $end; $cents += $step) {
                $samples[] = $cents;
            }

            $samples[] = $end;
        }

        $samples = array_values(array_unique(array_filter($samples, fn (int $cents): bool => $cents > 0)));

        if (count($samples) > self::MAX_VALIDATION_SAMPLES) {
            return null;
        }

        sort($samples);

        return $samples;
    }

    /**
     * @param  array<string, mixed>  $matrix
     */
    private function progressivePointsAreCalculable(array $matrix): bool
    {
        $points = $matrix['progressive_points'] ?? null;

        if (! is_array($points) || count($points) < 2) {
            return false;
        }

        foreach ($points as $point) {
            if (! is_array($point) || ! is_numeric($point['cost'] ?? null) || ! is_numeric($point['sell'] ?? null)) {
                return false;
            }
        }

        $adjustment = (string) ($matrix['gross_profit_adjustment'] ?? '100.00');

        return is_numeric($adjustment);
    }

    /**
     * @param  list<array<string, mixed>>  $points
     * @return list<array{cost: string, sell: string}>
     */
    private function normalizedPoints(array $points): array
    {
        return collect($points)
            ->map(fn (array $point): array => [
                'cost' => BigDecimal::of((string) $point['cost'])->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'sell' => BigDecimal::of((string) $point['sell'])->toScale(2, RoundingMode::HALF_UP)->__toString(),
            ])
            ->values()
            ->all();
    }

    private function dollarsToCents(BigDecimal $dollars): int
    {
        return $dollars->multipliedBy(100)->toScale(0, RoundingMode::HALF_UP)->toInt();
    }
}
