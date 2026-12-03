<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Enums;

enum ScopedNoteVisibility: string
{
    case Internal = 'internal';
    case CustomerAuthorized = 'customer_authorized';

    public function isCustomerFacing(): bool
    {
        return $this === self::CustomerAuthorized;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
