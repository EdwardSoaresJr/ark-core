<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Enums;

enum RepairOrderParticipantRole: string
{
    case Warranty = 'warranty';
    case Supplier = 'supplier';
    case Adjuster = 'adjuster';
    case Driver = 'driver';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Warranty => 'Warranty',
            self::Supplier => 'Supplier',
            self::Adjuster => 'Adjuster',
            self::Driver => 'Driver',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
