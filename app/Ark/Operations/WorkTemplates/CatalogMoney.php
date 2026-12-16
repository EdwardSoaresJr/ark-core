<?php

namespace App\Ark\Operations\WorkTemplates;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Strict catalog dollar amounts.
 *
 * Valid syntax after trim: 0, or a non-zero integer dollar amount with no
 * leading zeros, optionally followed by a decimal point and one or two digits.
 * Examples: 0, 0.00, 12, 12.5, 12.50.
 * Rejected: signs, currency symbols, thousands separators, scientific notation,
 * more than two decimal places, and amounts above unsigned 32-bit cents.
 *
 * Blank or omitted values stay null (unknown / unset). Explicit zero is 0 cents.
 */
final class CatalogMoney
{
    public const MAX_CENTS = 4_294_967_295;

    public const SYNTAX = '/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/';

    public static function isBlank(mixed $raw): bool
    {
        return $raw === null || trim((string) $raw) === '';
    }

    public static function centsOrNull(mixed $raw, string $attribute = 'amount'): ?int
    {
        if (self::isBlank($raw)) {
            return null;
        }

        if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
            self::reject($attribute);
        }

        $value = trim((string) $raw);

        if (is_float($raw)) {
            $value = rtrim(rtrim(sprintf('%.10F', $raw), '0'), '.');
            if ($value === '') {
                $value = '0';
            }
        }

        if (preg_match(self::SYNTAX, $value) !== 1) {
            self::reject($attribute);
        }

        $cents = BigDecimal::of($value)
            ->multipliedBy(100)
            ->toScale(0, RoundingMode::UNNECESSARY)
            ->toInt();

        if ($cents < 0 || $cents > self::MAX_CENTS) {
            self::reject($attribute);
        }

        return $cents;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public static function assertLines(array $lines): void
    {
        foreach (array_values($lines) as $index => $row) {
            foreach (['unit_price', 'part_cost'] as $field) {
                if (! array_key_exists($field, $row)) {
                    continue;
                }

                self::centsOrNull($row[$field], 'lines.'.$index.'.'.$field);
            }
        }
    }

    private static function reject(string $attribute): never
    {
        throw ValidationException::withMessages([
            $attribute => 'Enter a dollar amount with up to two decimal places, for example 12.50.',
        ]);
    }
}
