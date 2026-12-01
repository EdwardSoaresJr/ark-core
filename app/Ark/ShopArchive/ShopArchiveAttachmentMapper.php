<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Maps archived binaries onto approved private app storage and rewrites DB file references.
 */
final class ShopArchiveAttachmentMapper
{
    public function __construct(
        private readonly ShopArchivePathGuard $paths = new ShopArchivePathGuard,
    ) {}

    /**
     * @return array{files_restored: int, files_skipped: int, paths_rewritten: int}
     */
    public function restore(string $archiveRoot, ShopArchiveManifest $manifest): array
    {
        $diskRoot = rtrim(dirname(Storage::disk('local')->path('.__probe__')), '/');
        $roots = config('shop-archive.attachment_storage.roots', []);
        $restored = 0;
        $skipped = 0;
        $rewritten = 0;
        $writtenFiles = [];

        $index = $this->fileIndex($manifest);

        foreach (ShopArchiveCatalog::coverage() as $table => $meta) {
            if (! is_array($meta) || ($meta['includes_files'] ?? false) !== true) {
                continue;
            }
            if (! isset($manifest->tables[$table])) {
                continue;
            }

            $filesDir = $archiveRoot.'/files/'.$table;
            if (! is_dir($filesDir)) {
                continue;
            }

            $dbTable = ShopArchiveFieldCatalog::dbTable($table);
            $pathColumn = $this->pathColumn($table);

            foreach (scandir($filesDir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $relative = 'files/'.$table.'/'.$entry;
                $this->paths->assertRelativeArchivePath($relative);
                $absolute = $archiveRoot.'/'.$relative;
                $this->paths->assertRealFile($absolute);

                $recordId = $this->recordIdFromArchiveFilename($entry);
                $manifestKey = $table.'#'.$recordId;
                $manifestEntry = $index[$manifestKey] ?? null;
                if ($manifestEntry !== null) {
                    $expected = strtolower((string) ($manifestEntry['sha256'] ?? ''));
                    $actual = hash_file('sha256', $absolute);
                    if (! is_string($actual) || strtolower($actual) !== $expected) {
                        throw ShopArchiveException::integrityFailure('attachment checksum mismatch for '.$relative);
                    }
                }

                $prefix = (string) ($roots[$table] ?? $table);
                $basename = basename($entry);
                if (str_contains($basename, '..') || str_contains($basename, '/')) {
                    throw ShopArchiveException::policyViolation('refused attachment basename: '.$basename);
                }

                $destinationRelative = $prefix.'/'.$recordId.'/'.$basename;
                $this->paths->assertRelativeArchivePath($destinationRelative);
                $destination = $diskRoot.'/'.$destinationRelative;
                if (is_link($destination) || is_link(dirname($destination))) {
                    throw ShopArchiveException::policyViolation('refused symlink target for attachment restore.');
                }

                $parent = dirname($destination);
                if (! is_dir($parent)) {
                    mkdir($parent, 0750, true);
                }

                if (! copy($absolute, $destination)) {
                    throw ShopArchiveException::integrityFailure('could not copy attachment '.$relative);
                }

                clearstatcache(true, $destination);
                if (is_link($destination)) {
                    @unlink($destination);
                    throw ShopArchiveException::policyViolation('refused symlink after attachment restore: '.$destinationRelative);
                }

                $writtenFiles[] = $destination;

                if ($pathColumn !== null && $recordId !== null) {
                    $updated = DB::table($dbTable)
                        ->where('id', $recordId)
                        ->update([$pathColumn => $destinationRelative]);
                    if ($updated > 0) {
                        $rewritten++;
                    }
                }

                $restored++;
            }
        }

        return [
            'files_restored' => $restored,
            'files_skipped' => $skipped,
            'paths_rewritten' => $rewritten,
            '_written_absolute' => $writtenFiles,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fileIndex(ShopArchiveManifest $manifest): array
    {
        $index = [];
        foreach ($manifest->files as $file) {
            $table = (string) ($file['table'] ?? '');
            $recordId = $file['record_id'] ?? null;
            if ($table === '' || $recordId === null) {
                continue;
            }
            $index[$table.'#'.$recordId] = $file;
        }

        return $index;
    }

    private function recordIdFromArchiveFilename(string $entry): ?int
    {
        if (! str_contains($entry, '-')) {
            return null;
        }
        [$id] = explode('-', $entry, 2);
        if (preg_match('/\A\d+\z/', $id) !== 1) {
            return null;
        }

        return (int) $id;
    }

    private function pathColumn(string $archiveTable): ?string
    {
        return match ($archiveTable) {
            'documents', 'inspection_item_photos', 'evidence' => 'storage_path',
            'estimate_documents' => 'pdf_path',
            default => null,
        };
    }

    /**
     * @param  list<string>  $writtenAbsolute
     */
    public static function cleanupWrittenFiles(array $writtenAbsolute): void
    {
        foreach ($writtenAbsolute as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}