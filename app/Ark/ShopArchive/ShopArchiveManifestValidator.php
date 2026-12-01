<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveManifestValidator
{
    public function validate(ShopArchiveManifest $manifest): void
    {
        if ($manifest->archiveType !== ShopArchiveCatalog::archiveType()) {
            throw ShopArchiveException::invalidManifest('archive_type must be '.ShopArchiveCatalog::archiveType().'.');
        }

        if ($manifest->formatVersion !== ShopArchiveCatalog::formatVersion()) {
            throw ShopArchiveException::invalidManifest(
                'format_version '.$manifest->formatVersion.' is not supported (expected '.ShopArchiveCatalog::formatVersion().').'
            );
        }

        if ($manifest->payloadMode !== ShopArchiveCatalog::payloadMode()) {
            throw ShopArchiveException::invalidManifest('payload_mode must be '.ShopArchiveCatalog::payloadMode().'.');
        }

        if ($manifest->exportedAt === '') {
            throw ShopArchiveException::invalidManifest('exported_at is required.');
        }

        if (! in_array($manifest->sourceKind, ['standalone', 'hosted_saas'], true)) {
            throw ShopArchiveException::invalidManifest('source_kind must be standalone or hosted_saas.');
        }

        if ($manifest->coreFormatRevision === ''
            || (int) $manifest->coreFormatRevision < (int) config('shop-archive.compatibility.minimum_core_format_revision', 1)) {
            throw ShopArchiveException::invalidManifest('core_format_revision is missing or below the minimum supported revision.');
        }

        foreach ($manifest->tables as $table => $bundle) {
            if (in_array($table, ShopArchiveCatalog::excludedTables(), true)) {
                throw ShopArchiveException::policyViolation("manifest lists excluded table `{$table}`.");
            }
            if ($bundle['path'] === '' || ! str_starts_with($bundle['path'], 'payload/tables/')) {
                throw ShopArchiveException::invalidManifest("table `{$table}` has an invalid payload path.");
            }
            if (! preg_match('/\.jsonl$/', $bundle['path'])) {
                throw ShopArchiveException::invalidManifest("table `{$table}` must use structured_jsonl (.jsonl).");
            }
            if ($bundle['sha256'] === '' || ! preg_match('/^[a-f0-9]{64}$/', $bundle['sha256'])) {
                throw ShopArchiveException::invalidManifest("table `{$table}` sha256 is invalid.");
            }
        }
    }
}