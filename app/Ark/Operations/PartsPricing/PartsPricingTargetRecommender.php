<?php

namespace App\Ark\Operations\PartsPricing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Deterministic search for a gross-profit adjustment that approaches a target blended margin.
 * Produces a draft only. Never activates pricing or reprices repair orders.
 */
class PartsPricingTargetRecommender
{
    public function __construct(
        private readonly PartsPricingHistoricalSimulator $simulator,
        private readonly PartsPricingCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $draftMatrix
     * @return array<string, mixed>
     */
    public function recommend(
        Carbon $from,
        Carbon $to,
        array $draftMatrix,
        string $targetMargin,
        string $scope,
        bool $repriceOverrides = true,
        array $options = [],
    ): array {
        if (! is_numeric($targetMargin) || BigDecimal::of($targetMargin)->isLessThan(0) || BigDecimal::of($targetMargin)->isGreaterThanOrEqualTo(100)) {
            return [
                'ok' => false,
                'message' => 'Enter a target gross margin below 100%.',
            ];
        }

        if (! in_array($scope, ['repriceable_retail', 'entire_population'], true)) {
            return [
                'ok' => false,
                'message' => 'Choose whether the target applies to repriceable retail parts or the entire simulated parts population.',
            ];
        }

        $errors = $this->calculator->validationErrors([
            ...$draftMatrix,
            'pricing_method' => PartsPricingMethod::Progressive->value,
            'gross_profit_adjustment' => '100.00',
        ]);

        if ($errors !== []) {
            return ['ok' => false, 'message' => $errors[0], 'errors' => $errors];
        }

        $simulateOptions = [
            'reprice_overrides' => $repriceOverrides,
            'preserve_restricted_channels' => true,
            'population' => $options['population'] ?? 'completed_sold',
            'include_active_comparison' => false,
        ];
        if (isset($options['lines'])) {
            $simulateOptions['lines'] = $options['lines'];
        }

        $baseline = $this->simulator->simulate($from, $to, $draftMatrix, $simulateOptions);

        if (($baseline['ok'] ?? false) !== true) {
            return $baseline;
        }

        if (($baseline['repriced_line_count'] ?? 0) < 1) {
            return [
                'ok' => false,
                'message' => 'Insufficient historical transactions are available for a recommendation.',
                'simulation' => $baseline,
            ];
        }

        $low = BigDecimal::of(PartsPricingCalculator::ADJUSTMENT_MIN);
        $high = BigDecimal::of(PartsPricingCalculator::ADJUSTMENT_MAX);
        $best = null;
        $bestDistance = null;

        for ($i = 0; $i < 16; $i++) {
            $mid = $low->plus($high)->dividedBy(2, 2, RoundingMode::HALF_UP);
            $candidate = [...$draftMatrix, 'gross_profit_adjustment' => $mid->__toString()];
            $result = $this->simulator->simulate($from, $to, $candidate, $simulateOptions);
            $achieved = $scope === 'repriceable_retail'
                ? ($result['simulated_retail_weighted_margin'] ?? null)
                : ($result['simulated_weighted_margin'] ?? null);

            if ($achieved === null) {
                return [
                    'ok' => false,
                    'message' => 'Unknown costs prevent a reliable recommendation.',
                    'simulation' => $result,
                ];
            }

            $distance = BigDecimal::of($achieved)->minus($targetMargin)->abs();

            if ($bestDistance === null || $distance->isLessThan($bestDistance)) {
                $bestDistance = $distance;
                $best = ['adjustment' => $mid->__toString(), 'simulation' => $result, 'achieved' => $achieved];
            }

            if (BigDecimal::of($achieved)->isLessThan($targetMargin)) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        $draft = [
            ...$draftMatrix,
            'pricing_method' => PartsPricingMethod::Progressive->value,
            'gross_profit_adjustment' => $best['adjustment'],
        ];

        $reason = null;
        $achieved = BigDecimal::of($best['achieved']);
        $target = BigDecimal::of($targetMargin);

        if ($achieved->minus($target)->abs()->isGreaterThan('0.25')) {
            $reason = $scope === 'entire_population'
                ? 'Restricted channels prevent reaching the requested blended margin within the allowed adjustment range.'
                : 'The configured curve and adjustment limits constrain the achievable retail margin.';
        }

        return [
            'ok' => true,
            'activated' => false,
            'scope' => $scope,
            'scope_label' => $scope === 'repriceable_retail'
                ? 'Repriceable retail parts'
                : 'Entire simulated parts population, including preserved channels',
            'target_margin' => $target->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'achieved_margin' => $best['achieved'],
            'gross_profit_adjustment' => $best['adjustment'],
            'reason' => $reason,
            'draft' => $draft,
            'simulation' => $best['simulation'],
            'disclaimer' => 'This recommendation is a draft based on historical quantities and costs. Review it before activation. It does not change repair orders.',
        ];
    }
}
