<?php

namespace App\Ark\Operations\RepairOrders;

/**
 * Machine-checkable acquisition cost posture on an RO line.
 * Null on legacy rows = grandfathered (not reclassified).
 */
enum AcquisitionCostBasis: string
{
    case Unknown = 'unknown';
    case Verified = 'verified';
    case Estimated = 'estimated';
    case IntentionalZero = 'intentional_zero';
    case NotApplicable = 'not_applicable';

    public function isUnknown(): bool
    {
        return $this === self::Unknown;
    }
}
