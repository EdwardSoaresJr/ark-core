<?php

namespace App\Ark\Operations\PartsPricing;

enum PartsPricingMethod: string
{
    case Matrix = 'matrix';
    case TargetGrossMargin = 'target_gross_margin';
    case Progressive = 'progressive';

    public function label(): string
    {
        return match ($this) {
            self::Matrix => 'Parts Matrix',
            self::TargetGrossMargin => 'Target Gross Margin',
            self::Progressive => 'Progressive Pricing',
        };
    }
}
