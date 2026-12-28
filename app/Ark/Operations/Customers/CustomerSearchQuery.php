<?php

namespace App\Ark\Operations\Customers;

use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;

class CustomerSearchQuery
{
    /**
     * @return Collection<int, Customer>
     */
    public static function matching(string $query, int $limit = 12): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        return Customer::query()
            ->tap(fn (Builder $customers) => self::applyConstraints($customers, $query))
            ->tap(fn (Builder $customers) => self::withOperationalContext($customers))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit($limit)
            ->get();
    }

    public static function withOperationalContext(Builder $customers): void
    {
        $activeStatuses = RepairOrderStatus::operationalQueueValues();

        $customers->with([
            'vehicles' => fn ($vehicles) => $vehicles->latest()->limit(4),
            'repairOrders' => fn ($repairOrders) => $repairOrders
                ->with('vehicle')
                ->whereIn('status', $activeStatuses)
                ->latest()
                ->limit(3),
        ]);
    }

    public static function applyConstraints(Builder $customers, string $query): void
    {
        $query = trim($query);
        $like = '%'.$query.'%';
        $phoneDigits = PhoneNumber::digits($query);
        $nameTerms = self::nameSearchTerms($query);

            $customers->where(function (Builder $customers) use ($like, $phoneDigits, $nameTerms): void {
            $customers->where(function (Builder $nameScope) use ($like, $nameTerms): void {
                if (count($nameTerms) >= 2) {
                    foreach ($nameTerms as $term) {
                        $termLike = '%'.$term.'%';

                        $nameScope->where(function (Builder $termScope) use ($termLike): void {
                            $termScope
                                ->whereLike('first_name', $termLike)
                                ->orWhereLike('last_name', $termLike)
                                ->orWhereLike('business_name', $termLike);
                        });
                    }

                    $nameScope->orWhereLike(new Expression("CONCAT(first_name, ' ', last_name)"), $like)
                        ->orWhereLike(new Expression("CONCAT(last_name, ' ', first_name)"), $like)
                        ->orWhereLike('business_name', $like);
                } else {
                    $nameScope
                        ->whereLike('first_name', $like)
                        ->orWhereLike('last_name', $like)
                        ->orWhereLike('business_name', $like);
                }
            });

            $customers
                ->orWhereLike('email', $like)
                ->orWhereHas('vehicles', function (Builder $vehicles) use ($like): void {
                    $vehicles
                        ->whereLike('plate', $like)
                        ->orWhereLike('vin', $like);
                });

            if (strlen($phoneDigits) >= 3) {
                $customers->orWhereLike('phone', '%'.$phoneDigits.'%');
            }
        });
    }

    /**
     * @return list<string>
     */
    private static function nameSearchTerms(string $query): array
    {
        return collect(preg_split('/\s+/u', trim($query)) ?: [])
            ->map(fn (string $term): string => trim($term))
            ->filter(fn (string $term): bool => $term !== '' && mb_strlen($term) >= 2)
            ->values()
            ->all();
    }
}
