<?php

namespace App\Ark\ShopArchive;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;

/**
 * Source-side transformation for portable encrypted columns during export.
 */
final class ShopArchivePortableFieldExporter
{
    public function __construct(
        private readonly ?Encrypter $sourceEncrypter = null,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     * @return array{row: array<string, mixed>, used_portable_secrets: bool}
     */
    public function transformRow(string $archiveTable, array $row, string $transportKey): array
    {
        $columns = ShopArchiveCatalog::portableEncryptedColumns()[$archiveTable] ?? [];
        if ($columns === []) {
            return ['row' => $row, 'used_portable_secrets' => false];
        }

        $used = false;
        foreach ($columns as $column) {
            if (! array_key_exists($column, $row) || $row[$column] === null || $row[$column] === '') {
                continue;
            }
            $value = $row[$column];
            if (! is_string($value)) {
                continue;
            }
            $row[$column] = $this->exportPortableValue($value, $transportKey);
            $used = true;
        }

        return ['row' => $row, 'used_portable_secrets' => $used];
    }

    public function exportPortableValue(string $laravelCiphertext, string $transportKey): string
    {
        if (ShopArchivePortableSecretCodec::isPortableEnvelope($laravelCiphertext)) {
            return $laravelCiphertext;
        }

        $encrypter = $this->sourceEncrypter ?? app(Encrypter::class);
        try {
            $plaintext = $encrypter->decryptString($laravelCiphertext);
        } catch (DecryptException) {
            throw ShopArchiveException::integrityFailure('could not decrypt Laravel-encrypted export field with source APP_KEY.');
        }

        return ShopArchivePortableSecretCodec::encode($plaintext, $transportKey);
    }
}