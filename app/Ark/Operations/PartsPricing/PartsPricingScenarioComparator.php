<?php

namespace App\Ark\Operations\PartsPricing;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\PartLineSource;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Reports\OperationalReportTotals;
use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only multi-scenario historical comparison for owner pricing review.
 * Never writes repair orders, drafts, or activations.
 */
class PartsPricingScenarioComparator
{
    public function __construct(
        private readonly PartsPricingCalculator $calculator,
        private readonly EstimateTotalsCalculator $totals,
        private readonly PartsPricingCommodityClassifier $classifier,
        private readonly PartsPricingTargetRecommender $recommender,
    ) {}

    /**
     * @param  array{battery_markup?: string, wiper_markup?: string, spark_markup?: string, include_low_confidence?: bool}  $commodityOptions
     * @return array<string, mixed>
     */
    public function compare(Carbon $from, Carbon $to, array $commodityOptions = []): array
    {
        $settings = ShopSettings::current();
        $default = $settings->defaultPartsMatrix();
        $activeKey = $default['key'] ?? 'aft-parts';
        $active = $settings->partsMatrixByKey($activeKey) ?? $default;
        $fluids = $settings->partsMatrixByKey('fluids') ?? collect(ShopSettings::DEFAULT_PARTS_MATRICES)->firstWhere('key', 'fluids');
        $preset = PartsPricingPresets::find(PartsPricingPresets::LUGSNPLUGS_RECOMMENDED);
        $progressive = [
            ...$active,
            'pricing_method' => PartsPricingMethod::Progressive->value,
            'progressive_points' => $preset['points'],
            'gross_profit_adjustment' => '100.00',
            'extrapolation' => 'final_ratio',
        ];

        $sparkMarkup = (string) ($commodityOptions['spark_markup'] ?? '20.00');
        $batteryMarkup = (string) ($commodityOptions['battery_markup'] ?? '20.00');
        $wiperMarkup = (string) ($commodityOptions['wiper_markup'] ?? '20.00');
        $includeLow = (bool) ($commodityOptions['include_low_confidence'] ?? false);

        $commodityMatrices = [
            PartsPricingCommodityClassifier::SPARK_PLUGS => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-spark-plugs', 'Spark plugs (simulation)', $sparkMarkup),
            PartsPricingCommodityClassifier::BATTERIES => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-batteries', 'Batteries (simulation)', $batteryMarkup),
            PartsPricingCommodityClassifier::WIPER_BLADES => PartsPricingCommodityClassifier::flatMarkupMatrix('commodity-wipers', 'Wiper blades (simulation)', $wiperMarkup),
            PartsPricingCommodityClassifier::FLUIDS => is_array($fluids) ? $fluids : PartsPricingCommodityClassifier::flatMarkupMatrix('fluids', 'Fluids', '30.00'),
            PartsPricingCommodityClassifier::HARDWARE => $progressive,
            PartsPricingCommodityClassifier::GENERAL => $progressive,
        ];

        $lines = $this->lines($from, $to);
        if ($lines->count() > PartsPricingHistoricalSimulator::MAX_LINES) {
            return [
                'ok' => false,
                'message' => 'This period has more than '.PartsPricingHistoricalSimulator::MAX_LINES.' part lines. Choose a shorter period.',
            ];
        }

        $classification = $this->classificationSummary($lines, $includeLow);

        $scenarios = [];
        $scenarios['actual_historical'] = $this->runScenario(
            $lines,
            $active,
            $fluids,
            label: 'Actual historical selling prices',
            mode: 'historical',
            commodityMatrices: null,
            includeLow: $includeLow,
        );
        $scenarios['current_matrix'] = $this->runScenario(
            $lines,
            $active,
            $fluids,
            label: 'Current LugsNPlugs parts matrix',
            mode: 'matrix',
            commodityMatrices: null,
            includeLow: $includeLow,
        );
        $scenarios['progressive'] = $this->runScenario(
            $lines,
            $progressive,
            $fluids,
            label: 'Proposed progressive curve',
            mode: 'matrix',
            commodityMatrices: null,
            includeLow: $includeLow,
        );
        $scenarios['progressive_with_commodities'] = $this->runScenario(
            $lines,
            $progressive,
            $fluids,
            label: 'Progressive curve with commodity pricing exceptions',
            mode: 'commodity',
            commodityMatrices: $commodityMatrices,
            includeLow: $includeLow,
        );

        $recommend = $this->recommender->recommend($from, $to, $progressive, '45.00', 'entire_population', true);
        if (($recommend['ok'] ?? false) === true) {
            $adjusted = $recommend['draft'] ?? [
                ...$progressive,
                'gross_profit_adjustment' => $recommend['gross_profit_adjustment'] ?? '100.00',
            ];
            $scenarios['progressive_toward_45'] = $this->runScenario(
                $lines,
                $adjusted,
                $fluids,
                label: 'Progressive curve adjusted toward 45% blended gross margin',
                mode: 'matrix',
                commodityMatrices: null,
                includeLow: $includeLow,
            );
            $scenarios['progressive_toward_45']['recommendation'] = [
                'gross_profit_adjustment' => $recommend['gross_profit_adjustment'] ?? ($adjusted['gross_profit_adjustment'] ?? null),
                'achieved_margin' => $recommend['achieved_margin'] ?? null,
                'reason' => $recommend['reason'] ?? null,
            ];
        } else {
            $scenarios['progressive_toward_45'] = [
                'ok' => false,
                'label' => 'Progressive curve adjusted toward 45% blended gross margin',
                'message' => $recommend['message'] ?? 'Recommendation unavailable for this population.',
            ];
        }

        return [
            'ok' => true,
            'disclaimer' => 'Simulation only. Quantities and acquisition costs stay historical. No pricing policy is activated. Markup is gross profit ÷ acquisition cost; gross margin is gross profit ÷ selling price.',
            'policy' => 'RepairPal, warranty, internal, comeback, and warranty-no-markup lines keep recorded selling prices. Fluids use the fluids matrix unless a commodity overlay explicitly models them.',
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'line_count' => $lines->count(),
            'commodity_options' => [
                'spark_markup' => $sparkMarkup,
                'battery_markup' => $batteryMarkup,
                'wiper_markup' => $wiperMarkup,
                'include_low_confidence' => $includeLow,
                'fluids' => 'Existing fluids matrix (not a flat 30% unless that matrix is configured that way).',
            ],
            'classification' => $classification,
            'scenarios' => $scenarios,
            'owner_decision' => 'No scenario is selected or activated. Edward and Molly choose 2027 policy separately.',
        ];
    }

    /**
     * @param  Collection<int, object>  $lines
     * @param  array<string, mixed>  $draftMatrix
     * @param  array<string, mixed>|null  $fluidsMatrix
     * @param  array<string, array<string, mixed>>|null  $commodityMatrices
     * @return array<string, mixed>
     */
    private function runScenario(
        Collection $lines,
        array $draftMatrix,
        ?array $fluidsMatrix,
        string $label,
        string $mode,
        ?array $commodityMatrices,
        bool $includeLow,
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
        $retailEligibleRevenue = 0;
        $retailEligibleSimulated = 0;
        $retailEligibleCost = 0;
        $orderHistorical = [];
        $orderSimulated = [];
        $byCategory = [];
        $byChannel = [];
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
                    $useCommodity = in_array($classified['confidence'], ['matrix', 'high'], true)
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
                        if (($draftMatrix['pricing_method'] ?? null) === PartsPricingMethod::Progressive->value
                            && ($lineKey === ($settings->defaultPartsMatrix()['key'] ?? null) || $lineKey === ($draftMatrix['key'] ?? null))) {
                            $matrix = $draftMatrix;
                        }
                    }
                }

                $suggestion = $this->calculator->suggest((int) $costCents, $matrix);
                $unitSell = $suggestion['suggested_price_cents'] ?? (int) $line->unit_price_cents;
                $simulated = $this->totals->lineTotalCents($quantity, $unitSell);
            }

            $simulatedRevenue += $simulated;
            $orderSimulated[$line->repair_order_id] = ($orderSimulated[$line->repair_order_id] ?? 0) + $simulated;

            if ($eligible) {
                $eligibleCost += $extendedCost;
                $eligibleRevenue += $historicalSell;
                $eligibleSimulated += $simulated;
                if (! $restricted && ($line->pricing_matrix_key ?? null) !== 'fluids') {
                    $retailEligibleRevenue += $historicalSell;
                    $retailEligibleSimulated += $simulated;
                    $retailEligibleCost += $extendedCost;
                }
            }

            $byCategory[$category] ??= [
                'category' => $category,
                'lines' => 0,
                'historical_revenue_cents' => 0,
                'simulated_revenue_cents' => 0,
                'cost_cents' => 0,
            ];
            $byCategory[$category]['lines']++;
            $byCategory[$category]['historical_revenue_cents'] += $historicalSell;
            $byCategory[$category]['simulated_revenue_cents'] += $simulated;
            $byCategory[$category]['cost_cents'] += $extendedCost;

            $byChannel[$channel] ??= [
                'label' => $channel,
                'lines' => 0,
                'historical_revenue_cents' => 0,
                'simulated_revenue_cents' => 0,
            ];
            $byChannel[$channel]['lines']++;
            $byChannel[$channel]['historical_revenue_cents'] += $historicalSell;
            $byChannel[$channel]['simulated_revenue_cents'] += $simulated;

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

        $historicalProfit = $eligibleRevenue - $eligibleCost;
        $simulatedProfit = $eligibleSimulated - $eligibleCost;
        $roCount = max(1, count($orderHistorical));

        return [
            'ok' => true,
            'label' => $label,
            'mode' => $mode,
            'parts_revenue_cents' => $simulatedRevenue,
            'acquisition_cost_cents' => $eligibleCost,
            'gross_profit_cents' => $simulatedProfit,
            'weighted_gross_margin' => $this->margin($simulatedProfit, $eligibleSimulated),
            'retail_only_margin' => $this->margin($retailEligibleSimulated - $retailEligibleCost, $retailEligibleSimulated),
            'historical_parts_revenue_cents' => $historicalRevenue,
            'historical_gross_profit_cents' => $historicalProfit,
            'historical_weighted_gross_margin' => $this->margin($historicalProfit, $eligibleRevenue),
            'average_repair_order_parts_cents' => intdiv($simulatedRevenue, $roCount),
            'repair_orders_cheaper' => $cheaper,
            'repair_orders_more_expensive' => $dearer,
            'repair_orders_unchanged' => $unchanged,
            'repair_order_delta_distribution' => $this->distribution($orderDeltas),
            'largest_repair_order_increases' => array_slice(array_values(array_filter($orderDeltas, fn (array $r): bool => $r['delta_cents'] > 0)), 0, 10),
            'largest_repair_order_decreases' => array_slice(array_reverse(array_values(array_filter($orderDeltas, fn (array $r): bool => $r['delta_cents'] < 0))), 0, 10),
            'largest_line_moves' => array_slice($deltas, 0, 15),
            'by_category' => array_values($byCategory),
            'by_billing_class' => array_values($byChannel),
            'excluded' => $excluded,
            'commodity_lines_applied' => $commodityApplied,
            'commodity_low_confidence_skipped' => $commoditySkippedLow,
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
            );
            $key = $classified['category'].':'.$classified['confidence'];
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return [
            'uncertainty' => 'Historical part categorization from free-text descriptions is unreliable. Only matrix-key fluids and high-confidence description matches are treated as commodity exceptions by default. Low-confidence matches are reported but not applied unless include_low_confidence is enabled. Unclassified lines stay on the scenario base method. Do not treat these labels as an approved taxonomy.',
            'include_low_confidence' => $includeLow,
            'counts' => $counts,
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function lines(Carbon $from, Carbon $to): Collection
    {
        return OperationalReportTotals::soldLineQuery()
            ->join('repair_orders', 'repair_orders.id', '=', 'repair_order_lines.repair_order_id')
            ->where('repair_order_lines.type', RepairOrderLineType::Part)
            ->where(function (Builder $scope): void {
                $scope
                    ->whereNull('repair_orders.close_variant_key')
                    ->orWhere('repair_orders.close_variant_key', '!=', 'lost');
            })
            ->where(function (Builder $scope) use ($from, $to): void {
                $scope
                    ->where(function (Builder $posted) use ($from, $to): void {
                        $posted->whereNotNull('repair_orders.posted_at')
                            ->whereBetween('repair_orders.posted_at', [$from, $to]);
                    })
                    ->orWhere(function (Builder $paid) use ($from, $to): void {
                        $paid->whereNull('repair_orders.posted_at')
                            ->where('repair_orders.payment_status', 'paid')
                            ->whereNotNull('repair_orders.closed_at')
                            ->whereBetween('repair_orders.closed_at', [$from, $to]);
                    });
            })
            ->orderBy('repair_order_lines.id')
            ->limit(PartsPricingHistoricalSimulator::MAX_LINES + 1)
            ->get([
                'repair_order_lines.id',
                'repair_order_lines.repair_order_id',
                'repair_order_lines.part_cost_cents',
                'repair_order_lines.subtotal_cents',
                'repair_order_lines.pricing_matrix_key',
                'repair_order_lines.pricing_mode',
                'repair_order_lines.is_overridden',
                'repair_order_lines.quantity',
                'repair_order_lines.unit_price_cents',
                'repair_order_lines.part_source',
                'repair_order_lines.description',
                'repair_order_concerns.billing_posture',
            ]);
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
