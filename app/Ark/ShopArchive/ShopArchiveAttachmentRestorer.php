<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\File;

final class ShopArchiveAttachmentRestorer
{
    public function __construct(
        private readonly ShopArchivePathGuard $paths = new ShopArchivePathGuard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function restore(string $archiveRoot, ShopArchiveManifest $manifest): array
    {
        $restored = 0;
        $skipped = 0;
        $errors = [];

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

            foreach (scandir($filesDir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $relative = 'files/'.$table.'/'.$entry;
                try {
                    $this->paths->assertRelativeArchivePath($relative);
                } catch (ShopArchiveException $e) {
                    $errors[] = $e->getMessage();

                    continue;
                }

                $absolute = $archiveRoot.'/'.$relative;
                $this->paths->assertRealFile($absolute);

                $destinationRelative = 'portable-import/'.$table.'/'.$entry;
                $destination = storage_path('app/'.$destinationRelative);
                $parent = dirname($destination);
                if (! is_dir($parent)) {
                    mkdir($parent, 0755, true);
                }
                if (! copy($absolute, $destination)) {
                    $errors[] = 'could not copy '.$relative;

                    continue;
                }
                clearstatcache(true, $destination);
                if (is_link($destination)) {
                    @unlink($destination);
                    throw ShopArchiveException::policyViolation('refused symlink after file restore: '.$destinationRelative);
                }
                $restored++;
            }
        }

        if ($errors !== []) {
            throw ShopArchiveException::integrityFailure(implode('; ', $errors));
        }

        return [
            'files_restored' => $restored,
            'files_skipped' => $skipped,
        ];
    }
}