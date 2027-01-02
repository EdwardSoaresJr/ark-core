<?php

namespace App\Ark\Operations\RepairOrders;

/**
 * Order profitability from live estimate totals. Missing cost stays unknown.
 */
final class RepairOrderProfitabilityPresentation
{
    /**
     * @return array{
     *     sales: string,
     *     parts_sales: string,
     *     parts_cost: string,
     *     parts_gross_profit: string,
     *     parts_margin: string,
     *     labor_sales: string,
     *     labor_cost: string,
     *     labor_gross_profit: string,
     *     labor_margin: string,
     *     gross_profit: string,
     *     gross_margin: string,
     *     incomplete: bool
     * }
     */
    public static function forRepairOrder(RepairOrder $repairOrder, EstimateTotals $totals): array
    {
        $repairOrder->loadMissing('lines');

        $partLines = $repairOrder->lines->filter(
            fn (RepairOrderLine $line): bool => $line->isPart() && $line->shouldDisplayOnEstimateWorksheet(),
        );
        $partsUnknown = $partLines->contains(
            fn (RepairOrderLine $line): bool => RepairOrderLineItemPresentation::lineCostIsUnknown($line),
        );
        $partsCostCents = $partsUnknown
            ? null
            : (int) $partLines->sum(
                fn (RepairOrderLine $line): int => (int) round(((float) $line->quantity) * (int) $line->part_cost_cents),
            );
        $partsGrossProfit = $partsCostCents === null ? null : $totals->partsCents() - $partsCostCents;
        $partsMargin = ($partsGrossProfit === null || $totals->partsCents() <= 0)
            ? 'Unknown'
            : number_format(($partsGrossProfit / $totals->partsCents()) * 100, 1).'%';

        $laborLines = $repairOrder->lines->filter(
            fn (RepairOrderLine $line): bool => $line->type->isLabor() && $line->shouldDisplayOnEstimateWorksheet(),
        );
        $laborUnknown = $laborLines->contains(
            fn (RepairOrderLine $line): bool => RepairOrderLineItemPresentation::lineCostIsUnknown($line),
        );
        $laborCostCents = $laborUnknown
            ? null
            : (int) $laborLines->sum(
                fn (RepairOrderLine $line): int => (int) round(((float) $line->quantity) * (int) $line->part_cost_cents),
            );
        $laborGrossProfit = $laborCostCents === null ? null : $totals->laborCents() - $laborCostCents;
        $laborMargin = ($laborGrossProfit === null || $totals->laborCents() <= 0)
            ? 'Unknown'
            : number_format(($laborGrossProfit / $totals->laborCents()) * 100, 1).'%';

        $orderUnknown = $partsUnknown || $laborUnknown || $partsCostCents === null || $laborCostCents === null;
        $salesCents = $totals->subtotalBeforeTaxCents();
        $orderCostCents = $orderUnknown ? null : $partsCostCents + $laborCostCents;
        $orderGrossProfit = $orderCostCents === null ? null : $salesCents - $orderCostCents;
        $orderMargin = ($orderGrossProfit === null || $salesCents <= 0)
            ? 'Unknown'
            : number_format(($orderGrossProfit / $salesCents) * 100, 1).'%';

        return [
            'sales' => $totals->format($salesCents),
            'parts_sales' => $totals->format($totals->partsCents()),
            'parts_cost' => $partsCostCents === null ? 'Unknown' : $totals->format($partsCostCents),
            'parts_gross_profit' => $partsGrossProfit === null ? 'Unknown' : $totals->format($partsGrossProfit),
            'parts_margin' => $partsMargin,
            'labor_sales' => $totals->format($totals->laborCents()),
            'labor_cost' => $laborCostCents === null ? 'Unknown' : $totals->format($laborCostCents),
            'labor_gross_profit' => $laborGrossProfit === null ? 'Unknown' : $totals->format($laborGrossProfit),
            'labor_margin' => $laborMargin,
            'gross_profit' => $orderGrossProfit === null ? 'Unknown' : $totals->format($orderGrossProfit),
            'gross_margin' => $orderMargin,
            'incomplete' => $orderUnknown,
        ];
    }
}
