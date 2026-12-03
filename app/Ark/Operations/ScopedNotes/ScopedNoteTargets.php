<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Database\Eloquent\Model;

/**
 * Maps a note scope to its target row and says whether that target belongs to a repair order.
 */
final class ScopedNoteTargets
{
    public function find(ScopedNoteScope $scope, int $id): ?Model
    {
        return match ($scope) {
            ScopedNoteScope::Customer => Customer::query()->find($id),
            ScopedNoteScope::Vehicle => Vehicle::query()->find($id),
            ScopedNoteScope::RepairOrder => RepairOrder::query()->find($id),
            ScopedNoteScope::Organization => DirectoryOrganization::query()->find($id),
            ScopedNoteScope::Person => DirectoryPerson::query()->find($id),
        };
    }

    /** Organization ids tied to the repair order (participants and the warranty company). */
    public function organizationIds(RepairOrder $repairOrder): array
    {
        return RepairOrderParticipant::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNotNull('organization_id')
            ->pluck('organization_id')
            ->when($repairOrder->warranty_organization_id, fn ($ids, $id) => $ids->push($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** Person ids tied to the repair order (participants and the warranty adjuster). */
    public function personIds(RepairOrder $repairOrder): array
    {
        return RepairOrderParticipant::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNotNull('person_id')
            ->pluck('person_id')
            ->when($repairOrder->warranty_adjuster_person_id, fn ($ids, $id) => $ids->push($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function belongsToRepairOrder(ScopedNote $note, RepairOrder $repairOrder): bool
    {
        $id = (int) $note->scope_id;

        return match ($note->scope_type) {
            ScopedNoteScope::Customer => (int) $repairOrder->customer_id === $id,
            ScopedNoteScope::Vehicle => (int) $repairOrder->vehicle_id === $id,
            ScopedNoteScope::RepairOrder => (int) $repairOrder->id === $id,
            ScopedNoteScope::Organization => in_array($id, $this->organizationIds($repairOrder), true),
            ScopedNoteScope::Person => in_array($id, $this->personIds($repairOrder), true),
        };
    }
}
