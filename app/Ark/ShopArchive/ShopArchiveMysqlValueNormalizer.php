<?php

namespace App\Ark\ShopArchive;

use Carbon\CarbonImmutable;

/**
 * Normalizes JSONL field values for strict MySQL column types without double TZ conversion.
 */
final class ShopArchiveMysqlValueNormalizer
{
    public function normalize(string $archiveTable, string $column, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        $kind = ShopArchiveFieldCatalog::fieldKind($archiveTable, $column) ?? 'scalar';

        return match ($kind) {
            'timestamp' => $this->normalizeTimestamp($archiveTable, $column, $value),
            'money_cents' => $this->normalizeMoneyCents($archiveTable, $column, $value),
            'uuid', 'ulid', 'string_id' => $this->normalizeStringIdentifier($value, $archiveTable, $column),
            'boolean' => $this->normalizeBoolean($value, $archiveTable, $column),
            'decimal' => $this->normalizeDecimal($value, $archiveTable, $column),
            'json' => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value,
            'pk', 'fk' => $this->normalizeIdentifier($archiveTable, $column, $value),
            default => $value,
        };
    }

    public function normalizeIdentifier(string $archiveTable, string $column, mixed $value): int|string
    {
        if ($value === null) {
            throw ShopArchiveException::integrityFailure("null identifier `{$archiveTable}.{$column}`.");
        }
        $storage = ShopArchiveFieldCatalog::identifierStorage($archiveTable, $column);
        if ($storage === 'string') {
            if (! is_scalar($value)) {
                throw ShopArchiveException::integrityFailure("non-scalar string identifier `{$archiveTable}.{$column}`.");
            }
            $string = trim((string) $value);
            if ($string === '') {
                throw ShopArchiveException::integrityFailure("empty string identifier `{$archiveTable}.{$column}`.");
            }

            return $string;
        }

        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1) {
            return (int) $value;
        }

        throw ShopArchiveException::integrityFailure("non-integer identifier `{$archiveTable}.{$column}`.");
    }

    private function normalizeTimestamp(string $archiveTable, string $column, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) && ! is_numeric($value)) {
            throw ShopArchiveException::integrityFailure("invalid timestamp `{$archiveTable}.{$column}`.");
        }

        $raw = is_string($value) ? trim($value) : (string) $value;
        if ($raw === '') {
            return null;
        }

        if (preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d+)?\z/', $raw) === 1) {
            $instant = CarbonImmutable::parse($raw, 'UTC');

            return $this->formatMysqlDatetime($instant);
        }

        try {
            $instant = CarbonImmutable::parse($raw);
        } catch (\Throwable) {
            throw ShopArchiveException::integrityFailure("unparseable timestamp `{$archiveTable}.{$column}`.");
        }

        return $this->formatMysqlDatetime($instant);
    }

    private function formatMysqlDatetime(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d H:i:s');
    }

    private function normalizeMoneyCents(string $archiveTable, string $column, mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1) {
            return (int) $value;
        }

        throw ShopArchiveException::integrityFailure("non-integer money field `{$archiveTable}.{$column}`.");
    }

    private function normalizeStringIdentifier(mixed $value, string $archiveTable, string $column): string
    {
        if (! is_scalar($value)) {
            throw ShopArchiveException::integrityFailure("invalid string id `{$archiveTable}.{$column}`.");
        }
        $string = trim((string) $value);
        if ($string === '') {
            throw ShopArchiveException::integrityFailure("empty string id `{$archiveTable}.{$column}`.");
        }

        return $string;
    }

    private function normalizeBoolean(mixed $value, string $archiveTable, string $column): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value;
        }
        if (is_string($value)) {
            $lower = strtolower(trim($value));
            if (in_array($lower, ['1', 'true', 'yes', 'on'], true)) {
                return 1;
            }
            if (in_array($lower, ['0', 'false', 'no', 'off', ''], true)) {
                return 0;
            }
        }

        throw ShopArchiveException::integrityFailure("invalid boolean `{$archiveTable}.{$column}`.");
    }

    private function normalizeDecimal(mixed $value, string $archiveTable, string $column): string
    {
        if (! is_scalar($value)) {
            throw ShopArchiveException::integrityFailure("invalid decimal `{$archiveTable}.{$column}`.");
        }
        $string = trim((string) $value);
        if ($string === '' || ! is_numeric($string)) {
            throw ShopArchiveException::integrityFailure("invalid decimal `{$archiveTable}.{$column}`.");
        }

        return bcadd($string, '0', 6);
    }
}