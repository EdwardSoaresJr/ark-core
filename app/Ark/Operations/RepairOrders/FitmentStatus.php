<?php

namespace App\Ark\Operations\RepairOrders;

enum FitmentStatus: string
{
    case Unknown = 'unknown';
    case RequiredUnresolved = 'required_unresolved';
    case Confirmed = 'confirmed';
    case NotApplicable = 'not_applicable';

    /**
     * Only explicitly required, unresolved fitment gates customer documents.
     * Informational Unknown (deferred vehicle applicability) does not.
     */
    public function blocksCustomerFacingFitment(): bool
    {
        return $this === self::RequiredUnresolved;
    }
}
