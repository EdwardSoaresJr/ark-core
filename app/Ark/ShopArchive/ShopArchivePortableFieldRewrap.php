<?php

namespace App\Ark\ShopArchive;

use Illuminate\Contracts\Encryption\Encrypter;

/**
 * Re-encrypts portable Laravel-encrypted columns under the destination APP_KEY on apply.
 * Foundation pass reports planned rewrap operations; full row apply ships in E2E phase.
 */
final class ShopArchivePortableFieldRewrap
{
    public function __construct(
        private readonly Encrypter $destinationEncrypter,
    ) {}

    /**
     * @return list<array{table: string, column: string, rows: int}>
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
        if ($encrypted === null || $encrypted === '' || $sourceAppKey === null || $sourceAppKey === '') {
            return $encrypted;
        }

        // Stub: decrypt with source key + encrypt with destination is deferred to full apply.
        return $encrypted;
    }
}