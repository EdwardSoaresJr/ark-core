<?php

namespace App\Ark\Operations\Vehicles;

use App\Ark\Operations\Customers\CustomerSearchQuery;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VehicleSearchQuery
{
    /**
     * @return Collection<int, Vehicle>
     */
    public static function matching(string $query, int $limit = 8): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        return Vehicle::query()
            ->tap(fn (Builder $vehicles) => self::applyConstraints($vehicles, $query))
            ->tap(fn (Builder $vehicles) => self::withOperationalContext($vehicles))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public static function withOperationalContext(Builder $vehicles): void
    {
        $activeStatuses = RepairOrderStatus::operationalQueueValues();

        $vehicles->with([
            'customer',
            'repairOrders' => fn ($repairOrders) => $repairOrders
                ->whereIn('status', $activeStatuses)
                ->latest()
                ->limit(1),
        ])->withCount('repairOrders');
    }

    public static function applyConstraints(Builder $vehicles, string $query): void
    {
        $query = trim($query);

        if ($query === '') {
            return;
        }

        $like = '%'.$query.'%';
        $normalizedVin = strtoupper(preg_replace('/\s+/', '', $query));

        $vehicles->where(function (Builder $vehicles) use ($like, $query, $normalizedVin): void {
            DatabaseDialect::whereFoldedLike($vehicles, 'plate', $like);
            DatabaseDialect::orWhereFoldedLike($vehicles, 'vin', $like);
            DatabaseDialect::orWhereFoldedLike($vehicles, 'nickname', $like);
            DatabaseDialect::orWhereFoldedLike($vehicles, 'make', $like);
            DatabaseDialect::orWhereFoldedLike($vehicles, 'model', $like);
            DatabaseDialect::orWhereFoldedLike($vehicles, 'trim', $like);

            if (strlen($normalizedVin) >= 4) {
                $vehicles->orWhereLike('normalized_vin', '%'.$normalizedVin.'%');
            }

            if (preg_match('/^\d{4}$/', $query) === 1) {
                $vehicles->orWhere('year', (int) $query);
            }

            $vehicles->orWhereHas('customer', function (Builder $customer) use ($query): void {
                CustomerSearchQuery::applyConstraints($customer, $query);
            });
        });
    }
}
