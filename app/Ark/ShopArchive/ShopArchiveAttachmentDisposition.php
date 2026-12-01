<?php

namespace App\Ark\ShopArchive;

/**
 * Per-attachment outcomes for complete portable archive export.
 */
final class ShopArchiveAttachmentDisposition
{
    public const SUCCESSFULLY_EXPORTED = 'successfully_exported';

    public const OPTIONAL_MISSING = 'optional_missing';

    public const REQUIRED_MISSING = 'required_missing';

    public const UNSUPPORTED_STORAGE_BACKEND = 'unsupported_storage_backend';

    public const ACCESS_FAILURE = 'access_failure';

    public const EXCEEDS_SIZE_LIMIT = 'exceeds_size_limit';

    public const MODIFIED_DURING_EXPORT = 'modified_during_export';

    public const COPY_HASH_FAILURE = 'copy_hash_failure';

    /**
     * Dispositions that must abort archive completion.
     *
     * @return list<string>
     */
    public static function failureDispositions(): array
    {
        return [
            self::REQUIRED_MISSING,
            self::UNSUPPORTED_STORAGE_BACKEND,
            self::ACCESS_FAILURE,
            self::EXCEEDS_SIZE_LIMIT,
            self::MODIFIED_DURING_EXPORT,
            self::COPY_HASH_FAILURE,
        ];
    }

    public static function isFailure(string $disposition): bool
    {
        return in_array($disposition, self::failureDispositions(), true);
    }
}