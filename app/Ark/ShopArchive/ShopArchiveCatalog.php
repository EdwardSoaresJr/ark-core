<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveCatalog
{
    public static function archiveType(): string
    {
        return (string) config('shop-archive.archive_type');
    }

    public static function formatVersion(): int
    {
        return (int) config('shop-archive.format_version');
    }

    public static function payloadMode(): string
    {
        return (string) config('shop-archive.payload_mode');
    }

    /**
     * @return list<string>
     */
    public static function forbiddenPayloadExtensions(): array
    {
        return array_values(config('shop-archive.forbidden_payload_extensions', []));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function coverage(): array
    {
        $coverage = config('shop-archive.coverage', []);

        return is_array($coverage) ? $coverage : [];
    }

    /**
     * @return list<string>
     */
    public static function requiredTables(): array
    {
        $required = [];
        foreach (self::coverage() as $table => $meta) {
            if (is_array($meta) && ($meta['required'] ?? false) === true) {
                $required[] = (string) $table;
            }
        }

        return $required;
    }

    /**
     * @return list<string>
     */
    public static function excludedTables(): array
    {
        return array_values(config('shop-archive.excluded_tables', []));
    }

    /**
     * @return list<string>
     */
    public static function excludedColumnPatterns(): array
    {
        return array_values(config('shop-archive.excluded_column_patterns', []));
    }

    /**
     * @return list<string>
     */
    public static function nonemptyProbeTables(): array
    {
        return array_values(config('shop-archive.nonempty_probe_tables', []));
    }

    /**
     * @return array<string, list<string>>
     */
    public static function portableEncryptedColumns(): array
    {
        $map = config('shop-archive.portable_encrypted_columns', []);

        return is_array($map) ? $map : [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function restrictedCategories(): array
    {
        $categories = config('shop-archive.restricted_categories', []);

        return is_array($categories) ? $categories : [];
    }

    /**
     * @return list<string>
     */
    public static function applyOrder(): array
    {
        return array_values(config('shop-archive.apply_order', []));
    }

    /**
     * @return list<string>
     */
    public static function authorizedSeedTables(): array
    {
        return array_values(config('shop-archive.authorized_seed_tables', []));
    }
}