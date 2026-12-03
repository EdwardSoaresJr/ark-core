<?php

namespace App\Ark\Operations\RepairOrders;

/**
 * Wording shown after deferred work or a recommendation is added to a current estimate. The added work is
 * always a recommendation awaiting the customer's decision, and a price that moved since it was deferred is
 * called out so the advisor reviews it before sending.
 */
final class HistoricalPriceNotice
{
    public static function message(int $historicalCents, int $currentCents, bool $repriced = false): string
    {
        $notice = ' Added as a recommendation - the customer still has to approve it.';

        if ($historicalCents > 0 && $historicalCents !== $currentCents) {
            $notice .= sprintf(
                ' Price differs: $%s on this estimate vs $%s when it was deferred. Review the pricing before sending.',
                number_format($currentCents / 100, 2),
                number_format($historicalCents / 100, 2),
            );
        }

        if ($repriced) {
            $notice .= ' Prices were set from current rates, not copied; review them before sending.';
        }

        return $notice;
    }

    /** @param  iterable<RepairOrderLine>  $lines */
    public static function totalCents(iterable $lines): int
    {
        $total = 0;

        foreach ($lines as $line) {
            $total += (int) ($line->total_cents ?: $line->subtotal_cents);
        }

        return $total;
    }
}
