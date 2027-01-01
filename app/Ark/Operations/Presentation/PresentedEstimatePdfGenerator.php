<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentPdfSnapshot;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Documents\PdfRenderer;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class PresentedEstimatePdfGenerator
{
    public function __construct(
        private readonly EstimateDocumentService $documents,
        private readonly EstimateDocumentPdfSnapshot $pdfSnapshot,
        private readonly PdfRenderer $renderer,
    ) {}

    public function generate(EstimatePresentationRevision $revision): ?string
    {
        $snapshot = is_array($revision->snapshot_json) ? $revision->snapshot_json : [];
        if ($snapshot === []) {
            return null;
        }

        $revision->loadMissing('repairOrder');
        $repairOrder = $revision->repairOrder;
        if ($repairOrder === null) {
            return null;
        }

        $document = EstimateDocument::query()
            ->where('repair_order_id', $revision->repair_order_id)
            ->where('document_type', 'estimate')
            ->first();

        if (! $document instanceof EstimateDocument) {
            try {
                $document = $this->documents->createOrRefresh($repairOrder, $revision->presentedBy);
            } catch (\App\Ark\Operations\Documents\PdfGenerationBusy $exception) {
                throw $exception;
            } catch (Throwable) {
                return null;
            }
        }

        $path = sprintf(
            'estimate-documents/ro-%d/presented-revision-%d.pdf',
            $revision->repair_order_id,
            $revision->id,
        );

        $original = $document->getAttributes();
        $livingPath = is_string($document->pdf_path) ? $document->pdf_path : null;
        $livingBytes = $livingPath !== null && Storage::disk('local')->exists($livingPath)
            ? Storage::disk('local')->get($livingPath)
            : null;
        $carrier = $document->replicate();
        $carrier->id = $document->id;
        $carrier->exists = true;
        $carrier->snapshot_json = $snapshot;

        try {
            $rendered = $this->pdfSnapshot->renderPresentedSnapshot(
                $carrier,
                fn (): string => $this->renderer->renderEstimate($carrier),
            );
            $bytes = is_string($rendered) && Storage::disk('local')->exists($rendered)
                ? Storage::disk('local')->get($rendered)
                : $rendered;
            if (! is_string($bytes) || $bytes === '') {
                $this->restoreLivingDocument($document, $original, $livingPath, $livingBytes, is_string($rendered) ? $rendered : null);

                return null;
            }

            Storage::disk('local')->put($path, $bytes);
            $this->restoreLivingDocument($document, $original, $livingPath, $livingBytes, is_string($rendered) ? $rendered : null);
            $revision->forceFill(['pdf_path' => $path])->save();

            return $path;
        } catch (\App\Ark\Operations\Documents\PdfGenerationBusy $exception) {
            $this->restoreLivingDocument($document, $original, $livingPath, $livingBytes, null);

            throw $exception;
        } catch (Throwable) {
            $this->restoreLivingDocument($document, $original, $livingPath, $livingBytes, null);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $original
     */
    private function restoreLivingDocument(
        EstimateDocument $document,
        array $original,
        ?string $livingPath,
        ?string $livingBytes,
        ?string $renderedPath,
    ): void {
        $document->forceFill($original)->save();

        if ($livingPath !== null && is_string($livingBytes)) {
            Storage::disk('local')->put($livingPath, $livingBytes);

            return;
        }

        if (is_string($renderedPath) && $renderedPath !== '' && Storage::disk('local')->exists($renderedPath)) {
            Storage::disk('local')->delete($renderedPath);
        }
    }
}
