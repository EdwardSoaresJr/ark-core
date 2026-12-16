<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Documents\DocumentPdfHttpResponse;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PortalEstimatePdfController
{
    public function __construct(
        private readonly ResolveEstimateAccessTokenAction $resolve,
        private readonly EstimateDocumentService $documents,
        private readonly BillableWorkReadiness $billableWorkReadiness,
        private readonly CustomerEstimatePresentation $presentation,
    ) {}

    public function view(string $token): Response
    {
        $document = $this->documentForToken($token);

        return DocumentPdfHttpResponse::inline(
            Storage::disk('local')->get($document->pdf_path),
            $this->filename($document->repairOrder),
        );
    }

    public function download(string $token): Response
    {
        $document = $this->documentForToken($token);

        return DocumentPdfHttpResponse::attachment(
            Storage::disk('local')->get($document->pdf_path),
            $this->filename($document->repairOrder),
        );
    }

    private function documentForToken(string $token)
    {
        $accessToken = $this->resolve->execute($token, touchViewed: false);

        abort_unless($accessToken !== null, 404);

        $repairOrder = $accessToken->repairOrder()->firstOrFail();

        if (! $this->presentation->customerMayReceiveEstimatePdf($repairOrder)) {
            throw new NotFoundHttpException('Estimate PDF is not available yet.');
        }

        // Do not regenerate or serve a live estimate PDF while billable work is incomplete.
        try {
            $this->billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($repairOrder);
        } catch (ValidationException) {
            throw new NotFoundHttpException('This estimate is being updated by the shop. Please contact the shop if you need help.');
        }

        $revision = $this->presentation->currentRevision($repairOrder);
        if ($revision !== null && filled($revision->pdf_path) && Storage::disk('local')->exists($revision->pdf_path)) {
            return (object) [
                'pdf_path' => $revision->pdf_path,
                'repairOrder' => $repairOrder,
            ];
        }

        throw new NotFoundHttpException('Estimate PDF is not available yet.');
    }

    private function filename(RepairOrder $repairOrder): string
    {
        return sprintf('estimate-ro-%d.pdf', $repairOrder->repair_order_id);
    }
}
