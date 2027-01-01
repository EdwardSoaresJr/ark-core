<?php

namespace App\Ark\Operations\Vehicles;

use App\Ark\Operations\Documents\DocumentProjection;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Inspections\InspectionReportProjection;
use App\Ark\Operations\Recommendations\VehicleRecommendationsProjection;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class VehicleShowController
{
    public function __invoke(
        Request $request,
        Vehicle $vehicle,
        EstimateTotalsCalculator $totals,
        InspectionReportProjection $inspections,
        DocumentProjection $documents,
    ): View {
        $vehicle->loadMissing('customer');

        $activeStatuses = RepairOrderStatus::operationalQueueValues();

        // Active work is queried independently so open ROs never vanish behind a history limit.
        $activeRepairOrders = RepairOrder::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereIn('status', $activeStatuses)
            ->with(['customer', 'vehicle', 'lines.concern', 'concerns.lines', 'inspection'])
            ->latest()
            ->get();

        $activeIds = $activeRepairOrders->pluck('id')->all();

        $recentRepairOrders = RepairOrder::query()
            ->where('vehicle_id', $vehicle->id)
            ->when($activeIds !== [], fn ($query) => $query->whereNotIn('id', $activeIds))
            ->with(['customer', 'vehicle', 'lines.concern'])
            ->latest()
            ->limit(8)
            ->get();

        $serviceHistory = RepairOrder::query()
            ->where('vehicle_id', $vehicle->id)
            ->when($activeIds !== [], fn ($query) => $query->whereNotIn('id', $activeIds))
            ->with(['customer', 'vehicle', 'lines.concern', 'inspection'])
            ->latest()
            ->limit(50)
            ->get();

        $latestMileage = RepairOrder::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereNotNull('mileage_in')
            ->where('mileage_in', '>', 0)
            ->latest()
            ->value('mileage_in');

        if ($latestMileage === null) {
            $latestMileage = $vehicle->legacyOdometerReading();
        }

        $recommendations = VehicleRecommendationsProjection::forVehicle(
            $vehicle,
            $latestMileage !== null ? (int) $latestMileage : null,
        );

        $deferredConcerns = $this->deferredConcerns($activeRepairOrders, $serviceHistory);

        $inspectionRepairOrders = RepairOrder::query()
            ->where('vehicle_id', $vehicle->id)
            ->whereHas('inspection')
            ->with(['inspection.template', 'inspection.recordedBy', 'inspection.items.measurements', 'inspection.items.photos', 'customer', 'vehicle'])
            ->latest()
            ->limit(20)
            ->get();

        $latestInspectionRepairOrder = $inspectionRepairOrders->first();
        $latestInspection = $latestInspectionRepairOrder instanceof RepairOrder
            ? $inspections->for($latestInspectionRepairOrder)
            : null;

        $activeTotals = $activeRepairOrders->mapWithKeys(
            fn (RepairOrder $repairOrder): array => [
                $repairOrder->id => $totals->approvedTotalsForRead($repairOrder)->totalCents(),
            ],
        );

        $vehicleDocuments = collect();
        if ($vehicle->customer !== null) {
            $repairOrderIds = RepairOrder::query()
                ->where('vehicle_id', $vehicle->id)
                ->pluck('id');

            $vehicleDocuments = $documents->forCustomer($vehicle->customer)
                ->filter(fn (array $document): bool => in_array((int) ($document['repair_order_id'] ?? 0), $repairOrderIds->all(), true))
                ->values();
        }

        $initialTab = (string) $request->query('tab', 'overview');
        if (! in_array($initialTab, ['overview', 'history', 'inspections', 'recommendations', 'documents'], true)) {
            $initialTab = 'overview';
        }

        return view('operations.vehicles.show', [
            'vehicle' => $vehicle,
            'customer' => $vehicle->customer,
            'activeRepairOrders' => $activeRepairOrders,
            'recentRepairOrders' => $recentRepairOrders,
            'serviceHistory' => $serviceHistory,
            'latestMileage' => $latestMileage !== null ? (int) $latestMileage : null,
            'recommendations' => $recommendations,
            'deferredConcerns' => $deferredConcerns,
            'inspectionRepairOrders' => $inspectionRepairOrders,
            'latestInspection' => $latestInspection,
            'latestInspectionRepairOrder' => $latestInspectionRepairOrder,
            'activeTotals' => $activeTotals,
            'vehicleDocuments' => $vehicleDocuments,
            'initialTab' => $initialTab,
        ]);
    }

    /**
     * @param  Collection<int, RepairOrder>  $activeRepairOrders
     * @param  Collection<int, RepairOrder>  $serviceHistory
     * @return Collection<int, array{repair_order: RepairOrder, title: string, disposition_label: string, amount_cents: int}>
     */
    private function deferredConcerns(Collection $activeRepairOrders, Collection $serviceHistory): Collection
    {
        return $activeRepairOrders
            ->concat($serviceHistory)
            ->unique('id')
            ->flatMap(function (RepairOrder $repairOrder): Collection {
                $repairOrder->loadMissing(['concerns.lines']);

                return $repairOrder->concerns
                    ->filter(fn ($concern): bool => in_array(
                        $concern->disposition,
                        [
                            RepairOrderConcernDisposition::Recommended,
                            RepairOrderConcernDisposition::Deferred,
                        ],
                        true,
                    ))
                    ->map(fn ($concern): array => [
                        'repair_order' => $repairOrder,
                        'title' => (string) ($concern->summary ?: 'Deferred work'),
                        'disposition_label' => $concern->disposition->label(),
                        'amount_cents' => (int) $concern->lines->sum('subtotal_cents'),
                    ]);
            })
            ->take(12)
            ->values();
    }
}
