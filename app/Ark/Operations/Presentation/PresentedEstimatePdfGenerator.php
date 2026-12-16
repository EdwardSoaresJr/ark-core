<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\Documents\DocumentPdfPresenter;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Documents\HeadlessChromiumPdfRenderer;
use App\Ark\Operations\Documents\HtmlPdfBuilder;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class PresentedEstimatePdfGenerator
{
    public function __construct(
        private readonly DocumentPdfPresenter $presenter,
        private readonly EstimateDocumentService $documents,
        private readonly HtmlPdfBuilder $pdfs,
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

        try {
            $document = $this->documents->resolveForRepairOrder($repairOrder, $revision->presentedBy);
        } catch (Throwable) {
            $document = EstimateDocument::query()
                ->where('repair_order_id', $revision->repair_order_id)
                ->where('document_type', 'estimate')
                ->first();
        }

        if (! $document instanceof EstimateDocument) {
            return null;
        }

        $path = sprintf(
            'estimate-documents/ro-%d/presented-revision-%d.pdf',
            $revision->repair_order_id,
            $revision->id,
        );

        try {
            $html = view(HeadlessChromiumPdfRenderer::VIEW, [
                'document' => $document,
                'snapshot' => $this->presenter->prepareForCustomer($snapshot),
            ])->render();

            $bytes = $this->pdfs->toPdfBytes($html);
            if (! is_string($bytes) || $bytes === '') {
                return null;
            }

            Storage::disk('local')->put($path, $bytes);
            $revision->forceFill(['pdf_path' => $path])->save();

            return $path;
        } catch (Throwable) {
            return null;
        }
    }
}
