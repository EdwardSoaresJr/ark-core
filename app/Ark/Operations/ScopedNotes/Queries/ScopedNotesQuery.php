<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Queries;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteLink;
use App\Ark\Operations\ScopedNotes\ScopedNoteTargets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Staff-side reads. Nothing here is customer-facing; see ScopedNoteCustomerBoundary.
 */
final class ScopedNotesQuery
{
    public function __construct(private readonly ScopedNoteTargets $targets) {}

    /** @return Collection<int, ScopedNote> */
    public function forScope(ScopedNoteScope $scope, int $scopeId, bool $includeArchived = false): Collection
    {
        return $this->ordered($this->scopeQuery([$scope->value => [$scopeId]], $includeArchived))->with('createdBy:id,name')->get();
    }

    /** @return Collection<int, ScopedNote> */
    public function forVehicle(int $vehicleId): Collection
    {
        return $this->forScope(ScopedNoteScope::Vehicle, $vehicleId);
    }

    /** @return Collection<int, ScopedNote> */
    public function forCustomer(int $customerId): Collection
    {
        return $this->forScope(ScopedNoteScope::Customer, $customerId);
    }

    /** @return Collection<int, ScopedNote> */
    public function forOrganization(int $organizationId): Collection
    {
        return $this->forScope(ScopedNoteScope::Organization, $organizationId);
    }

    /** @return Collection<int, ScopedNote> */
    public function forPerson(int $personId): Collection
    {
        return $this->forScope(ScopedNoteScope::Person, $personId);
    }

    /**
     * Everything that bears on this repair order: its own notes, linked notes, and notes on its vehicle,
     * customer, and participants. Pinned notes first, then newest.
     *
     * @return Collection<int, ScopedNoteEntry>
     */
    public function forRepairOrder(RepairOrder $repairOrder, bool $pinnedOnly = false): Collection
    {
        $links = ScopedNoteLink::query()->where('repair_order_id', $repairOrder->id)->get()->keyBy('scoped_note_id');

        $query = ScopedNote::query()->active()
            ->where(function (Builder $scoped) use ($repairOrder, $links): void {
                $scoped->where(fn (Builder $q) => $q->where('scope_type', ScopedNoteScope::RepairOrder->value)->where('scope_id', $repairOrder->id));

                if ($repairOrder->vehicle_id) {
                    $scoped->orWhere(fn (Builder $q) => $q->where('scope_type', ScopedNoteScope::Vehicle->value)->where('scope_id', $repairOrder->vehicle_id));
                }
                if ($repairOrder->customer_id) {
                    $scoped->orWhere(fn (Builder $q) => $q->where('scope_type', ScopedNoteScope::Customer->value)->where('scope_id', $repairOrder->customer_id));
                }
                $organizationIds = $this->targets->organizationIds($repairOrder);
                if ($organizationIds !== []) {
                    $scoped->orWhere(fn (Builder $q) => $q->where('scope_type', ScopedNoteScope::Organization->value)->whereIn('scope_id', $organizationIds));
                }
                $personIds = $this->targets->personIds($repairOrder);
                if ($personIds !== []) {
                    $scoped->orWhere(fn (Builder $q) => $q->where('scope_type', ScopedNoteScope::Person->value)->whereIn('scope_id', $personIds));
                }
                if ($links->isNotEmpty()) {
                    $scoped->orWhereIn('id', $links->keys()->all());
                }
            });

        if ($pinnedOnly) {
            $query->pinned();
        }

        return $this->ordered($query)->with('createdBy:id,name')->get()
            ->map(function (ScopedNote $note) use ($repairOrder, $links): ScopedNoteEntry {
                $link = $links->get($note->id);
                $own = $note->scope_type === ScopedNoteScope::RepairOrder && (int) $note->scope_id === (int) $repairOrder->id;

                return new ScopedNoteEntry(
                    $note,
                    $own ? 'repair_order' : ($link !== null ? 'linked' : $note->scope_type->value),
                    $link?->snapshot_body,
                );
            })
            ->values();
    }

    /**
     * Pinned, unresolved, unarchived notes for the repair order. Shown as quiet chips, not warning banners.
     *
     * @return Collection<int, ScopedNoteEntry>
     */
    public function pinnedAlertsForRepairOrder(RepairOrder $repairOrder): Collection
    {
        return $this->forRepairOrder($repairOrder, pinnedOnly: true);
    }

    /**
     * Vehicle/customer/participant notes not yet shown on this repair order, offered for linking.
     *
     * @return Collection<int, ScopedNote>
     */
    public function linkableForRepairOrder(RepairOrder $repairOrder): Collection
    {
        return $this->forRepairOrder($repairOrder)
            ->reject(fn (ScopedNoteEntry $entry): bool => in_array($entry->origin, ['repair_order', 'linked'], true))
            ->map(fn (ScopedNoteEntry $entry): ScopedNote => $entry->note)
            ->values();
    }

    /**
     * @param  array<string, list<int>>  $scopes  scope_type => ids
     * @return Builder<ScopedNote>
     */
    private function scopeQuery(array $scopes, bool $includeArchived): Builder
    {
        $query = ScopedNote::query();

        if (! $includeArchived) {
            $query->active();
        }

        return $query->where(function (Builder $scoped) use ($scopes): void {
            foreach ($scopes as $type => $ids) {
                $scoped->orWhere(fn (Builder $q) => $q->where('scope_type', $type)->whereIn('scope_id', $ids));
            }
        });
    }

    /**
     * @param  Builder<ScopedNote>  $query
     * @return Builder<ScopedNote>
     */
    private function ordered(Builder $query): Builder
    {
        return $query->orderByDesc('pinned')->orderByDesc('created_at')->orderByDesc('id');
    }
}
