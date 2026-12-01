<?php

namespace App\Ark\ShopArchive;

/**
 * @phpstan-type TableBundle array{path: string, rows: int, sha256: string, columns: list<string>}
 */
final class ShopArchiveManifest
{
    /**
     * @param  array<string, TableBundle>  $tables
     * @param  list<string>  $exclusionsApplied
     */
    public function __construct(
        public readonly string $archiveType,
        public readonly int $formatVersion,
        public readonly string $payloadMode,
        public readonly string $exportedAt,
        public readonly string $sourceKind,
        public readonly ?string $installationUuid,
        public readonly ?string $sourceTenantId,
        public readonly array $tables,
        public readonly array $exclusionsApplied,
        public readonly string $coreFormatRevision,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $tables = [];
        foreach (is_array($data['tables'] ?? null) ? $data['tables'] : [] as $name => $bundle) {
            if (! is_array($bundle)) {
                continue;
            }
            $tables[(string) $name] = [
                'path' => (string) ($bundle['path'] ?? ''),
                'rows' => (int) ($bundle['rows'] ?? 0),
                'sha256' => strtolower((string) ($bundle['sha256'] ?? '')),
                'columns' => array_values(array_map('strval', is_array($bundle['columns'] ?? null) ? $bundle['columns'] : [])),
            ];
        }

        return new self(
            archiveType: (string) ($data['archive_type'] ?? ''),
            formatVersion: (int) ($data['format_version'] ?? 0),
            payloadMode: (string) ($data['payload_mode'] ?? ''),
            exportedAt: (string) ($data['exported_at'] ?? ''),
            sourceKind: (string) ($data['source_kind'] ?? ''),
            installationUuid: isset($data['installation_uuid']) ? (string) $data['installation_uuid'] : null,
            sourceTenantId: isset($data['source_tenant_id']) ? (string) $data['source_tenant_id'] : null,
            tables: $tables,
            exclusionsApplied: array_values(array_map('strval', is_array($data['exclusions_applied'] ?? null) ? $data['exclusions_applied'] : [])),
            coreFormatRevision: (string) ($data['core_format_revision'] ?? ''),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'archive_type' => $this->archiveType,
            'format_version' => $this->formatVersion,
            'payload_mode' => $this->payloadMode,
            'exported_at' => $this->exportedAt,
            'source_kind' => $this->sourceKind,
            'installation_uuid' => $this->installationUuid,
            'source_tenant_id' => $this->sourceTenantId,
            'tables' => $this->tables,
            'exclusions_applied' => $this->exclusionsApplied,
            'core_format_revision' => $this->coreFormatRevision,
        ];
    }
}