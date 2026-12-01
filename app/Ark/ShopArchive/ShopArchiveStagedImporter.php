<?php

namespace App\Ark\ShopArchive;

final class ShopArchiveStagedImporter
{
    public function __construct(
        private readonly ShopArchiveReader $reader = new ShopArchiveReader,
        private readonly ShopArchiveManifestValidator $manifestValidator = new ShopArchiveManifestValidator,
        private readonly ShopArchiveCompletenessVerifier $completeness = new ShopArchiveCompletenessVerifier,
        private readonly ShopArchiveIntegrityVerifier $integrity = new ShopArchiveIntegrityVerifier,
        private readonly ShopArchiveDestinationGuard $destination = new ShopArchiveDestinationGuard,
        private readonly ShopArchiveTenantBindingGuard $tenantBinding = new ShopArchiveTenantBindingGuard,
        private readonly ShopArchiveImportPreview $preview = new ShopArchiveImportPreview,
        private readonly ShopArchiveImportReconciliation $reconciliation = new ShopArchiveImportReconciliation,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(string $archiveRoot, ?string $expectedTenantId = null): array
    {
        $manifest = $this->reader->loadManifest($archiveRoot);
        $this->manifestValidator->validate($manifest);
        $this->completeness->verify($manifest);
        $this->integrity->verifyChecksumsFile($archiveRoot);
        $this->integrity->verifyManifestPayload($manifest, $archiveRoot);
        $this->tenantBinding->assertBinding($expectedTenantId, $manifest);

        $summary = $this->preview->summarize($archiveRoot, $manifest);
        $recon = $this->reconciliation->reconcile($manifest, $summary);

        return [
            'stage' => 'preview_validated',
            'manifest' => $manifest->toArray(),
            'preview' => $summary,
            'reconciliation' => $recon,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function apply(string $archiveRoot, bool $allowNonempty = false, ?string $expectedTenantId = null): array
    {
        if (! $allowNonempty) {
            $this->destination->assertCleanStandaloneDestination();
        }

        $report = $this->preview($archiveRoot, $expectedTenantId);
        if (($report['reconciliation']['matches'] ?? false) !== true) {
            throw ShopArchiveException::integrityFailure('reconciliation failed; refusing apply.');
        }

        return array_merge($report, [
            'stage' => 'apply_validated_not_written',
            'note' => 'Row-level import and file restore are not implemented in Phase 4 foundation.',
        ]);
    }
}