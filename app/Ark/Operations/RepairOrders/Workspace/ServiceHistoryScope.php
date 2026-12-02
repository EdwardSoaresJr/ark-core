<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\Recommendations\Recommendation;
use App\Ark\Operations\Recommendations\RecommendationLifecycle;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One definition of "history" for the repair-order service-history header and its overlay, so the counts in
 * the header and the rows in the overlay always agree.
 *
 * Scope "vehicle" is this repair order's vehicle. Scope "customer" is every vehicle on the customer account
 * (fleet view). The current repair order is always excluded from "previous" history.
 */
final class ServiceHistoryScope
{
    public const VEHICLE = 'vehicle';

    public const CUSTOMER = 'customer';

    /** @var list<int>|null */
    private ?array $vehicleIds = null;

    public function __construct(
        public readonly RepairOrder $repairOrder,
        public readonly string $scope = self::VEHICLE,
    ) {}

    public static function make(RepairOrder $repairOrder, ?string $scope): self
    {
        return new self($repairOrder, $scope === self::CUSTOMER ? self::CUSTOMER : self::VEHICLE);
    }

    public function isCustomerScope(): bool
    {
        return $this->scope === self::CUSTOMER;
    }

    /** @return list<int> */
    public function vehicleIds(): array
    {
        if ($this->vehicleIds !== null) {
            return $this->vehicleIds;
        }

        if (! $this->isCustomerScope()) {
            return $this->vehicleIds = $this->repairOrder->vehicle_id ? [(int) $this->repairOrder->vehicle_id] : [];
        }

        return $this->vehicleIds = Vehicle::query()
            ->where('customer_id', $this->repairOrder->customer_id)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /** @return Builder<RepairOrder> */
    public function repairOrders(): Builder
    {
        return RepairOrder::query()
            ->where('id', '!=', $this->repairOrder->id)
            ->when(
                $this->isCustomerScope(),
                fn (Builder $query) => $query->where('customer_id', $this->repairOrder->customer_id),
                fn (Builder $query) => $query->where('vehicle_id', $this->repairOrder->vehicle_id ?: 0),
            );
    }

    /** @return Builder<Inspection> */
    public function inspections(): Builder
    {
        return Inspection::query()->whereIn(
            'repair_order_id',
            $this->repairOrders()->select('repair_orders.id'),
        );
    }

    /**
     * Prior visits that carried a warranty company or a warranty participant.
     *
     * @return Builder<RepairOrder>
     */
    public function warrantyRepairOrders(): Builder
    {
        return $this->repairOrders()->where(function (Builder $query): void {
            $query->whereNotNull('warranty_organization_id')
                ->orWhereHas('participants', fn (Builder $participants) => $participants->where('role', 'warranty'));
        });
    }

    /**
     * Active scoped notes for the vehicle(s). Customer scope also includes notes written on the customer account.
     *
     * @return Builder<ScopedNote>
     */
    public function notes(): Builder
    {
        $vehicleIds = $this->vehicleIds();

        return ScopedNote::query()
            ->active()
            ->where(function (Builder $query) use ($vehicleIds): void {
                $query->where(function (Builder $vehicle) use ($vehicleIds): void {
                    $vehicle->where('scope_type', ScopedNoteScope::Vehicle->value)
                        ->whereIn('scope_id', $vehicleIds === [] ? [0] : $vehicleIds);
                });

                if ($this->isCustomerScope()) {
                    $query->orWhere(function (Builder $customer): void {
                        $customer->where('scope_type', ScopedNoteScope::Customer->value)
                            ->where('scope_id', $this->repairOrder->customer_id);
                    });
                }
            });
    }

    /**
     * Open recommendations plus deferred concerns not already covered by a recommendation, with the
     * add-to-estimate state for this repair order. Same-vehicle rows only are addable: the existing actions
     * refuse other vehicles, and this mirrors that rule so the button never offers a doomed action.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function deferredItems(bool $canAdd = true): Collection
    {
        $vehicleIds = $this->vehicleIds();

        if ($vehicleIds === []) {
            return collect();
        }

        $current = $this->repairOrder;
        $current->loadMissing('concerns.lines');
        $onEstimate = $current->concerns
            ->map(fn (RepairOrderConcern $concern): string => $this->concernFingerprint($concern->summary, $concern->recommendation))
            ->flip();

        $recommendations = Recommendation::query()
            ->with(['estimateLinks', 'events', 'originatingConcern.lines', 'originatingRepairOrder', 'vehicle'])
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('lifecycle', RecommendationLifecycle::Open)
            ->orderByDesc('safety_related')
            ->orderByDesc('id')
            ->get();

        $items = collect();
        $coveredConcernIds = [];

        foreach ($recommendations as $recommendation) {
            if ($recommendation->originating_repair_order_concern_id) {
                $coveredConcernIds[(int) $recommendation->originating_repair_order_concern_id] = true;
            }

            $linked = $recommendation->isOnRepairOrder($current);
            $sameVehicle = (int) $recommendation->vehicle_id === (int) $current->vehicle_id
                && (int) $recommendation->customer_id === (int) $current->customer_id;
            $amount = (int) ($recommendation->latestEstimatedAmountCents()
                ?? $recommendation->originatingConcern?->lines?->sum('total_cents')
                ?? 0);

            $currentAmount = $linked
                ? $this->currentAmountCents($recommendation->estimateLinkForRepairOrder($current)?->concern)
                : null;

            if ($linked) {
                // Once added, the newest recorded amount is the new price. The historical price is the original work's.
                $original = (int) ($recommendation->originatingConcern?->lines?->sum(fn (RepairOrderLine $line): int => (int) ($line->total_cents ?: $line->subtotal_cents)) ?? 0);
                $amount = $original > 0 ? $original : $amount;
            }

            $items->push([
                'key' => 'rec-'.$recommendation->id,
                'kind' => 'recommendation',
                'title' => $recommendation->title,
                'detail' => $this->visitDetail($recommendation->originatingRepairOrder),
                'safety' => (bool) $recommendation->safety_related,
                'amount_cents' => $amount,
                'current_amount_cents' => $currentAmount,
                'price_differs' => $currentAmount !== null && $amount > 0 && $currentAmount !== $amount,
                'vehicle_id' => (int) $recommendation->vehicle_id,
                'vehicle_label' => $recommendation->vehicle?->display_name,
                'on_estimate' => $linked,
                'addable' => $canAdd && $sameVehicle && ! $linked,
                'add_url' => $canAdd && $sameVehicle && ! $linked
                    ? route('operations.repair-orders.recommendations.add-to-estimate', [$current, $recommendation])
                    : null,
            ]);
        }

        $concerns = RepairOrderConcern::query()
            ->with(['repairOrder.vehicle', 'lines'])
            ->where('disposition', RepairOrderConcernDisposition::Deferred)
            ->whereHas('repairOrder', fn (Builder $repairOrders) => $repairOrders
                ->whereIn('vehicle_id', $vehicleIds)
                ->where('id', '!=', $current->id))
            ->orderByDesc('id')
            ->get();

        foreach ($concerns as $concern) {
            if (isset($coveredConcernIds[(int) $concern->id])) {
                continue;
            }

            $source = $concern->repairOrder;
            $sameVehicle = (int) $source->vehicle_id === (int) $current->vehicle_id
                && (int) $source->customer_id === (int) $current->customer_id;
            $linked = $onEstimate->has($this->concernFingerprint($concern->summary, $concern->recommendation));
            $amount = (int) $concern->lines->sum(fn (RepairOrderLine $line): int => (int) ($line->total_cents ?: $line->subtotal_cents));
            $currentAmount = $linked
                ? $this->currentAmountCents($current->concerns->first(
                    fn (RepairOrderConcern $onCurrent): bool => $this->concernFingerprint($onCurrent->summary, $onCurrent->recommendation)
                        === $this->concernFingerprint($concern->summary, $concern->recommendation),
                ))
                : null;

            $items->push([
                'key' => 'concern-'.$concern->id,
                'kind' => 'deferred_concern',
                'title' => $concern->summary !== '' ? $concern->summary : 'Deferred work',
                'detail' => $this->visitDetail($source),
                'safety' => false,
                'amount_cents' => $amount,
                'current_amount_cents' => $currentAmount,
                'price_differs' => $currentAmount !== null && $amount > 0 && $currentAmount !== $amount,
                'vehicle_id' => (int) $source->vehicle_id,
                'vehicle_label' => $source->vehicle?->display_name,
                'on_estimate' => $linked,
                'addable' => $canAdd && $sameVehicle && ! $linked,
                'add_url' => $canAdd && $sameVehicle && ! $linked
                    ? route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $concern])
                    : null,
            ]);
        }

        return $items->values();
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $vehicleIds = $this->vehicleIds();
        $noteQuery = $this->notes();

        return [
            'repairs' => $this->repairOrders()->count(),
            // Items already on this estimate are not "still open" for the header count.
            // Use the cheap counter — never deferredItems() — so every RO show does not load recommendations.
            'deferred' => $this->deferredOpenCount(),
            'notes' => (clone $noteQuery)->count(),
            'pinned_notes' => (clone $noteQuery)->where('pinned', true)->whereNull('resolved_at')->count(),
            'inspections' => $this->inspections()->count(),
            'warranty' => $vehicleIds === [] && ! $this->isCustomerScope() ? 0 : $this->warrantyRepairOrders()->count(),
        ];
    }

    /**
     * How many deferred items are still open for the header badge, matching deferredItems()'s on_estimate filter
     * without loading recommendation graphs or concern lines.
     */
    public function deferredOpenCount(): int
    {
        $vehicleIds = $this->vehicleIds();

        if ($vehicleIds === []) {
            return 0;
        }

        $current = $this->repairOrder;
        $current->loadMissing('concerns');
        $onEstimate = $current->concerns
            ->map(fn (RepairOrderConcern $concern): string => $this->concernFingerprint($concern->summary, $concern->recommendation))
            ->flip();

        $recommendations = Recommendation::query()
            ->with('estimateLinks')
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('lifecycle', RecommendationLifecycle::Open)
            ->get(['id', 'originating_repair_order_concern_id']);

        $coveredConcernIds = [];
        $open = 0;

        foreach ($recommendations as $recommendation) {
            if ($recommendation->originating_repair_order_concern_id) {
                $coveredConcernIds[(int) $recommendation->originating_repair_order_concern_id] = true;
            }

            if (! $recommendation->isOnRepairOrder($current)) {
                $open++;
            }
        }

        // Light rows only (no lines/events) so the header badge matches deferredItems() without RO-show cost.
        $concerns = RepairOrderConcern::query()
            ->where('disposition', RepairOrderConcernDisposition::Deferred)
            ->whereHas(
                'repairOrder',
                fn (Builder $repairOrders) => $repairOrders
                    ->whereIn('vehicle_id', $vehicleIds)
                    ->where('id', '!=', $current->id),
            )
            ->get(['id', 'summary', 'recommendation']);

        foreach ($concerns as $concern) {
            if (isset($coveredConcernIds[(int) $concern->id])) {
                continue;
            }

            if ($onEstimate->has($this->concernFingerprint($concern->summary, $concern->recommendation))) {
                continue;
            }

            $open++;
        }

        return $open;
    }

    /** What the work costs on this estimate now, after the estimate recalculated it. Null when it is not on the estimate. */
    private function currentAmountCents(?RepairOrderConcern $concern): ?int
    {
        if ($concern === null) {
            return null;
        }

        $concern->loadMissing('lines');

        return (int) $concern->lines->sum(fn (RepairOrderLine $line): int => (int) ($line->total_cents ?: $line->subtotal_cents));
    }

    private function concernFingerprint(?string $summary, ?string $recommendation): string
    {
        return trim((string) $summary)."\u{1F}".trim((string) $recommendation);
    }

    private function visitDetail(?RepairOrder $repairOrder): string
    {
        if ($repairOrder === null) {
            return '';
        }

        return implode(' · ', array_values(array_filter([
            $repairOrder->repair_order_id ? 'RO '.$repairOrder->repair_order_id : null,
            $repairOrder->opened_at?->timezone(config('app.timezone'))->format('M j, Y'),
        ])));
    }
}
