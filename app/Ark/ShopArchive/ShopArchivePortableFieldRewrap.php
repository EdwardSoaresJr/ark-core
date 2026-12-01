<?php

namespace App\Ark\ShopArchive;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Encryption\Encrypter as LaravelEncrypter;

/**
 * Destination-side unwrap of portable secret envelopes into Laravel ciphertext.
 * Customer portability never requires the source APP_KEY.
 */
final class ShopArchivePortableFieldRewrap
{
    public function __construct(
        private readonly ?Encrypter $destinationEncrypter = null,
    ) {}

    /**
     * @return list<array{table: string, column: string, rows: int, action: string}>
     */
    public function plan(ShopArchiveManifest $manifest, ShopArchiveImportPreview $preview, string $archiveRoot): array
    {
        $planned = [];
        $columnsByTable = ShopArchiveCatalog::portableEncryptedColumns();

        $summary = $preview->summarize($archiveRoot, $manifest);
        foreach ($columnsByTable as $table => $columns) {
            if (! isset($manifest->tables[$table])) {
                continue;
            }
            $rowCount = (int) ($summary['tables'][$table]['rows'] ?? 0);
            foreach ($columns as $column) {
                $planned[] = [
                    'table' => $table,
                    'column' => $column,
                    'rows' => $rowCount,
                    'action' => 'unwrap_portable_secret_to_destination_app_key',
                ];
            }
        }

        return $planned;
    }

    public function unwrapToDestination(?string $value, ShopArchiveManifest $manifest, ?string $legacyHostSourceAppKey = null): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (ShopArchivePortableSecretCodec::isPortableEnvelope($value)) {
            $transportKey = ShopArchivePortableSecretCodec::transportKeyFromManifest($manifest);
            if ($transportKey === null) {
                throw ShopArchiveException::invalidManifest('portable secret field present but manifest.portable_secrets is missing.');
            }
            $plaintext = ShopArchivePortableSecretCodec::decode($value, $transportKey);
            $destination = $this->destinationEncrypter ?? app(Encrypter::class);

            return $destination->encryptString($plaintext);
        }

        if (ShopArchivePortableSecretCodec::looksLikeLaravelCiphertext($value)) {
            return $this->rewrapLegacyLaravelCiphertext($value, $legacyHostSourceAppKey);
        }

        return $value;
    }

    /**
     * Legacy full-host restore only — not customer portable import.
     */
    public function rewrapLegacyLaravelCiphertext(string $encrypted, ?string $sourceAppKey): string
    {
        if ($sourceAppKey === null || $sourceAppKey === '') {
            throw ShopArchiveException::integrityFailure(
                'archive stores source Laravel ciphertext; re-export with portable secret envelopes or use legacy full-host restore with --legacy-host-source-app-key.'
            );
        }

        $destination = $this->destinationEncrypter ?? app(Encrypter::class);
        $source = $this->sourceEncrypter($sourceAppKey);

        try {
            $plain = $source->decryptString($encrypted);
        } catch (DecryptException) {
            throw ShopArchiveException::integrityFailure('could not decrypt legacy Laravel ciphertext with supplied legacy host APP_KEY.');
        }

        return $destination->encryptString($plain);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function rewrapRow(
        string $archiveTable,
        array $row,
        ShopArchiveManifest $manifest,
        ?string $legacyHostSourceAppKey = null,
    ): array {
        $encryptedColumns = ShopArchiveCatalog::portableEncryptedColumns()[$archiveTable] ?? [];
        if ($encryptedColumns === []) {
            return $row;
        }

        foreach ($encryptedColumns as $column) {
            if (! array_key_exists($column, $row)) {
                continue;
            }
            $value = $row[$column];
            if (! is_string($value)) {
                continue;
            }
            $row[$column] = $this->unwrapToDestination($value, $manifest, $legacyHostSourceAppKey);
        }

        return $row;
    }

    private function sourceEncrypter(string $sourceAppKey): Encrypter
    {
        $key = $this->normalizeKey($sourceAppKey);

        return new LaravelEncrypter($key, config('app.cipher'));
    }

    private function normalizeKey(string $key): string
    {
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return $key;
    }
}