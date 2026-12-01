<?php

namespace Tests\Support;

use App\Ark\ShopArchive\ShopArchiveCatalog;

final class ShopArchiveFixtures
{
    /**
     * @param  array<string, list<array<string, mixed>>>  $tableRows
     */
    public static function writeDirectory(string $root, array $tableRows = [], int $formatVersion = 1, ?string $sourceTenantId = 'tenant-a'): string
    {
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new \RuntimeException('cannot create '.$root);
        }

        $tablesMeta = [];
        $checksumLines = [];

        foreach ($tableRows as $table => $rows) {
            $relative = 'payload/tables/'.$table.'.jsonl';
            $absolute = $root.'/'.$relative;
            $dir = dirname($absolute);
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            $jsonl = implode("\n", array_map(
                static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR),
                $rows
            ))."\n";
            file_put_contents($absolute, $jsonl);
            $hash = hash('sha256', $jsonl);
            $checksumLines[] = $hash.'  '.$relative;
            $tablesMeta[$table] = [
                'path' => $relative,
                'rows' => count($rows),
                'sha256' => $hash,
                'columns' => $rows === [] ? ['id'] : array_keys($rows[0]),
            ];
        }

        foreach (ShopArchiveCatalog::requiredTables() as $required) {
            if (! isset($tablesMeta[$required])) {
                $tablesMeta[$required] = [
                    'path' => 'payload/tables/'.$required.'.jsonl',
                    'rows' => 0,
                    'sha256' => hash('sha256', "\n"),
                    'columns' => ['id'],
                ];
                $relative = $tablesMeta[$required]['path'];
                $absolute = $root.'/'.$relative;
                $dir = dirname($absolute);
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }
                file_put_contents($absolute, "\n");
                $checksumLines[] = $tablesMeta[$required]['sha256'].'  '.$relative;
            }
        }

        $manifest = [
            'archive_type' => ShopArchiveCatalog::archiveType(),
            'format_version' => $formatVersion,
            'payload_mode' => ShopArchiveCatalog::payloadMode(),
            'exported_at' => '2026-12-01T12:00:00Z',
            'source_kind' => 'hosted_saas',
            'installation_uuid' => '11111111-1111-1111-1111-111111111111',
            'source_tenant_id' => $sourceTenantId,
            'core_format_revision' => '1',
            'tables' => $tablesMeta,
            'exclusions_applied' => ['column_patterns', 'excluded_tables'],
        ];

        file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        file_put_contents($root.'/checksums.sha256', implode("\n", $checksumLines)."\n");

        return $root;
    }
}