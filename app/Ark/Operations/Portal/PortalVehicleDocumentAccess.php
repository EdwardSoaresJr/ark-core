<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\Vehicles\Vehicle;

final class PortalVehicleDocumentAccess
{
    public function __construct(
        private readonly EstimateDocumentService $documents,
        private readonly CustomerEstimatePresentation $presentation,
    ) {}

    public function resolve(Vehicle $vehicle, Customer $customer, EstimateDocument $document): EstimateDocument
    {
        abort_unless($vehicle->customer_id === $customer->id, 404);

        $document->loadMissing('repairOrder');

        abort_unless($document->repairOrder !== null, 404);
        abort_unless($document->repairOrder->vehicle_id === $vehicle->id, 404);
        abort_unless($document->repairOrder->customer_id === $customer->id, 404);
        abort_unless($document->generated_at !== null, 404);
        if ($document->isInvoice()) {
            abort_unless($this->documents->hasViewablePdf($document), 404);

            return $document;
        }

        abort_unless($this->presentation->customerMayReceiveEstimatePdf($document->repairOrder), 404);
        $revision = $this->presentation->currentRevision($document->repairOrder);
        abort_unless($revision !== null && filled($revision->pdf_path), 404);
        $document->pdf_path = $revision->pdf_path;

        return $document;
    }
}
