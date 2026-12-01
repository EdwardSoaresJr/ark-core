<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveCompletenessVerifier
{
    public function verify(ShopArchiveManifest $manifest): void
    {
        $missing = [];
        foreach (ShopArchiveCatalog::requiredTables() as $table) {
            if (! isset($manifest->tables[$table])) {
                $missing[] = $table;
            }
        }

        if ($missing !== []) {
            throw ShopArchiveException::integrityFailure(
                'archive is incomplete; missing required table bundles: '.implode(', ', $missing)
            );
        }
    }
}