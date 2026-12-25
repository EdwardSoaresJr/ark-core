<?php

namespace App\Ark\Operations\Financial;

enum ShopDepositPolicyMode: string
{
    case None = 'none';
    case Manual = 'manual';
    case Automatic = 'automatic';
    case AutomaticParts = 'automatic_parts';
    case AutomaticTotal = 'automatic_total';

    /**
     * @return list<self>
     */
    public static function collectionCases(): array
    {
        return [self::None, self::Manual, self::Automatic];
    }

    public function collectionMode(): self
    {
        return match ($this) {
            self::AutomaticParts, self::AutomaticTotal => self::Automatic,
            default => $this,
        };
    }

    public function isAutomatic(): bool
    {
        return $this->collectionMode() === self::Automatic;
    }

    public function usesLegacyAutomaticCalculation(): bool
    {
        return $this === self::AutomaticParts || $this === self::AutomaticTotal;
    }

    public function label(): string
    {
        return match ($this) {
            self::None => 'Disabled',
            self::Manual => 'Manually Requested',
            self::Automatic, self::AutomaticParts, self::AutomaticTotal => 'Automatically Calculated',
        };
    }
}
