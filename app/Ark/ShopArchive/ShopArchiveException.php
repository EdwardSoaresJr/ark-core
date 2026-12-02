<?php

namespace App\Ark\ShopArchive;

use RuntimeException;

final class ShopArchiveException extends RuntimeException
{
    public static function invalidManifest(string $detail): self
    {
        return new self('Invalid portable shop archive manifest: '.$detail);
    }

    public static function integrityFailure(string $detail): self
    {
        return new self('Portable shop archive integrity check failed: '.$detail);
    }

    public static function policyViolation(string $detail): self
    {
        return new self('Portable shop archive policy violation: '.$detail);
    }

    public static function destinationRefused(string $detail): self
    {
        return new self('Import refused for this destination: '.$detail);
    }
}