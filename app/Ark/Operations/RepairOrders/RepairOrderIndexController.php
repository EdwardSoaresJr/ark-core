<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Operations\Today\TodayPipelineInventoryQuery;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Workboard\WorkboardAttentionInventoryQuery;
use App\Ark\Operations\Workboard\WorkboardInventoryContext;
use App\Ark\Operations\Workboard\WorkboardSwimlaneCatalog;
use App\Ark\Runtime\Preferences\CollectionLayoutModule;
use App\Ark\Runtime\Preferences\CollectionLayoutPreference;
use App\Ark\Runtime\Preferences\UiPreferenceScope;
use App\Ark\Ui\Collection\CollectionSortState;
use App\Support\Database\DatabaseDialect;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class RepairOrderIndexController
{
    public function __invoke(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = RepairOrderStatus::tryFrom((string) $request->query('status', ''));
        $dispositionFilter = RepairOrderConcernDisposition::tryFrom((string) $request->query('disposition', ''));
        $openQueueFilter = $request->query('open') === '1';
        $pickupFilter = (string) $request->query('pickup', '');
        $laneFilter = (string) $request->query('lane', '');
        $attentionFilter = (string) $request->query('attention', '');
        $pipelineFilter = (string) $request->query('pipeline', '');
        $unassignedFilter = $request->query('unassigned') === '1';
        $createdFrom = $request->date('created_from');
        $createdTo = $request->date('created_to');
        $collectedFrom = $request->date('collected_from');
        $collectedTo = $request->date('collected_to');
        $layoutPreference = CollectionLayoutPreference::resolve($request, CollectionLayoutModule::RepairOrders);

        $sort = CollectionSortState::fromRequest(
            $request,
            allowed: ['ro', 'customer', 'vehicle', 'status', 'opened', 'updated'],
            defaultKey: 'updated',
            defaultDirs: [
                'ro' => 'desc',
                'customer' => 'asc',
                'vehicle' => 'asc',
                'status' => 'asc',
                'opened' => 'desc',
                'updated' => 'desc',
            ],
            columnMap: [
                'ro' => static fn (Builder $repairOrders, string $dir): Builder => $repairOrders->orderBy('repair_order_id', $dir),
                'customer' => static function (Builder $repairOrders, string $dir): void {
                    $repairOrders->orderBy(
                        Customer::query()
                            ->select('last_name')
                            ->whereColumn('customers.id', 'repair_orders.customer_id')
                            ->limit(1),
                        $dir,
                    )->orderBy(
                        Customer::query()
                            ->select('first_name')
                            ->whereColumn('customers.id', 'repair_orders.customer_id')
                            ->limit(1),
                        $dir,
                    );
                },
                'vehicle' => static function (Builder $repairOrders, string $dir): void {
                    $repairOrders->orderBy(
                        Vehicle::query()
                            ->select('year')
                            ->whereColumn('vehicles.id', 'repair_orders.vehicle_id')
                            ->limit(1),
                        $dir,
                    )->orderBy(
                        Vehicle::query()
                            ->select('make')
                            ->whereColumn('vehicles.id', 'repair_orders.vehicle_id')
                            ->limit(1),
                        $dir,
                    )->orderBy(
                        Vehicle::query()
                            ->select('model')
                            ->whereColumn('vehicles.id', 'repair_orders.vehicle_id')
                            ->limit(1),
                        $dir,
                    );
                },
                'status' => static fn (Builder $repairOrders, string $dir): Builder => $repairOrders->orderBy('status', $dir),
                'opened' => static fn (Builder $repairOrders, string $dir): Builder => $repairOrders->orderBy('created_at', $dir),
                'updated' => static function (Builder $repairOrders, string $dir): void {
                    $repairOrders->orderBy('updated_at', $dir)->orderBy('id', $dir);
                },
            ],
        );

        $repairOrders = RepairOrder::query()
            ->with(['customer', 'vehicle'])
            ->when($search !== '', function (Builder $repairOrders) use ($search): void {
                $like = '%'.$search.'%';
                $repairOrderNumber = ltrim($search, '#');

                $repairOrders->where(function (Builder $repairOrders) use ($like, $repairOrderNumber): void {
                    if (ctype_digit($repairOrderNumber)) {
                        $repairOrders->orWhere('repair_order_id', (int) $repairOrderNumber);
                    }

                    DatabaseDialect::orWhereFoldedLike($repairOrders, 'concern_summary', $like);
                    $repairOrders
                        ->orWhereHas('customer', function (Builder $customers) use ($like): void {
                            DatabaseDialect::whereFoldedLike($customers, 'first_name', $like);
                            DatabaseDialect::orWhereFoldedLike($customers, 'last_name', $like);
                            DatabaseDialect::orWhereFoldedLike($customers, 'phone', $like);
                            DatabaseDialect::orWhereFoldedLike($customers, 'email', $like);
                        })
                        ->orWhereHas('vehicle', function (Builder $vehicles) use ($like): void {
                            DatabaseDialect::whereFoldedLike($vehicles, 'vin', $like);
                            DatabaseDialect::orWhereFoldedLike($vehicles, 'normalized_vin', $like);
                            DatabaseDialect::orWhereFoldedLike($vehicles, 'plate', $like);
                            DatabaseDialect::orWhereFoldedLike($vehicles, 'year', $like);
                            DatabaseDialect::orWhereFoldedLike($vehicles, 'make', $like);
                            DatabaseDialect::orWhereFoldedLike($vehicles, 'model', $like);
                            DatabaseDialect::orWhereFoldedLike($vehicles, 'trim', $like);
                        });
                });
            })
            ->when($status, fn (Builder $repairOrders): Builder => $repairOrders->where('status', $status->value))
            ->when($openQueueFilter, fn (Builder $repairOrders): Builder => $repairOrders->whereIn(
                'status',
                RepairOrderStatus::operationalQueueValues(),
            ))
            ->when(
                $dispositionFilter !== null,
                fn (Builder $repairOrders): Builder => $repairOrders->whereHas(
                    'concerns',
                    fn (Builder $concerns): Builder => $concerns->where('disposition', $dispositionFilter->value),
                ),
            )
            ->when($pickupFilter === 'stale', function (Builder $repairOrders): Builder {
                return $repairOrders
                    ->whereIn('status', [
                        RepairOrderStatus::Completed->value,
                        RepairOrderStatus::Invoiced->value,
                        RepairOrderStatus::ReadyPickup->value,
                    ])
                    ->where('updated_at', '<', now()->subDays(WorkboardSwimlaneCatalog::PICKUP_RECENT_DAYS));
            })
            ->when($pickupFilter === 'all', fn (Builder $repairOrders): Builder => $repairOrders->whereIn('status', [
                RepairOrderStatus::Completed->value,
                RepairOrderStatus::Invoiced->value,
                RepairOrderStatus::ReadyPickup->value,
            ]))
            ->when($unassignedFilter, fn (Builder $repairOrders): Builder => $repairOrders
                ->whereIn('status', WorkboardSwimlaneCatalog::shopFloorSlugs())
                ->whereNull('assigned_technician_id'))
            ->when($laneFilter === 'shop_floor', fn (Builder $repairOrders): Builder => $repairOrders
                ->whereIn('status', WorkboardSwimlaneCatalog::shopFloorSlugs()))
            ->when(
                WorkboardAttentionInventoryQuery::label($attentionFilter) !== null,
                fn (Builder $repairOrders): Builder => WorkboardAttentionInventoryQuery::apply($repairOrders, $attentionFilter),
            )
            ->when(
                TodayPipelineInventoryQuery::label($pipelineFilter) !== null,
                fn (Builder $repairOrders): Builder => TodayPipelineInventoryQuery::apply(
                    $repairOrders,
                    $pipelineFilter,
                    $collectedFrom?->startOfDay(),
                    $collectedTo?->endOfDay(),
                ),
            )
            ->when($createdFrom, fn (Builder $repairOrders): Builder => $repairOrders->whereDate('created_at', '>=', $createdFrom))
            ->when($createdTo, fn (Builder $repairOrders): Builder => $repairOrders->whereDate('created_at', '<=', $createdTo))
            ->tap(fn (Builder $repairOrders) => $sort->apply($repairOrders))
            ->paginate(24)
            ->withQueryString();

        $indexMoney = app(RepairOrderIndexMoney::class)->forPage($repairOrders->getCollection());

        $filterQuery = array_filter([
            'q' => $search !== '' ? $search : null,
            'status' => $status?->value,
            'disposition' => $dispositionFilter?->value,
            'open' => $openQueueFilter ? '1' : null,
            'pickup' => $pickupFilter !== '' ? $pickupFilter : null,
            'lane' => $laneFilter !== '' ? $laneFilter : null,
            'attention' => WorkboardAttentionInventoryQuery::label($attentionFilter) !== null ? $attentionFilter : null,
            'pipeline' => TodayPipelineInventoryQuery::label($pipelineFilter) !== null ? $pipelineFilter : null,
            'unassigned' => $unassignedFilter ? '1' : null,
            'created_from' => $createdFrom?->toDateString(),
            'created_to' => $createdTo?->toDateString(),
            'collected_from' => $collectedFrom?->toDateString(),
            'collected_to' => $collectedTo?->toDateString(),
        ], static fn ($value) => $value !== null && $value !== '');

        return view('operations.repair-orders.index', [
            'createdFrom' => $createdFrom?->toDateString(),
            'createdTo' => $createdTo?->toDateString(),
            'query' => $search,
            'pickupFilter' => $pickupFilter !== '' ? $pickupFilter : null,
            'laneFilter' => $laneFilter !== '' ? $laneFilter : null,
            'attentionFilter' => WorkboardAttentionInventoryQuery::label($attentionFilter) !== null ? $attentionFilter : null,
            'pipelineFilter' => TodayPipelineInventoryQuery::label($pipelineFilter) !== null ? $pipelineFilter : null,
            'pipelineFilterLabel' => TodayPipelineInventoryQuery::label($pipelineFilter),
            'unassignedFilter' => $unassignedFilter,
            'workboardReturnUrl' => WorkboardInventoryContext::returnUrl(
                $pickupFilter !== '' ? $pickupFilter : null,
                $laneFilter !== '' ? $laneFilter : null,
                WorkboardAttentionInventoryQuery::label($attentionFilter) !== null ? $attentionFilter : null,
                $unassignedFilter,
            ),
            'repairOrders' => $repairOrders,
            'indexMoney' => $indexMoney,
            'selectedStatus' => $status?->value,
            'dispositionFilter' => $dispositionFilter?->value,
            'openQueueFilter' => $openQueueFilter,
            'statusFilterOptions' => app(RepairOrderStatusCatalog::class)->filterOptions(),
            'collectionSort' => $sort,
            'collectionFilterQuery' => $filterQuery,
            'collectionLayoutMode' => $layoutPreference['mode'],
            'collectionLayoutExplicit' => $layoutPreference['explicit'],
            'collectionLayoutModule' => CollectionLayoutModule::RepairOrders,
            'uiPreferenceScope' => $layoutPreference['scope'] ?? UiPreferenceScope::forRequest($request),
        ]);
    }
}
