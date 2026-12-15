<?php

namespace App\Ark\Operations\RepairOrders;

/**
 * Distinguishes established sell, unresolved sell, and intentional zero sell.
 * unit_price_cents remains non-null (0 allowed); basis makes intent enforceable.
 * Null on legacy rows = grandfathered established.
 */
enum SellingPriceBasis: string
{
    case Established = 'established';
    case Unresolved = 'unresolved';
    case IntentionalZero = 'intentional_zero';

    public function blocksCustomerFacingSell(): bool
    {
        return $this === self::Unresolved;
    }
}
