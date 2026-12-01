<?php

namespace App\Ark\ShopArchive;

/**
 * Hook for inventory / money / numbering comparisons before apply (foundation returns structural summary only).
 */
final class ShopArchiveImportReconciliation
{
    /**
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    public function reconcile(ShopArchiveManifest $manifest, array $preview): array
    {
        $issues = [];
        foreach ($preview['tables'] ?? [] as $table => $meta) {
            if (! is_array($meta)) {
                continue;
            }
            if (($meta['matches_manifest_count'] ?? false) !== true) {
                $issues[] = $table.': row count does not match manifest';
            }
        }

        return [
            'matches' => $issues === [],
            'issues' => $issues,
            'manifest_tables' => count($manifest->tables),
            'preview_ready' => (bool) ($preview['ready_for_apply'] ?? false),
        ];
    }
}