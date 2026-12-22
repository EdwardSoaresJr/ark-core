<?php

namespace App\Ark\Operations\PartsPricing;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\PartLineSource;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only multi-scenario historical comparison for owner pricing review.
 * Never writes repair orders, drafts, or activations.
 */
class PartsPricingScenarioComparator
{
    public const EXCEPTIONAL_LINE_CENTS = 5000;

    public const EXCEPTIONAL_ORDER_CENTS = 10000;

    public function __construct(
        private readonly PartsPricingCalculator $calculator,
        private readonly EstimateTotalsCalculator $totals,
        private readonly PartsPricingCommodityClassifier $classifier,
        private readonly PartsPricingTargetRecommender $recommender,
        private readonly PartsPricingHistoricalSimulator $simulator,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function compare(Carbon $from, Carbon $to, array $options = []): array
    {
        $settings = ShopSettings::current();
        $matrixKey = (string) ($options['matrix_key'] ?? ($settings->defaultPartsMatrix()['key'] ?? 'aft-parts'));
        $stored = $settings->partsMatrixByKey($matrixKey) ?? $settings->defaultPartsMatrix();
        $active = is_array($stored) ? $stored : [];
        $fluids = $settings->partsMatrixByKey('fluids') ?? collect(ShopSettings::DEFAULT_PARTS_MATRICES)->firstWhere('key', 'fluids');
        $preset = PartsPricingPresets::find(PartsPricingPresets::LUGSNPLUGS_RECOMMENDED);
        $population = PartsPricingHistoricalSimulator::normalizePopulation($options['population'] ?? PartsPricingHistoricalSimulator::POPULATION_COMPLETED_SOLD);
        $repriceOverrides = (bool) ($options['reprice_overrides'] ?? true);
        $includeLow = (bool) ($options['include_low_confidence'] ?? false);
        $targetGrossMargin = (string) ($options['target_gross_margin'] ?? ($active['target_gross_margin'] ?? '45.00'));
        $blendedTarget = (string) ($options['blended_target_margin'] ?? '40.00');
        $requestedBlendedScope = (string) ($options['blended_scope'] ?? 'entire_population');
        $blendedScope = in_array($requestedBlendedScope, ['repriceable_retail', 'entire_population'], true)
            ? $requestedBlendedScope
            : 'entire_population';

        $progressivePoints = $options['progressive_points'] ?? ($active['progressive_points'] ?? ($preset['points'] ?? []));
        $progressive = [
            ...$active,
            'key' => $matrixKey,
            'pricing_method' => PartsPricingMethod::Progressive->value,
            'progressive_points' => $progressivePoints,
            'gross_profit_adjustment' => (string) ($options['gross_profit_adjustment'] ?? ($active['gross_profit_adjustment'] ?? '100.00')),
            'extrapolation' => 'final_ratio',
        ];
        $matrixScenario = [
            ...$active,
            'key' => $matrixKey,
            'pricing_method' => PartsPricingMethod::Matrix->value,
        ];
        $targetMarginScenario = [
            ...$active,
            'key' => $matrixKey,
            'pricing_method' => PartsPricingMethod::TargetGrossMargin->value,
            'target_gross_margin' => $targetGrossMargin,
        ];

        $sparkMarkup = (string) ($options['spark_markup'] ?? '20.00');
        $batteryMarkup = (string) ($options['battery_markup'] ?? '20.00');
        $wiperMarkup = (string) ($options['wiper_markup'] ?? '20.00');

        $commodityMatrices = [
            PartsPricingCommodityClassifier::SPARK_PLUGS => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-spark-plugs', 'Spark plugs (simulation)', $sparkMarkup),
            PartsPricingCommodityClassifier::BATTERIES => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-batteries', 'Batteries (simulation)', $batteryMarkup),
            PartsPricingCommodityClassifier::WIPER_BLADES => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-wipers', 'Wiper blades (simulation)', $wiperMarkup),
            PartsPricingCommodityClassifier::FLUIDS => is_array($fluids) ? $fluids : PartsPricingCommodityClassifier::flatMarkupMatrix('fluids', 'Fluids', '30.00'),
            PartsPricingCommodityClassifier::HARDWARE => $progressive,
            PartsPricingCommodityClassifier::GENERAL => $progressive,
        ];

        $lines = $this->simulator->populationLines($from, $to, $population);
        if ($lines->count() > PartsPricingHistoricalSimulator::MAX_LINES) {
            return [
                'ok' => false,
                'message' => 'This period has more than '.PartsPricingHistoricalSimulator::MAX_LINES.' part lines. Choose a shorter period.',
            ];
        }

        $progressiveErrors = $this->calculator->validationErrors($progressive);
        $targetErrors = $this->calculator->validationErrors($targetMarginScenario);
        $classification = $this->classificationSummary($lines, $includeLow);
        $shared = [
            'includeLow' => $includeLow,
            'repriceOverrides' => $repriceOverrides,
        ];

        $scenarios = [];
        $scenarios['actual_historical'] = $this->runScenario(
            $lines,
            $active,
            $fluids,
            label: 'Actual historical selling prices',
            mode: 'historical',
            commodityMatrices: null,
            options: $shared,
            draft: null,
        );
        $scenarios['current_matrix'] = $this->runScenario(
            $lines,
            $matrixScenario,
            $fluids,
            label: 'Currently active Parts Matrix',
            mode: 'matrix',
            commodityMatrices: null,
            options: $shared,
            draft: $this->draftPayload($matrixScenario),
        );

        if ($progressiveErrors !== []) {
            $scenarios['progressive'] = [
                'ok' => false,
                'label' => 'Progressive Pricing',
                'message' => $progressiveErrors[0],
            ];
            $scenarios['progressive_with_commodities'] = [
                'ok' => false,
                'label' => 'Progressive Pricing with commodity-specific exceptions',
                'message' => $progressiveErrors[0],
            ];
        } else {
            $scenarios['progressive'] = $this->runScenario(
                $lines,
                $progressive,
                $fluids,
                label: 'Progressive Pricing',
                mode: 'matrix',
                commodityMatrices: null,
                options: $shared,
                draft: $this->draftPayload($progressive),
            );
            $scenarios['progressive_with_commodities'] = $this->runScenario(
                $lines,
                $progressive,
                $fluids,
                label: 'Progressive Pricing with commodity-specific exceptions',
                mode: 'commodity',
                commodityMatrices: $commodityMatrices,
                options: $shared,
                draft: $this->draftPayload($progressive),
            );
            $scenarios['progressive_with_commodities']['draft_note'] = 'Commodity overlays stay in this simulation. Saving a draft stores the progressive curve only.';
        }

        if ($targetErrors !== []) {
            $scenarios['target_gross_margin'] = [
                'ok' => false,
                'label' => 'Target Gross Margin pricing',
                'message' => $targetErrors[0],
            ];
        } else {
            $scenarios['target_gross_margin'] = $this->runScenario(
                $lines,
                $targetMarginScenario,
                $fluids,
                label: 'Target Gross Margin pricing',
                mode: 'matrix',
                commodityMatrices: null,
                options: $shared,
                draft: $this->draftPayload($targetMarginScenario),
            );
        }

        $recommend = ['ok' => false, 'message' => $progressiveErrors[0] ?? 'Recommendation unavailable for this population.'];
        if ($progressiveErrors === []) {
            $recommend = $this->recommendHybridAdjustment(
                $lines,
                $progressive,
                $fluids,
                $commodityMatrices,
                $blendedTarget,
                $blendedScope,
                $shared,
            );
        }

        if (($recommend['ok'] ?? false) === true) {
            $adjusted = $recommend['draft'] ?? [
                ...$progressive,
                'gross_profit_adjustment' => $recommend['gross_profit_adjustment'] ?? '100.00',
            ];
            $scenarios['progressive_toward_target'] = $this->runScenario(
                $lines,
                $adjusted,
                $fluids,
                label: 'Hybrid Progressive Pricing with commodity exceptions adjusted toward a '.$blendedTarget.'% blended margin target',
                mode: 'commodity',
                commodityMatrices: $this->commodityMatricesFor($adjusted, $fluids, $sparkMarkup, $batteryMarkup, $wiperMarkup),
                options: $shared,
                draft: $this->draftPayload($adjusted),
            );
            $scenarios['progressive_toward_target']['draft_note'] = 'Commodity overlays stay in this simulation. Saving a draft stores the progressive curve only.';
            $scenarios['progressive_toward_target']['recommendation'] = [
                'gross_profit_adjustment' => $recommend['gross_profit_adjustment'] ?? ($adjusted['gross_profit_adjustment'] ?? null),
                'achieved_margin' => $recommend['achieved_margin'] ?? null,
                'target_margin' => $recommend['target_margin'] ?? $blendedTarget,
                'scope' => $recommend['scope'] ?? $blendedScope,
                'scope_label' => $recommend['scope_label'] ?? null,
                'reason' => $recommend['reason'] ?? null,
                'achievable_within_range' => $recommend['achievable_within_range'] ?? null,
            ];
        } else {
            $scenarios['progressive_toward_target'] = [
                'ok' => false,
                'label' => 'Hybrid Progressive Pricing adjusted toward a blended margin target',
                'message' => $recommend['message'] ?? 'Recommendation unavailable for this population.',
            ];
        }

        $historical = $scenarios['actual_historical'];
        $activePricing = $this->runScenario(
            $lines,
            $active,
            $fluids,
            label: 'Active pricing',
            mode: 'matrix',
            commodityMatrices: null,
            options: $shared,
            draft: null,
        );

        foreach ($scenarios as $key => $scenario) {
            if (($scenario['ok'] ?? false) !== true) {
                continue;
            }
            $scenarios[$key] = $this->withComparisons($scenario, $historical, $activePricing);
        }

        return [
            'ok' => true,
            'activated' => false,
            'disclaimer' => 'Simulation only. Quantities and acquisition costs stay historical. No pricing policy is activated and no repair order is changed.',
            'policy' => 'RepairPal, warranty, internal, comeback, and warranty-no-markup lines keep recorded selling prices. Fluids use the fluids matrix unless a commodity overlay explicitly models them.',
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'population' => $population,
            'population_label' => PartsPricingHistoricalSimulator::populationLabel($population),
            'population_note' => PartsPricingHistoricalSimulator::populationNote($population),
            'line_count' => $lines->count(),
            'repair_order_count' => $historical['repair_order_count'] ?? 0,
            'comparison_population' => [
                'line_count' => $lines->count(),
                'repair_order_count' => $historical['repair_order_count'] ?? 0,
                'total_revenue_cents' => $historical['total_revenue_cents'] ?? ($historical['parts_revenue_cents'] ?? 0),
                'eligible_line_count' => $historical['eligible_line_count'] ?? 0,
                'excluded_line_count' => $historical['excluded_line_count'] ?? 0,
                'preserved_line_count' => $historical['preserved_line_count'] ?? 0,
                'eligible_revenue_cents' => $historical['historical_eligible_revenue_cents'] ?? ($historical['eligible_revenue_cents'] ?? 0),
                'excluded_revenue_cents' => $historical['excluded_revenue_cents'] ?? 0,
                'preserved_revenue_cents' => $historical['preserved_revenue_cents'] ?? 0,
                'known_acquisition_cost_cents' => $historical['known_acquisition_cost_cents'] ?? ($historical['acquisition_cost_cents'] ?? 0),
                'unposted_paid_close_line_count' => $lines->filter(fn ($line): bool => $line->posted_at === null && (string) $line->close_variant_key === 'paid')->count(),
                'unposted_paid_close_revenue_cents' => (int) $lines->filter(fn ($line): bool => $line->posted_at === null && (string) $line->close_variant_key === 'paid')->sum('subtotal_cents'),
                'payment_status_paid_line_count' => $lines->filter(fn ($line): bool => (string) ($line->payment_status instanceof \BackedEnum ? $line->payment_status->value : $line->payment_status) === 'paid')->count(),
                'payment_status_paid_revenue_cents' => (int) $lines->filter(fn ($line): bool => (string) ($line->payment_status instanceof \BackedEnum ? $line->payment_status->value : $line->payment_status) === 'paid')->sum('subtotal_cents'),
            ],
            'matrix_key' => $matrixKey,
            'commodity_options' => [
                'spark_markup' => $sparkMarkup,
                'battery_markup' => $batteryMarkup,
                'wiper_markup' => $wiperMarkup,
                'include_low_confidence' => $includeLow,
            ],
            'targets' => [
                'target_gross_margin' => $targetGrossMargin,
                'blended_target_margin' => $blendedTarget,
                'blended_scope' => $blendedScope,
            ],
            'classification' => $classification,
            'active_pricing' => [
                'parts_revenue_cents' => $activePricing['parts_revenue_cents'] ?? null,
                'total_revenue_cents' => $activePricing['total_revenue_cents'] ?? null,
                'eligible_revenue_cents' => $activePricing['eligible_revenue_cents'] ?? null,
                'excluded_revenue_cents' => $activePricing['excluded_revenue_cents'] ?? null,
                'gross_profit_cents' => $activePricing['gross_profit_cents'] ?? null,
                'weighted_gross_margin' => $activePricing['weighted_gross_margin'] ?? null,
                'pricing_method' => $active['pricing_method'] ?? PartsPricingMethod::Matrix->value,
            ],
            'scenarios' => $scenarios,
        ];
    }

    /**
     * @param  Collection<int, object>  $lines
     * @param  array<string, mixed>  $draftMatrix
     * @param  array<string, mixed>|null  $fluidsMatrix
     * @param  array<string, array<string, mixed>>|null  $commodityMatrices
     * @param  array{includeLow: bool, repriceOverrides: bool}  $options
     * @param  array<string, mixed>|null  $draft
     * @return array<string, mixed>
     */
    private function runScenario(
        Collection $lines,
        array $draftMatrix,
        ?array $fluidsMatrix,
        string $label,
        string $mode,
        ?array $commodityMatrices,
        array $options,
        ?array $draft,
    ): array {
        $settings = ShopSettings::current();
        $orders = RepairOrder::query()
            ->with('customer')
            ->whereIn('id', $lines->pluck('repair_order_id')->unique()->values())
            ->get()
            ->keyBy('id');

        $historicalRevenue = 0;
        $simulatedRevenue = 0;
        $eligibleRevenue = 0;
        $eligibleSimulated = 0;
        $eligibleCost = 0;
        $eligibleLines = 0;
        $excludedRevenue = 0;
        $excludedLines = 0;
        $preservedRevenue = 0;
        $preservedLines = 0;
        $retailEligibleRevenue = 0;
        $retailEligibleSimulated = 0;
        $retailEligibleCost = 0;
        $orderHistorical = [];
        $orderSimulated = [];
        $byChannel = [];
        $costRanges = [];
        $deltas = [];
        $excluded = [
            'unknown_cost' => ['count' => 0, 'revenue_cents' => 0],
            'zero_cost' => ['count' => 0, 'revenue_cents' => 0],
            'customer_supplied' => ['count' => 0, 'revenue_cents' => 0],
            'missing_quantity' => ['count' => 0, 'revenue_cents' => 0],
            'returns' => ['count' => 0, 'revenue_cents' => 0],
            'restricted_channel' => ['count' => 0, 'revenue_cents' => 0],
        ];
        $commodityApplied = 0;
        $commoditySkippedLow = 0;
        $includeLow = $options['includeLow'];
        $repriceOverrides = $options['repriceOverrides'];

        foreach ($lines as $line) {
            $repairOrder = $orders->get($line->repair_order_id);
            $quantity = (string) ($line->quantity ?? '0');
            $historicalSell = (int) $line->subtotal_cents;
            $costCents = $line->part_cost_cents;
            $customerType = $repairOrder?->customer?->customer_type;
            $postureValue = $line->billing_posture;
            if ($postureValue instanceof \BackedEnum) {
                $postureValue = $postureValue->value;
            }
            $posture = (string) ($postureValue ?? 'default');
            $profile = $settings->customerTagBillingProfile($customerType);
            $channel = $this->channelLabel($posture, $customerType);
            $classified = $this->classifier->classify(
                isset($line->pricing_matrix_key) ? (string) $line->pricing_matrix_key : null,
                isset($line->description) ? (string) $line->description : null,
                $this->classificationMetadata($line),
            );
            $category = $classified['category'];

            $historicalRevenue += $historicalSell;
            $orderHistorical[$line->repair_order_id] = ($orderHistorical[$line->repair_order_id] ?? 0) + $historicalSell;

            $restricted = in_array($posture, ['repairpal', 'warranty_repairpal', 'warranty', 'warranty_other', 'internal', 'comeback'], true)
                || in_array($profile, PartsPricingHistoricalSimulator::RESTRICTED_PROFILES, true)
                || (($line->pricing_matrix_key ?? null) === 'warranty-no-markup')
                || (! in_array($posture, ['default', 'customer_pay', 'fleet', 'wholesale'], true));

            $simulated = $historicalSell;
            $extendedCost = 0;
            $eligible = false;
            $preserved = false;

            if ($line->part_source === PartLineSource::CustomerSupplied || $line->part_source === PartLineSource::CustomerSupplied->value) {
                $this->bump($excluded, 'customer_supplied', $historicalSell);
            } elseif (! is_numeric($quantity) || BigDecimal::of($quantity)->isLessThanOrEqualTo(0)) {
                $this->bump($excluded, 'missing_quantity', $historicalSell);
            } elseif ($historicalSell < 0 || ($costCents !== null && $costCents < 0)) {
                $this->bump($excluded, 'returns', $historicalSell);
            } elseif ($costCents === null) {
                $this->bump($excluded, 'unknown_cost', $historicalSell);
            } elseif ((int) $costCents === 0) {
                $this->bump($excluded, 'zero_cost', $historicalSell);
            } elseif ($restricted) {
                $this->bump($excluded, 'restricted_channel', $historicalSell);
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $eligible = true;
                $preserved = true;
                $simulated = $historicalSell;
            } elseif (! $repriceOverrides && (bool) $line->is_overridden) {
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $eligible = true;
                $preserved = true;
                $simulated = $historicalSell;
            } elseif ($mode === 'historical') {
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $eligible = true;
                $simulated = $historicalSell;
            } else {
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $eligible = true;
                $matrix = $draftMatrix;
                if (($line->pricing_matrix_key ?? null) === 'fluids' && is_array($fluidsMatrix)) {
                    $matrix = $fluidsMatrix;
                } elseif ($mode === 'commodity' && is_array($commodityMatrices)) {
                    $useCommodity = in_array($classified['confidence'], ['matrix', 'structured', 'high'], true)
                        || ($includeLow && $classified['confidence'] === 'low');
                    if ($useCommodity && isset($commodityMatrices[$category])) {
                        $matrix = $commodityMatrices[$category];
                        $commodityApplied++;
                    } elseif ($classified['confidence'] === 'low' && ! $includeLow) {
                        $commoditySkippedLow++;
                        $matrix = $draftMatrix;
                    } else {
                        $matrix = $draftMatrix;
                    }
                } else {
                    $lineKey = $line->pricing_matrix_key ?: ($settings->defaultPartsMatrix()['key'] ?? null);
                    $draftKey = $draftMatrix['key'] ?? null;
                    if ($lineKey !== $draftKey && $lineKey) {
                        $matrix = $settings->partsMatrixByKey($lineKey) ?? $draftMatrix;
                        if (in_array(($draftMatrix['pricing_method'] ?? null), [PartsPricingMethod::Progressive->value, PartsPricingMethod::TargetGrossMargin->value], true)
                            && ($lineKey === ($settings->defaultPartsMatrix()['key'] ?? null) || $lineKey === ($draftMatrix['key'] ?? null))) {
                            $matrix = $draftMatrix;
                        }
                    }
                }

                $suggestion = $this->calculator->suggest((int) $costCents, $matrix);
                $unitSell = $suggestion['suggested_price_cents'] ?? (int) $line->unit_price_cents;
                $simulated = $this->totals->lineTotalCents($quantity, $unitSell);

                $range = $this->rangeLabel((int) $costCents);
                $costRanges[$range] ??= [
                    'label' => $range,
                    'lines' => 0,
                    'historical_revenue_cents' => 0,
                    'simulated_revenue_cents' => 0,
                    'cost_cents' => 0,
                    'delta_cents' => 0,
                ];
                $costRanges[$range]['lines']++;
                $costRanges[$range]['historical_revenue_cents'] += $historicalSell;
                $costRanges[$range]['simulated_revenue_cents'] += $simulated;
                $costRanges[$range]['cost_cents'] += $extendedCost;
                $costRanges[$range]['delta_cents'] += $simulated - $historicalSell;
            }

            $simulatedRevenue += $simulated;
            $orderSimulated[$line->repair_order_id] = ($orderSimulated[$line->repair_order_id] ?? 0) + $simulated;

            if ($eligible) {
                $eligibleLines++;
                $eligibleCost += $extendedCost;
                $eligibleRevenue += $historicalSell;
                $eligibleSimulated += $simulated;
                if ($preserved) {
                    $preservedLines++;
                    $preservedRevenue += $simulated;
                }
                if (! $restricted && ($line->pricing_matrix_key ?? null) !== 'fluids') {
                    $retailEligibleRevenue += $historicalSell;
                    $retailEligibleSimulated += $simulated;
                    $retailEligibleCost += $extendedCost;
                }
            } else {
                $excludedLines++;
                $excludedRevenue += $simulated;
            }

            $byChannel[$channel] ??= [
                'label' => $channel,
                'group' => $this->channelGroup($channel),
                'lines' => 0,
                'historical_revenue_cents' => 0,
                'simulated_revenue_cents' => 0,
                'delta_cents' => 0,
            ];
            $byChannel[$channel]['lines']++;
            $byChannel[$channel]['historical_revenue_cents'] += $historicalSell;
            $byChannel[$channel]['simulated_revenue_cents'] += $simulated;
            $byChannel[$channel]['delta_cents'] += $simulated - $historicalSell;

            $deltas[] = [
                'repair_order_id' => (int) $line->repair_order_id,
                'line_id' => (int) $line->id,
                'description' => (string) ($line->description ?? ''),
                'category' => $category,
                'confidence' => $classified['confidence'],
                'historical_cents' => $historicalSell,
                'simulated_cents' => $simulated,
                'delta_cents' => $simulated - $historicalSell,
            ];
        }

        $cheaper = 0;
        $dearer = 0;
        $unchanged = 0;
        $orderDeltas = [];
        foreach ($orderHistorical as $orderId => $historicalTotal) {
            $simulatedTotal = $orderSimulated[$orderId] ?? $historicalTotal;
            $delta = $simulatedTotal - $historicalTotal;
            $orderDeltas[] = [
                'repair_order_id' => (int) $orderId,
                'historical_cents' => $historicalTotal,
                'simulated_cents' => $simulatedTotal,
                'delta_cents' => $delta,
            ];
            if ($delta < 0) {
                $cheaper++;
            } elseif ($delta > 0) {
                $dearer++;
            } else {
                $unchanged++;
            }
        }

        usort($orderDeltas, fn (array $a, array $b): int => $b['delta_cents'] <=> $a['delta_cents']);
        usort($deltas, fn (array $a, array $b): int => abs($b['delta_cents']) <=> abs($a['delta_cents']));

        $deltaValues = array_map(fn (array $row): int => $row['delta_cents'], $orderDeltas);
        $historicalProfit = $eligibleRevenue - $eligibleCost;
        $simulatedProfit = $eligibleSimulated - $eligibleCost;
        $exceptionalOrders = array_values(array_filter(
            $orderDeltas,
            fn (array $row): bool => abs($row['delta_cents']) >= self::EXCEPTIONAL_ORDER_CENTS,
        ));
        $exceptionalLines = array_values(array_filter(
            $deltas,
            fn (array $row): bool => abs($row['delta_cents']) >= self::EXCEPTIONAL_LINE_CENTS,
        ));

        return [
            'ok' => true,
            'label' => $label,
            'mode' => $mode,
            'draftable' => $draft !== null,
            'draft' => $draft,
            'parts_revenue_cents' => $simulatedRevenue,
            'total_revenue_cents' => $simulatedRevenue,
            'eligible_revenue_cents' => $eligibleSimulated,
            'excluded_revenue_cents' => $excludedRevenue,
            'preserved_revenue_cents' => $preservedRevenue,
            'eligible_line_count' => $eligibleLines,
            'excluded_line_count' => $excludedLines,
            'preserved_line_count' => $preservedLines,
            'acquisition_cost_cents' => $eligibleCost,
            'known_acquisition_cost_cents' => $eligibleCost,
            'gross_profit_cents' => $simulatedProfit,
            'verified_gross_profit_cents' => $simulatedProfit,
            'weighted_gross_margin' => $this->margin($simulatedProfit, $eligibleSimulated),
            'retail_only_margin' => $this->margin($retailEligibleSimulated - $retailEligibleCost, $retailEligibleSimulated),
            'historical_parts_revenue_cents' => $historicalRevenue,
            'historical_eligible_revenue_cents' => $eligibleRevenue,
            'historical_gross_profit_cents' => $historicalProfit,
            'historical_weighted_gross_margin' => $this->margin($historicalProfit, $eligibleRevenue),
            'repair_order_count' => count($orderHistorical),
            'repair_orders_cheaper' => $cheaper,
            'repair_orders_more_expensive' => $dearer,
            'repair_orders_unchanged' => $unchanged,
            'average_repair_order_delta_cents' => $this->average($deltaValues),
            'median_repair_order_delta_cents' => $this->median($deltaValues),
            'repair_order_delta_distribution' => $this->distribution($orderDeltas),
            'cost_ranges' => array_values($costRanges),
            'largest_repair_order_increases' => array_slice(array_values(array_filter($orderDeltas, fn (array $r): bool => $r['delta_cents'] > 0)), 0, 10),
            'largest_repair_order_decreases' => array_slice(array_reverse(array_values(array_filter($orderDeltas, fn (array $r): bool => $r['delta_cents'] < 0))), 0, 10),
            'largest_line_moves' => array_slice($deltas, 0, 15),
            'exceptional_repair_orders' => array_slice($exceptionalOrders, 0, 12),
            'exceptional_lines' => array_slice($exceptionalLines, 0, 12),
            'by_billing_class' => array_values($byChannel),
            'by_channel_group' => $this->channelGroups($byChannel),
            'excluded' => $excluded,
            'commodity_lines_applied' => $commodityApplied,
            'commodity_low_confidence_skipped' => $commoditySkippedLow,
        ];
    }

    /**
     * @param  array<string, mixed>  $scenario
     * @param  array<string, mixed>  $historical
     * @param  array<string, mixed>  $active
     * @return array<string, mixed>
     */
    private function withComparisons(array $scenario, array $historical, array $active): array
    {
        $scenario['revenue_vs_historical_cents'] = ($scenario['parts_revenue_cents'] ?? 0) - ($historical['parts_revenue_cents'] ?? 0);
        $scenario['gross_profit_vs_historical_cents'] = ($scenario['gross_profit_cents'] ?? 0) - ($historical['gross_profit_cents'] ?? 0);
        $scenario['revenue_vs_active_cents'] = ($scenario['parts_revenue_cents'] ?? 0) - ($active['parts_revenue_cents'] ?? 0);
        $scenario['gross_profit_vs_active_cents'] = ($scenario['gross_profit_cents'] ?? 0) - ($active['gross_profit_cents'] ?? 0);

        return $scenario;
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    private function draftPayload(array $matrix): array
    {
        return [
            'key' => $matrix['key'] ?? null,
            'pricing_method' => $matrix['pricing_method'] ?? PartsPricingMethod::Matrix->value,
            'target_gross_margin' => $matrix['target_gross_margin'] ?? null,
            'progressive_points' => $matrix['progressive_points'] ?? [],
            'gross_profit_adjustment' => $matrix['gross_profit_adjustment'] ?? '100.00',
            'extrapolation' => $matrix['extrapolation'] ?? 'final_ratio',
        ];
    }

    /**
     * @param  Collection<int, object>  $lines
     * @return array<string, mixed>
     */
    private function classificationSummary(Collection $lines, bool $includeLow): array
    {
        $counts = [];
        foreach ($lines as $line) {
            $classified = $this->classifier->classify(
                isset($line->pricing_matrix_key) ? (string) $line->pricing_matrix_key : null,
                isset($line->description) ? (string) $line->description : null,
                $this->classificationMetadata($line),
            );
            $key = $classified['category'].':'.$classified['confidence'];
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return [
            'uncertainty' => 'Assigned matrix keys and structured supplier metadata take precedence. Ambiguous descriptions stay unclassified and do not trigger commodity pricing. Unclassified lines stay on the scenario base method.',
            'include_low_confidence' => $includeLow,
            'counts' => $counts,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function classificationMetadata(object $line): array
    {
        return [
            'part_number' => $line->part_number ?? null,
            'vendor_name' => $line->vendor_name ?? null,
            'part_classification' => $line->part_classification ?? null,
            'pricing_matrix_name' => $line->pricing_matrix_name ?? null,
            'parts_cart_snapshot' => $line->parts_cart_snapshot ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $progressive
     * @param  array<string, mixed>|null  $fluids
     * @return array<string, array<string, mixed>>
     */
    private function commodityMatricesFor(array $progressive, ?array $fluids, string $sparkMarkup, string $batteryMarkup, string $wiperMarkup): array
    {
        return [
            PartsPricingCommodityClassifier::SPARK_PLUGS => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-spark-plugs', 'Spark plugs (simulation)', $sparkMarkup),
            PartsPricingCommodityClassifier::BATTERIES => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-batteries', 'Batteries (simulation)', $batteryMarkup),
            PartsPricingCommodityClassifier::WIPER_BLADES => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-wipers', 'Wiper blades (simulation)', $wiperMarkup),
            PartsPricingCommodityClassifier::FLUIDS => is_array($fluids) ? $fluids : PartsPricingCommodityClassifier::flatMarkupMatrix('fluids', 'Fluids', '30.00'),
            PartsPricingCommodityClassifier::HARDWARE => $progressive,
            PartsPricingCommodityClassifier::GENERAL => $progressive,
        ];
    }

    /**
     * @param  Collection<int, object>  $lines
     * @param  array<string, mixed>  $progressive
     * @param  array<string, mixed>|null  $fluids
     * @param  array<string, array<string, mixed>>  $commodityMatrices
     * @param  array{includeLow: bool, repriceOverrides: bool}  $options
     * @return array<string, mixed>
     */
    private function recommendHybridAdjustment(
        Collection $lines,
        array $progressive,
        ?array $fluids,
        array $commodityMatrices,
        string $targetMargin,
        string $scope,
        array $options,
    ): array {
        if (! is_numeric($targetMargin) || BigDecimal::of($targetMargin)->isLessThan(0) || BigDecimal::of($targetMargin)->isGreaterThanOrEqualTo(100)) {
            return ['ok' => false, 'message' => 'Enter a target gross margin below 100%.'];
        }

        $low = BigDecimal::of(PartsPricingCalculator::ADJUSTMENT_MIN);
        $high = BigDecimal::of(PartsPricingCalculator::ADJUSTMENT_MAX);
        $best = null;
        $bestDistance = null;

        for ($i = 0; $i < 16; $i++) {
            $mid = $low->plus($high)->dividedBy(2, 2, RoundingMode::HALF_UP);
            $candidate = [...$progressive, 'gross_profit_adjustment' => $mid->__toString()];
            $matrices = $this->commodityMatricesFor(
                $candidate,
                $fluids,
                (string) ($commodityMatrices[PartsPricingCommodityClassifier::SPARK_PLUGS]['rows'][0]['markup_percentage'] ?? '20.00'),
                (string) ($commodityMatrices[PartsPricingCommodityClassifier::BATTERIES]['rows'][0]['markup_percentage'] ?? '20.00'),
                (string) ($commodityMatrices[PartsPricingCommodityClassifier::WIPER_BLADES]['rows'][0]['markup_percentage'] ?? '20.00'),
            );
            $result = $this->runScenario(
                $lines,
                $candidate,
                $fluids,
                label: 'search',
                mode: 'commodity',
                commodityMatrices: $matrices,
                options: $options,
                draft: null,
            );
            $achieved = $scope === 'repriceable_retail'
                ? ($result['retail_only_margin'] ?? null)
                : ($result['weighted_gross_margin'] ?? null);

            if ($achieved === null) {
                return ['ok' => false, 'message' => 'Unknown costs prevent a reliable recommendation.'];
            }

            $distance = BigDecimal::of($achieved)->minus($targetMargin)->abs();
            if ($bestDistance === null || $distance->isLessThan($bestDistance)) {
                $bestDistance = $distance;
                $best = ['adjustment' => $mid->__toString(), 'achieved' => $achieved];
            }

            if (BigDecimal::of($achieved)->isLessThan($targetMargin)) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        if ($best === null) {
            return ['ok' => false, 'message' => 'Insufficient historical transactions are available for a recommendation.'];
        }

        $achieved = BigDecimal::of($best['achieved']);
        $target = BigDecimal::of($targetMargin);
        $reason = null;
        $achievable = $achieved->minus($target)->abs()->isLessThanOrEqualTo('0.25');
        if (! $achievable) {
            $reason = 'Commodity markups, preserved channels, and the 50% to 150% adjustment range constrain the achievable blended margin.';
        }

        $draft = [
            ...$progressive,
            'pricing_method' => PartsPricingMethod::Progressive->value,
            'gross_profit_adjustment' => $best['adjustment'],
        ];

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
            'achievable_within_range' => $achievable,
            'draft' => $draft,
        ];
    }

    /**
     * @param  list<array{delta_cents: int}>  $orderDeltas
     * @return list<array{bucket: string, count: int}>
     */
    private function distribution(array $orderDeltas): array
    {
        $buckets = [
            'down_100_plus' => 0,
            'down_25_to_99' => 0,
            'down_1_to_24' => 0,
            'unchanged' => 0,
            'up_1_to_24' => 0,
            'up_25_to_99' => 0,
            'up_100_plus' => 0,
        ];
        foreach ($orderDeltas as $row) {
            $dollars = $row['delta_cents'] / 100;
            $buckets[match (true) {
                $dollars <= -100 => 'down_100_plus',
                $dollars <= -25 => 'down_25_to_99',
                $dollars < 0 => 'down_1_to_24',
                $dollars == 0.0 => 'unchanged',
                $dollars < 25 => 'up_1_to_24',
                $dollars < 100 => 'up_25_to_99',
                default => 'up_100_plus',
            }]++;
        }

        return collect($buckets)->map(fn (int $count, string $bucket): array => [
            'bucket' => $bucket,
            'count' => $count,
        ])->values()->all();
    }

    /**
     * @param  array<string, array{count: int, revenue_cents: int}>  $excluded
     */
    private function bump(array &$excluded, string $key, int $revenue): void
    {
        $excluded[$key]['count']++;
        $excluded[$key]['revenue_cents'] += $revenue;
    }

    private function channelLabel(string $posture, ?string $customerType): string
    {
        return match ($posture) {
            'repairpal', 'warranty_repairpal' => 'RepairPal',
            'warranty', 'warranty_other' => 'Warranty',
            'fleet' => 'Fleet',
            'internal' => 'Internal',
            'comeback' => 'Comeback',
            'wholesale' => 'Wholesale',
            'customer_pay', 'default' => filled($customerType) ? (string) $customerType : 'Retail',
            default => 'Unclassified',
        };
    }

    private function channelGroup(string $channel): string
    {
        return match ($channel) {
            'RepairPal' => 'RepairPal',
            'Warranty' => 'Warranty',
            'Fleet' => 'Fleet',
            'Retail' => 'Retail',
            default => in_array($channel, ['Internal', 'Comeback', 'Wholesale', 'Unclassified'], true) ? 'Other' : 'Retail',
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $byChannel
     * @return list<array<string, mixed>>
     */
    private function channelGroups(array $byChannel): array
    {
        $groups = [];
        foreach ($byChannel as $channel) {
            $group = (string) ($channel['group'] ?? 'Other');
            $groups[$group] ??= [
                'label' => $group,
                'lines' => 0,
                'historical_revenue_cents' => 0,
                'simulated_revenue_cents' => 0,
                'delta_cents' => 0,
            ];
            $groups[$group]['lines'] += (int) $channel['lines'];
            $groups[$group]['historical_revenue_cents'] += (int) $channel['historical_revenue_cents'];
            $groups[$group]['simulated_revenue_cents'] += (int) $channel['simulated_revenue_cents'];
            $groups[$group]['delta_cents'] += (int) $channel['delta_cents'];
        }

        $order = ['Retail' => 0, 'RepairPal' => 1, 'Warranty' => 2, 'Fleet' => 3, 'Other' => 4];
        uksort($groups, fn (string $a, string $b): int => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));

        return array_values($groups);
    }

    /**
     * @param  list<int>  $values
     */
    private function average(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        return (int) round(array_sum($values) / count($values));
    }

    /**
     * @param  list<int>  $values
     */
    private function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return $values[$middle];
        }

        return (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }

    private function rangeLabel(int $costCents): string
    {
        $dollars = $costCents / 100;

        return match (true) {
            $dollars < 5 => 'Under $5',
            $dollars < 25 => '$5 to $24.99',
            $dollars < 100 => '$25 to $99.99',
            $dollars < 500 => '$100 to $499.99',
            $dollars < 1000 => '$500 to $999.99',
            default => '$1,000 and up',
        };
    }

    private function margin(int $profit, int $revenue): ?string
    {
        if ($revenue <= 0) {
            return null;
        }

        return BigDecimal::of($profit)
            ->multipliedBy(100)
            ->dividedBy($revenue, 2, RoundingMode::HALF_UP)
            ->__toString();
    }
}
