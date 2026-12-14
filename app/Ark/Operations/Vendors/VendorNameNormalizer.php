<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors;

final class VendorNameNormalizer
{
    public static function normalize(?string $name): string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '') {
            return '';
        }

        $collapsed = preg_replace('/\s+/u', ' ', $trimmed) ?? $trimmed;

        return mb_strtolower($collapsed);
    }
}
