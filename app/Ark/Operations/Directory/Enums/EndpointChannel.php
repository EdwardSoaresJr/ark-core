<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Enums;

enum EndpointChannel: string
{
    case Phone = 'phone';
    case Email = 'email';
    case Address = 'address';
    case Website = 'website';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
