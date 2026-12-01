<?php

namespace App\Ark\ShopArchive;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Encryption\Encrypter as LaravelEncrypter;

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
                    'action' => 'rewrap_to_destination_app_key',
                ];
            }
        }

        return $planned;
    }

    public function rewrapValue(?string $encrypted, ?string $sourceAppKey): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return $encrypted;
        }
        if ($sourceAppKey === null || $sourceAppKey === '') {
            throw ShopArchiveException::integrityFailure('source APP_KEY is required to re-wrap portable encrypted fields.');
        }

        $destination = $this->destinationEncrypter ?? app(Encrypter::class);
        $source = $this->sourceEncrypter($sourceAppKey);

        try {
            $plain = $source->decryptString($encrypted);
        } catch (DecryptException) {
            throw ShopArchiveException::integrityFailure('could not decrypt portable field with supplied source APP_KEY.');
        }

        return $destination->encryptString($plain);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function rewrapRow(string $archiveTable, array $row, ?string $sourceAppKey): array
    {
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
            $row[$column] = $this->rewrapValue($value, $sourceAppKey);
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