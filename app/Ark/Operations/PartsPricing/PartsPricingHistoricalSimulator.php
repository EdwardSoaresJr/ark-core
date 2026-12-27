<?php

namespace App\Ark\Operations\PartsPricing;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\PartLineSource;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Reports\OperationalReportDateScope;
use App\Ark\Operations\Reports\OperationalReportTotals;
use App\Ark\Operations\Settings\ShopSettings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Read-only historical parts simulation. Never writes repair orders or invoices.
 *
 * Population: completed sold part lines from the established sales-close query.
 * Quantities and acquisition costs stay at their historical values.
 */
class PartsPricingHistoricalSimulator
{
    public const MAX_LINES = 5000;

    public const RESTRICTED_PROFILES = ['repairpal', 'warranty', 'internal', 'comeback'];

    public const POPULATION_COMPLETED_SOLD = 'completed_sold';

    public const POPULATION_POSTED_SALES = 'posted_sales';

    public const POPULATION_PAYMENT_BASED = 'payment_based';

    public function __construct(
        private readonly PartsPricingCalculator $calculator,
        private readonly EstimateTotalsCalculator $totals,
    ) {}

    /**
     * @param  array<string, mixed>  $draftMatrix
     * @param  array{reprice_overrides?: bool, preserve_restricted_channels?: bool, population?: string}  $options
     * @return array<string, mixed>
     */
    public function simulate(Carbon $from, Carbon $to, array $draftMatrix, array $options = []): array
    {
        $settings = ShopSettings::current();
        $repriceOverrides = (bool) ($options['reprice_overrides'] ?? true);
        $preserveRestricted = (bool) ($options['preserve_restricted_channels'] ?? true);
        $population = self::normalizePopulation($options['population'] ?? self::POPULATION_COMPLETED_SOLD);
        $lines = $options['lines'] ?? $this->populationLines($from, $to, $population);

        if ($lines->count() > self::MAX_LINES) {
            return [
                'ok' => false,
                'message' => 'This period has more than '.self::MAX_LINES.' part lines. Choose a shorter period.',
            ];
        }

        $orders = RepairOrder::query()
            ->with('customer')
            ->whereIn('id', $lines->pluck('repair_order_id')->unique()->values())
            ->get()
            ->keyBy('id');

        $fluidsMatrix = $settings->partsMatrixByKey('fluids');
        $activeMatrix = $settings->partsMatrixByKey($draftMatrix['key'] ?? null) ?? $settings->defaultPartsMatrix();

        $historicalRevenue = 0;
        $historicalCost = 0;
        $simulatedRevenue = 0;
        $eligibleRevenue = 0;
        $eligibleCost = 0;
        $eligibleSimulatedRevenue = 0;
        $retailEligibleRevenue = 0;
        $retailEligibleSimulated = 0;
        $retailEligibleCost = 0;
        $excluded = [
            'unknown_cost' => ['count' => 0, 'revenue_cents' => 0],
            'zero_cost' => ['count' => 0, 'revenue_cents' => 0],
            'customer_supplied' => ['count' => 0, 'revenue_cents' => 0],
            'missing_quantity' => ['count' => 0, 'revenue_cents' => 0],
            'invalid' => ['count' => 0, 'revenue_cents' => 0],
            'restricted_channel' => ['count' => 0, 'revenue_cents' => 0],
            'returns' => ['count' => 0, 'revenue_cents' => 0],
        ];
        $orderHistorical = [];
        $orderSimulated = [];
        $ranges = [];
        $channels = [];
        $repricedLines = 0;
        $preservedOverrides = 0;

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
            $restricted = $preserveRestricted && (
                in_array($posture, ['repairpal', 'warranty_repairpal', 'warranty', 'warranty_other', 'internal', 'comeback'], true)
                || in_array($profile, self::RESTRICTED_PROFILES, true)
                || ($line->pricing_matrix_key === 'warranty-no-markup')
                || (! in_array($posture, ['default', 'customer_pay', 'fleet', 'wholesale'], true))
            );

            $historicalRevenue += $historicalSell;
            $orderHistorical[$line->repair_order_id] = ($orderHistorical[$line->repair_order_id] ?? 0) + $historicalSell;

            if ($line->part_source === PartLineSource::CustomerSupplied || $line->part_source === PartLineSource::CustomerSupplied->value) {
                $this->exclude($excluded, 'customer_supplied', $historicalSell);
                $simulated = $historicalSell;
            } elseif (! is_numeric($quantity) || BigDecimal::of($quantity)->isLessThanOrEqualTo(0)) {
                $this->exclude($excluded, 'missing_quantity', $historicalSell);
                $simulated = $historicalSell;
            } elseif ($historicalSell < 0 || ($costCents !== null && $costCents < 0)) {
                $this->exclude($excluded, 'returns', $historicalSell);
                $simulated = $historicalSell;
            } elseif ($costCents === null) {
                $this->exclude($excluded, 'unknown_cost', $historicalSell);
                $simulated = $historicalSell;
            } elseif ((int) $costCents === 0) {
                $this->exclude($excluded, 'zero_cost', $historicalSell);
                $simulated = $historicalSell;
            } elseif ($restricted) {
                $this->exclude($excluded, 'restricted_channel', $historicalSell);
                $simulated = $historicalSell;
                $historicalCost += $this->totals->lineTotalCents($quantity, (int) $costCents);
                $eligibleCost += $this->totals->lineTotalCents($quantity, (int) $costCents);
                $eligibleRevenue += $historicalSell;
                $eligibleSimulatedRevenue += $historicalSell;
            } elseif (! $repriceOverrides && (bool) $line->is_overridden) {
                $preservedOverrides++;
                $simulated = $historicalSell;
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $historicalCost += $extendedCost;
                $eligibleCost += $extendedCost;
                $eligibleRevenue += $historicalSell;
                $eligibleSimulatedRevenue += $historicalSell;
            } elseif ($historicalSell === 0) {
                $simulated = $historicalSell;
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $historicalCost += $extendedCost;
                $eligibleCost += $extendedCost;
                $eligibleRevenue += $historicalSell;
                $eligibleSimulatedRevenue += $historicalSell;
            } else {
                $draftKey = $draftMatrix['key'] ?? null;
                $lineKey = $line->pricing_matrix_key ?: ($settings->defaultPartsMatrix()['key'] ?? null);
                $matrix = ($line->pricing_matrix_key === 'fluids' && is_array($fluidsMatrix))
                    ? $fluidsMatrix
                    : (($lineKey === $draftKey) ? $draftMatrix : ($settings->partsMatrixByKey($lineKey) ?? $settings->defaultPartsMatrix()));
                $suggestion = $this->calculator->suggest((int) $costCents, $matrix);
                $unitSell = $suggestion['suggested_price_cents'] ?? (int) $line->unit_price_cents;
                $simulated = $this->totals->lineTotalCents($quantity, $unitSell);
                $extendedCost = $this->totals->lineTotalCents($quantity, (int) $costCents);
                $historicalCost += $extendedCost;
                $eligibleCost += $extendedCost;
                $eligibleRevenue += $historicalSell;
                $eligibleSimulatedRevenue += $simulated;
                $repricedLines++;

                if (! $restricted && $line->pricing_matrix_key !== 'fluids') {
                    $retailEligibleRevenue += $historicalSell;
                    $retailEligibleSimulated += $simulated;
                    $retailEligibleCost += $extendedCost;
                }

                $range = $this->rangeLabel((int) $costCents);
                $ranges[$range] ??= ['label' => $range, 'lines' => 0, 'historical_revenue_cents' => 0, 'simulated_revenue_cents' => 0, 'cost_cents' => 0];
                $ranges[$range]['lines']++;
                $ranges[$range]['historical_revenue_cents'] += $historicalSell;
                $ranges[$range]['simulated_revenue_cents'] += $simulated;
                $ranges[$range]['cost_cents'] += $extendedCost;
            }

            $simulatedRevenue += $simulated;
            $orderSimulated[$line->repair_order_id] = ($orderSimulated[$line->repair_order_id] ?? 0) + $simulated;
            $channels[$channel] ??= ['label' => $channel, 'lines' => 0, 'historical_revenue_cents' => 0, 'simulated_revenue_cents' => 0];
            $channels[$channel]['lines']++;
            $channels[$channel]['historical_revenue_cents'] += $historicalSell;
            $channels[$channel]['simulated_revenue_cents'] += $simulated;
        }

        $cheaper = 0;
        $dearer = 0;
        $unchanged = 0;

        foreach ($orderHistorical as $orderId => $historicalTotal) {
            $simulatedTotal = $orderSimulated[$orderId] ?? $historicalTotal;
            if ($simulatedTotal < $historicalTotal) {
                $cheaper++;
            } elseif ($simulatedTotal > $historicalTotal) {
                $dearer++;
            } else {
                $unchanged++;
            }
        }

        $historicalProfit = $eligibleRevenue - $eligibleCost;
        $simulatedProfit = $eligibleSimulatedRevenue - $eligibleCost;

        $result = [
            'ok' => true,
            'population' => $population,
            'population_label' => self::populationLabel($population),
            'population_note' => self::populationNote($population),
            'policy' => $repriceOverrides
                ? 'Reference scenario: known-cost retail lines are repriced, including historical overrides. Restricted channels keep recorded selling prices. Fluids use the fluids pricing rule. Quantities and acquisition costs stay historical.'
                : 'Known-cost retail lines are repriced except historical manual overrides, which keep recorded selling prices. Restricted channels keep recorded selling prices. Fluids use the fluids pricing rule.',
            'disclaimer' => 'This simulation holds historical quantities and costs fixed. It is not a forecast of future sales or profit.',
            'line_count' => $lines->count(),
            'repair_order_count' => count($orderHistorical),
            'repriced_line_count' => $repricedLines,
            'preserved_override_count' => $preservedOverrides,
            'historical_parts_sales_cents' => $historicalRevenue,
            'historical_known_cost_cents' => $historicalCost,
            'historical_gross_profit_cents' => $historicalProfit,
            'historical_weighted_margin' => $this->margin($historicalProfit, $eligibleRevenue),
            'simulated_parts_sales_cents' => $simulatedRevenue,
            'simulated_gross_profit_cents' => $simulatedProfit,
            'simulated_weighted_margin' => $this->margin($simulatedProfit, $eligibleSimulatedRevenue),
            'simulated_retail_weighted_margin' => $this->margin($retailEligibleSimulated - $retailEligibleCost, $retailEligibleSimulated),
            'gross_profit_difference_cents' => $simulatedProfit - $historicalProfit,
            'revenue_difference_cents' => $simulatedRevenue - $historicalRevenue,
            'repair_orders_cheaper' => $cheaper,
            'repair_orders_more_expensive' => $dearer,
            'repair_orders_unchanged' => $unchanged,
            'excluded' => $excluded,
            'cost_ranges' => array_values($ranges),
            'channels' => array_values($channels),
            'active_matrix_key' => $activeMatrix['key'] ?? null,
            'draft_matrix_key' => $draftMatrix['key'] ?? null,
            'repair_orders_affected' => $cheaper + $dearer,
        ];

        if (($options['include_active_comparison'] ?? true) === true && is_array($activeMatrix)) {
            $activeResult = $this->simulate($from, $to, $activeMatrix, [
                ...$options,
                'include_active_comparison' => false,
            ]);

            if (($activeResult['ok'] ?? false) === true) {
                $result['active_comparison'] = [
                    'simulated_parts_sales_cents' => $activeResult['simulated_parts_sales_cents'],
                    'simulated_gross_profit_cents' => $activeResult['simulated_gross_profit_cents'],
                    'simulated_weighted_margin' => $activeResult['simulated_weighted_margin'],
                    'gross_profit_difference_cents' => $result['simulated_gross_profit_cents'] - $activeResult['simulated_gross_profit_cents'],
                    'revenue_difference_cents' => $result['simulated_parts_sales_cents'] - $activeResult['simulated_parts_sales_cents'],
                ];
            }
        }

        return $result;
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function populationLines(Carbon $from, Carbon $to, string $population = 'completed_sold')
    {
        return $this->lines($from, $to, self::normalizePopulation($population));
    }

    public static function normalizePopulation(?string $population): string
    {
        return in_array($population, [self::POPULATION_POSTED_SALES, self::POPULATION_PAYMENT_BASED], true)
            ? $population
            : self::POPULATION_COMPLETED_SOLD;
    }

    public static function populationLabel(string $population): string
    {
        return match (self::normalizePopulation($population)) {
            self::POPULATION_POSTED_SALES => 'Posted sales',
            self::POPULATION_PAYMENT_BASED => 'Payment-based collected work',
            default => 'Completed sold work, including unposted paid closes',
        };
    }

    public static function populationNote(string $population): string
    {
        return match (self::normalizePopulation($population)) {
            self::POPULATION_POSTED_SALES => 'Posted sales uses the reporting definition based on posted_at. This is not the completed-sold owner baseline.',
            self::POPULATION_PAYMENT_BASED => 'Payment-based work requires payment_status=paid. This is collected-payment work, not the completed-sold owner baseline.',
            default => 'Completed sold work includes posted sales and unposted paid closes. Unposted paid-close revenue is completed sold work, not verified collected revenue.',
        };
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function lines(Carbon $from, Carbon $to, string $population)
    {
        $query = OperationalReportTotals::soldLineQuery()
            ->join('repair_orders', 'repair_orders.id', '=', 'repair_order_lines.repair_order_id')
            ->where('repair_order_lines.type', RepairOrderLineType::Part)
            ->where(function (Builder $scope): void {
                $scope
                    ->whereNull('repair_orders.close_variant_key')
                    ->orWhere('repair_orders.close_variant_key', '!=', 'lost');
            });

        if ($population === self::POPULATION_POSTED_SALES) {
            $query->tap(fn (Builder $builder): Builder => OperationalReportDateScope::applySalesClosedBetweenOnJoinedRepairOrders($builder, $from, $to));
        } elseif ($population === self::POPULATION_PAYMENT_BASED) {
            $query->where('repair_orders.payment_status', 'paid')
                ->where(function (Builder $scope) use ($from, $to): void {
                    $scope
                        ->where(function (Builder $posted) use ($from, $to): void {
                            $posted->whereNotNull('repair_orders.posted_at')
                                ->whereBetween('repair_orders.posted_at', [$from, $to]);
                        })
                        ->orWhere(function (Builder $paid) use ($from, $to): void {
                            $paid->whereNull('repair_orders.posted_at')
                                ->whereNotNull('repair_orders.closed_at')
                                ->whereBetween('repair_orders.closed_at', [$from, $to]);
                        });
                });
        } else {
            $query->where(function (Builder $scope) use ($from, $to): void {
                $scope
                    ->where(function (Builder $posted) use ($from, $to): void {
                        $posted->whereNotNull('repair_orders.posted_at')
                            ->whereBetween('repair_orders.posted_at', [$from, $to]);
                    })
                    ->orWhere(function (Builder $paidClose) use ($from, $to): void {
                        $paidClose->whereNull('repair_orders.posted_at')
                            ->where('repair_orders.close_variant_key', 'paid')
                            ->where('repair_orders.status', 'closed')
                            ->whereNotNull('repair_orders.closed_at')
                            ->whereBetween('repair_orders.closed_at', [$from, $to]);
                    });
            });
        }

        return $query
            ->orderBy('repair_order_lines.id')
            ->limit(self::MAX_LINES + 1)
            ->get([
                'repair_order_lines.id',
                'repair_order_lines.repair_order_id',
                'repair_order_lines.part_cost_cents',
                'repair_order_lines.subtotal_cents',
                'repair_order_lines.pricing_matrix_key',
                'repair_order_lines.pricing_matrix_name',
                'repair_order_lines.pricing_mode',
                'repair_order_lines.is_overridden',
                'repair_order_lines.quantity',
                'repair_order_lines.unit_price_cents',
                'repair_order_lines.part_source',
                'repair_order_lines.part_number',
                'repair_order_lines.vendor_name',
                'repair_order_lines.part_classification',
                'repair_order_lines.parts_cart_snapshot',
                'repair_order_lines.description',
                'repair_order_concerns.billing_posture',
                'repair_orders.posted_at',
                'repair_orders.close_variant_key',
                'repair_orders.payment_status',
            ]);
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

    /**
     * @param  array<string, array{count: int, revenue_cents: int}>  $excluded
     */
    private function exclude(array &$excluded, string $key, int $revenue): void
    {
        $excluded[$key]['count']++;
        $excluded[$key]['revenue_cents'] += $revenue;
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
}
