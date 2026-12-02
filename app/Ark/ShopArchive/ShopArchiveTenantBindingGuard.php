<?php

namespace App\Ark\ShopArchive;

/**
 * Cross-tenant import refusal stub for hosted runtimes (Stancl supplies expected tenant id).
 */
final class ShopArchiveTenantBindingGuard
{
    public function assertBinding(?string $expectedTenantId, ShopArchiveManifest $manifest): void
    {
        if ($expectedTenantId === null || $expectedTenantId === '') {
            return;
        }

        if ($manifest->sourceTenantId === null || $manifest->sourceTenantId === '') {
            throw ShopArchiveException::policyViolation(
                'archive has no source_tenant_id; hosted import requires tenant binding metadata.'
            );
        }

        if ($manifest->sourceTenantId !== $expectedTenantId) {
            throw ShopArchiveException::policyViolation(
                'source_tenant_id does not match the bound tenant; cross-tenant import is refused.'
            );
        }
    }
}