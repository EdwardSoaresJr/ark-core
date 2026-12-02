<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveImportPreview
{
    public function __construct(
        private readonly ShopArchiveReader $reader = new ShopArchiveReader,
        private readonly ShopArchiveExclusionPolicy $exclusions = new ShopArchiveExclusionPolicy,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summarize(string $archiveRoot, ShopArchiveManifest $manifest): array
    {
        $tables = [];
        foreach ($manifest->tables as $table => $bundle) {
            $rows = $this->reader->readTableRows($archiveRoot, $manifest, $table);
            ShopArchiveFieldCatalog::assertManifestColumnsAllowed($table, $bundle['columns']);
            $this->exclusions->assertColumnsAllowed($table, $bundle['columns']);
            foreach ($rows as $row) {
                $this->exclusions->assertColumnsAllowed($table, array_keys($row));
            }

            $tables[$table] = [
                'rows' => count($rows),
                'manifest_rows' => $bundle['rows'],
                'matches_manifest_count' => count($rows) === $bundle['rows'],
                'columns' => $bundle['columns'],
            ];
        }

        return [
            'archive_type' => $manifest->archiveType,
            'format_version' => $manifest->formatVersion,
            'source_kind' => $manifest->sourceKind,
            'installation_uuid' => $manifest->installationUuid,
            'tables' => $tables,
            'ready_for_apply' => collect($tables)->every(fn (array $meta): bool => $meta['matches_manifest_count'] === true),
        ];
    }
}