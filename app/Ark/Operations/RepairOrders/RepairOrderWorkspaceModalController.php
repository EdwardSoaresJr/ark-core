<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\DocumentProjection;
use App\Ark\Operations\Evidence\EvidenceProjection;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Maintenance\MaintenanceService;
use App\Ark\Operations\Maintenance\MaintenanceServiceKind;
use App\Ark\Operations\Maintenance\MaintenanceServiceStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Staff\SoloShopOperations;
use App\Ark\Operations\WorkAuthorization\WorkAuthorization;
use App\Ark\Operations\WorkAuthorization\WorkAuthorizationPackageType;
use App\Ark\Operations\WorkAuthorization\WorkAuthorizationStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Closed repair-order authoring panels, loaded when the workspace modal opens.
 *
 * The repair order page keeps the same forms, permissions, and financial
 * controls. This response is the modal body only.
 */
class RepairOrderWorkspaceModalController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        EstimateTotalsCalculator $calculator,
        RepairOrderConcurrency $concurrency,
        SoloShopOperations $soloShop,
        EvidenceProjection $evidenceProjection,
        DocumentProjection $documentProjection,
    ): View {
        if (RepairOrderProductionLandingGate::applies($request->user())) {
            abort(404);
        }

        $repairOrder->load([
            'customer',
            'vehicle',
            'concerns.workGroups.lines.dealerQuoteLine.quote',
            'concerns.workGroups.ownerUser',
            'concerns.lines.dealerQuoteLine.quote',
            'lines.dealerQuoteLine.quote',
        ]);

        $settings = ShopSettings::current();
        $engineOilServices = MaintenanceService::query()
            ->with(['packageLine', 'currentEvent', 'concern'])
            ->where('repair_order_id', $repairOrder->id)
            ->where('kind', MaintenanceServiceKind::EngineOil->value)
            ->where('status', '!=', MaintenanceServiceStatus::Cancelled->value)
            ->orderBy('id')
            ->get()
            ->filter(fn (MaintenanceService $service): bool => $service->isLinkedAlive() || $service->hasConfirmedEvent())
            ->values();

        $testingAuthorizations = WorkAuthorization::query()
            ->with(['concern', 'workGroup', 'packageLine'])
            ->where('repair_order_id', $repairOrder->id)
            ->where('package_type', WorkAuthorizationPackageType::Testing->value)
            ->where('status', '!=', WorkAuthorizationStatus::Cancelled->value)
            ->orderBy('id')
            ->get()
            ->filter(fn (WorkAuthorization $authorization): bool => $authorization->isLinkedAlive()
                || $authorization->status === WorkAuthorizationStatus::Completed)
            ->values();

        return view('operations.repair-orders.workspace-modal', [
            'repairOrder' => $repairOrder,
            'isTerminal' => $repairOrder->isTerminal(),
            'estimateVersion' => $concurrency->openedVersion($repairOrder),
            'editingLineId' => $request->integer('editing_line') ?: null,
            'engineOilServices' => $engineOilServices,
            'testingAuthorizations' => $testingAuthorizations,
            'evidenceGallery' => $evidenceProjection->staffGallery($repairOrder),
            'customerDocuments' => $documentProjection->forRepairOrder($repairOrder),
            'attachableDocuments' => $documentProjection->attachableForRepairOrder($repairOrder),
            'totals' => $calculator->totalsFor($repairOrder),
            'partsMatrices' => $settings->partsMatrices(),
            'laborCategories' => $settings->activeLaborCategories(),
            'defaultLaborRate' => $settings->defaultLaborRate(),
            'defaultNotesPrivate' => (bool) $settings->default_notes_private,
            'partstechShopSettings' => $settings,
            'technicians' => $soloShop->assignableTechnicians(),
            'priorVisitMentions' => PriorVisitMentionProjection::for(
                $repairOrder->customer_id,
                $repairOrder,
                $repairOrder->vehicle_id,
            ),
            'workspaceModalFragment' => true,
        ]);
    }
}
