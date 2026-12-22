<?php

namespace App\Ark\Operations\Financial;

enum ShopDepositPolicyMode: string
{
    case None = 'none';
    case Manual = 'manual';
    case AutomaticParts = 'automatic_parts';
    case AutomaticTotal = 'automatic_total';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No required deposits',
            self::Manual => 'Manually requested deposits',
            self::AutomaticParts => 'Automatic deposits based on approved parts',
            self::AutomaticTotal => 'Automatic deposits based on the approved repair total',
        };
    }
}
