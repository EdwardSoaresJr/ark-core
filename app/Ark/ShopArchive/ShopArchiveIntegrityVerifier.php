<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveIntegrityVerifier
{
    public function __construct(
        private readonly ShopArchivePathGuard $paths = new ShopArchivePathGuard,
    ) {}

    public function verifyManifestPayload(ShopArchiveManifest $manifest, string $archiveRoot): void
    {
        foreach ($manifest->tables as $table => $bundle) {
            $relative = $this->paths->assertRelativeArchivePath($bundle['path']);
            $absolute = $archiveRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $this->paths->assertRealFile($absolute);

            $hash = hash_file('sha256', $absolute);
            if (! is_string($hash) || strtolower($hash) !== $bundle['sha256']) {
                throw ShopArchiveException::integrityFailure("checksum mismatch for `{$table}` (expected {$bundle['sha256']}).");
            }
        }
    }

    public function verifyChecksumsFile(string $archiveRoot): void
    {
        $checksumsPath = $archiveRoot.DIRECTORY_SEPARATOR.'checksums.sha256';
        if (! is_file($checksumsPath)) {
            throw ShopArchiveException::integrityFailure('checksums.sha256 is missing.');
        }

        $lines = file($checksumsPath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw ShopArchiveException::integrityFailure('checksums.sha256 could not be read.');
        }

        foreach ($lines as $line) {
            if ($line === '' || str_starts_with(trim($line), '#')) {
                continue;
            }
            if (! preg_match('/^[a-f0-9]{64}\s+(\S+)$/', trim($line), $matches)) {
                throw ShopArchiveException::integrityFailure('invalid checksums.sha256 line: '.$line);
            }

            $relative = $this->paths->assertRelativeArchivePath($matches[1]);
            $absolute = $archiveRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $this->paths->assertRealFile($absolute);

            $hash = hash_file('sha256', $absolute);
            if (! is_string($hash) || strtolower($hash) !== strtolower(substr(trim($line), 0, 64))) {
                throw ShopArchiveException::integrityFailure('checksums.sha256 does not match '.$relative);
            }
        }
    }
}