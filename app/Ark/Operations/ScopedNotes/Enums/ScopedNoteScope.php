<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Enums;

enum ScopedNoteScope: string
{
    case Customer = 'customer';
    case Vehicle = 'vehicle';
    case RepairOrder = 'repair_order';
    case Organization = 'organization';
    case Person = 'person';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Customer',
            self::Vehicle => 'Vehicle',
            self::RepairOrder => 'Repair order',
            self::Organization => 'Organization',
            self::Person => 'Contact',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
