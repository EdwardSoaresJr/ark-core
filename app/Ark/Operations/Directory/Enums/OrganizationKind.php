<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Enums;

enum OrganizationKind: string
{
    case Warranty = 'warranty';
    case Supplier = 'supplier';
    case Dealer = 'dealer';
    case Towing = 'towing';
    case Insurance = 'insurance';
    case Sublet = 'sublet';
    case Fleet = 'fleet';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Warranty => 'Warranty',
            self::Supplier => 'Supplier',
            self::Dealer => 'Dealer',
            self::Towing => 'Towing',
            self::Insurance => 'Insurance',
            self::Sublet => 'Sublet',
            self::Fleet => 'Fleet',
            self::General => 'General',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
