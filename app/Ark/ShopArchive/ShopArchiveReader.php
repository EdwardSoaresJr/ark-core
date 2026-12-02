<?php

namespace App\Ark\ShopArchive;

use ZipArchive;

final class ShopArchiveReader
{
    public function __construct(
        private readonly ShopArchivePathGuard $paths = new ShopArchivePathGuard,
    ) {}

    public function loadManifest(string $archiveRoot): ShopArchiveManifest
    {
        $manifestPath = $archiveRoot.DIRECTORY_SEPARATOR.'manifest.json';
        if (! is_file($manifestPath)) {
            throw ShopArchiveException::invalidManifest('manifest.json is missing.');
        }

        $decoded = json_decode((string) file_get_contents($manifestPath), true);
        if (! is_array($decoded)) {
            throw ShopArchiveException::invalidManifest('manifest.json is not valid JSON.');
        }

        return ShopArchiveManifest::fromArray($decoded);
    }

    /**
     * Extract a .zip archive to a directory with path traversal and symlink refusal.
     */
    public function extractZipTo(string $zipPath, string $destination): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw ShopArchiveException::integrityFailure('PHP Zip extension is required to read portable shop archives.');
        }

        if (! is_dir($destination) && ! mkdir($destination, 0700, true) && ! is_dir($destination)) {
            throw ShopArchiveException::integrityFailure('could not create extraction directory.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ShopArchiveException::integrityFailure('could not open archive zip.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! is_string($name) || str_ends_with($name, '/')) {
                continue;
            }
            $relative = $this->paths->assertRelativeArchivePath($name);
            $target = $destination.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $parent = dirname($target);
            if (! is_dir($parent) && ! mkdir($parent, 0700, true) && ! is_dir($parent)) {
                $zip->close();
                throw ShopArchiveException::integrityFailure('could not create path '.$parent);
            }

            $payload = $zip->getFromIndex($i);
            if ($payload === false) {
                $zip->close();
                throw ShopArchiveException::integrityFailure('could not read '.$relative.' from zip.');
            }

            file_put_contents($target, $payload);
            clearstatcache(true, $target);
            if (is_link($target)) {
                @unlink($target);
                $zip->close();
                throw ShopArchiveException::policyViolation('symlinks are not allowed (zip entry '.$relative.').');
            }
        }

        $zip->close();

        return $destination;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readTableRows(string $archiveRoot, ShopArchiveManifest $manifest, string $table): array
    {
        if (! isset($manifest->tables[$table])) {
            throw ShopArchiveException::integrityFailure("table bundle `{$table}` is not in the manifest.");
        }

        $bundle = $manifest->tables[$table];
        $relative = $this->paths->assertRelativeArchivePath($bundle['path']);
        $absolute = $archiveRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $this->paths->assertRealFile($absolute);

        $rows = [];
        $handle = fopen($absolute, 'rb');
        if ($handle === false) {
            throw ShopArchiveException::integrityFailure('could not read '.$relative);
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (! is_array($decoded)) {
                fclose($handle);
                throw ShopArchiveException::integrityFailure('corrupt JSONL in '.$relative);
            }
            $rows[] = $decoded;
        }
        fclose($handle);

        return $rows;
    }
}