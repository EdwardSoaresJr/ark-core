<?php

namespace App\Ark\ShopArchive;

final class ShopArchivePathGuard
{
    public function assertRelativeArchivePath(string $relative): string
    {
        $relative = str_replace('\\', '/', trim($relative));

        if ($relative === '' || str_starts_with($relative, '/')) {
            throw ShopArchiveException::policyViolation('absolute paths are not allowed in archives.');
        }

        if (str_contains($relative, "\0")) {
            throw ShopArchiveException::policyViolation('NUL bytes in paths are not allowed.');
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '..') {
                throw ShopArchiveException::policyViolation('path traversal is not allowed (`..` in '.$relative.').');
            }
        }

        foreach (ShopArchiveCatalog::forbiddenPayloadExtensions() as $extension) {
            if (preg_match('/\.'.preg_quote($extension, '/').'$/i', $relative)) {
                throw ShopArchiveException::policyViolation('forbidden payload extension `.'.$extension.'` in '.$relative);
            }
        }

        return $relative;
    }

    public function assertRealFile(string $absolutePath): void
    {
        if (! is_file($absolutePath)) {
            throw ShopArchiveException::integrityFailure('missing file '.$absolutePath);
        }

        if (is_link($absolutePath)) {
            throw ShopArchiveException::policyViolation('symlinks are not allowed in archives ('.$absolutePath.').');
        }
    }

    /**
     * @param  iterable<string>  $relativePaths
     */
    public function assertEachRelative(iterable $relativePaths): void
    {
        foreach ($relativePaths as $relative) {
            $this->assertRelativeArchivePath((string) $relative);
        }
    }
}