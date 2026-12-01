<?php

namespace App\Ark\ShopArchive;

/**
 * Trusted import entrypoint shared by CLI and installer UI.
 */
final class ShopArchiveImportService
{
    public function __construct(
        private readonly ShopArchiveStagedImporter $importer = new ShopArchiveStagedImporter,
        private readonly ShopArchiveReader $reader = new ShopArchiveReader,
    ) {}

    /**
     * @return array{archive_root: string, cleanup: ?string, report: array<string, mixed>}
     */
    public function previewFromPath(string $path, ?string $expectedTenantId = null): array
    {
        [$archiveRoot, $cleanup] = $this->resolveArchiveRoot($path);
        $report = $this->importer->preview($archiveRoot, $expectedTenantId);

        return compact('archiveRoot', 'cleanup', 'report');
    }

    /**
     * @return array{archive_root: string, cleanup: ?string, report: array<string, mixed>}
     */
    public function applyFromPath(string $path, ?string $expectedTenantId = null, ?string $legacyHostSourceAppKey = null): array
    {
        [$archiveRoot, $cleanup] = $this->resolveArchiveRoot($path);
        $report = $this->importer->apply($archiveRoot, $expectedTenantId, $legacyHostSourceAppKey);

        return compact('archiveRoot', 'cleanup', 'report');
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function resolveArchiveRoot(string $path): array
    {
        if (! is_file($path) && ! is_dir($path)) {
            throw ShopArchiveException::integrityFailure('Archive path not found: '.$path);
        }

        if (is_file($path) && str_ends_with(strtolower($path), '.zip')) {
            $cleanup = storage_path('framework/shop-archive-import/'.uniqid('psa-', true));
            $archiveRoot = $this->reader->extractZipTo($path, $cleanup);

            return [$archiveRoot, $cleanup];
        }

        return [$path, null];
    }
}