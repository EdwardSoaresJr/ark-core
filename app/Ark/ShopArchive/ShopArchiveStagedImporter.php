<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\DB;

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
        private readonly ShopArchiveRowApplier $rowApplier = new ShopArchiveRowApplier,
        private readonly ShopArchiveSequenceReconciler $sequences = new ShopArchiveSequenceReconciler,
        private readonly ShopArchiveAttachmentMapper $attachments = new ShopArchiveAttachmentMapper,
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
        $recon = $this->reconciliation->reconcile($manifest, $summary, $archiveRoot);

        ShopArchiveImportStaging::writeState(ShopArchiveImportStaging::STATE_VALIDATED, [
            'archive_root' => $archiveRoot,
        ]);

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
    public function apply(string $archiveRoot, ?string $expectedTenantId = null, ?string $legacyHostSourceAppKey = null): array
    {
        $this->destination->assertCleanStandaloneDestination();

        ShopArchiveImportStaging::writeState(ShopArchiveImportStaging::STATE_STAGED, [
            'archive_root' => $archiveRoot,
        ]);

        $writtenFiles = [];

        try {
            $report = $this->preview($archiveRoot, $expectedTenantId);
            if (($report['reconciliation']['matches'] ?? false) !== true) {
                throw ShopArchiveException::integrityFailure('reconciliation failed; refusing apply.');
            }

            $manifest = $this->reader->loadManifest($archiveRoot);

            $apply = [];
            $files = [];
            $postFinancial = [];

            DB::transaction(function () use (
                $archiveRoot,
                $manifest,
                $legacyHostSourceAppKey,
                &$apply,
                &$files,
                &$postFinancial,
                &$writtenFiles,
            ): void {
                $apply = $this->rowApplier->apply($archiveRoot, $manifest, $legacyHostSourceAppKey);
                ShopArchiveImportStaging::writeState(ShopArchiveImportStaging::STATE_ROWS_APPLIED, $apply);

                $files = $this->attachments->restore($archiveRoot, $manifest);
                $writtenFiles = is_array($files['_written_absolute'] ?? null) ? $files['_written_absolute'] : [];
                unset($files['_written_absolute']);
                ShopArchiveImportStaging::writeState(ShopArchiveImportStaging::STATE_FILES_RESTORED, $files);

                $postFinancial = $this->reconciliation->verifyDestinationFinancials($manifest, $archiveRoot);
                if ($postFinancial['matches'] !== true) {
                    throw ShopArchiveException::integrityFailure(
                        'post-apply financial reconciliation failed: '.implode('; ', $postFinancial['mismatches'] ?? [])
                    );
                }
                ShopArchiveImportStaging::writeState(ShopArchiveImportStaging::STATE_RECONCILED, $postFinancial);
            });

            $sequenceIds = is_array($apply['sequence_ids'] ?? null) ? $apply['sequence_ids'] : [];
            $this->sequences->reconcile($sequenceIds);
            unset($apply['sequence_ids']);

            $result = array_merge($report, [
                'stage' => 'apply_committed',
                'apply' => $apply,
                'files' => $files,
                'post_apply_financial' => $postFinancial,
            ]);
            ShopArchiveImportStaging::writeState(ShopArchiveImportStaging::STATE_COMMITTED, [
                'stage' => 'apply_committed',
            ]);

            return $result;
        } catch (ShopArchiveException $exception) {
            ShopArchiveAttachmentMapper::cleanupWrittenFiles($writtenFiles);
            ShopArchiveImportStaging::markFailed($exception->getMessage());
            throw $exception;
        }
    }
}