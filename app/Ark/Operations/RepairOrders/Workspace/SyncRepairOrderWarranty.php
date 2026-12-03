<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns, updates, or clears the warranty company, claim number, and adjuster on a repair order.
 *
 * The repair order columns are the source of truth. The warranty and adjuster participant rows mirror them so
 * history and correspondence can address them like any other participant. This never touches the `warranty`
 * visit-posture flag, billing posture, or any scope's warranty billing.
 */
final class SyncRepairOrderWarranty
{
    public function assign(RepairOrder $repairOrder, int $organizationId, ?string $claimReference, ?int $adjusterPersonId): RepairOrder
    {
        $organization = DirectoryOrganization::query()->active()->find($organizationId);

        if (! $organization instanceof DirectoryOrganization || $organization->kind !== OrganizationKind::Warranty) {
            throw ValidationException::withMessages(['organization_id' => 'Pick a warranty company from the directory.']);
        }

        $adjuster = $this->adjusterFor($organization, $adjusterPersonId);

        return DB::transaction(function () use ($repairOrder, $organization, $claimReference, $adjuster): RepairOrder {
            $claim = $this->clean($claimReference);

            $repairOrder->forceFill([
                'warranty_organization_id' => $organization->id,
                'warranty_claim_reference' => $claim,
                'warranty_adjuster_person_id' => $adjuster?->id,
            ])->save();

            $this->mirror($repairOrder, $organization, $claim, $adjuster);

            return $repairOrder->refresh();
        });
    }

    /** Change the claim number and adjuster for the company already assigned. */
    public function update(RepairOrder $repairOrder, ?string $claimReference, ?int $adjusterPersonId): RepairOrder
    {
        $organization = $repairOrder->warrantyOrganization;

        if (! $organization instanceof DirectoryOrganization) {
            throw ValidationException::withMessages(['organization_id' => 'Assign a warranty company first.']);
        }

        return $this->assign($repairOrder, (int) $organization->id, $claimReference, $adjusterPersonId);
    }

    public function clear(RepairOrder $repairOrder): RepairOrder
    {
        return DB::transaction(function () use ($repairOrder): RepairOrder {
            $repairOrder->forceFill([
                'warranty_organization_id' => null,
                'warranty_claim_reference' => null,
                'warranty_adjuster_person_id' => null,
            ])->save();

            RepairOrderParticipant::query()
                ->where('repair_order_id', $repairOrder->id)
                ->whereIn('role', [RepairOrderParticipantRole::Warranty->value, RepairOrderParticipantRole::Adjuster->value])
                ->delete();

            return $repairOrder->refresh();
        });
    }

    private function adjusterFor(DirectoryOrganization $organization, ?int $personId): ?DirectoryPerson
    {
        if ($personId === null || $personId < 1) {
            return null;
        }

        $person = DirectoryPerson::query()
            ->active()
            ->whereHas('memberships', fn ($memberships) => $memberships->where('organization_id', $organization->id))
            ->find($personId);

        if (! $person instanceof DirectoryPerson) {
            throw ValidationException::withMessages(['adjuster_person_id' => 'The adjuster must be a contact at the warranty company.']);
        }

        return $person;
    }

    private function mirror(RepairOrder $repairOrder, DirectoryOrganization $organization, ?string $claim, ?DirectoryPerson $adjuster): void
    {
        RepairOrderParticipant::query()->updateOrCreate(
            ['repair_order_id' => $repairOrder->id, 'role' => RepairOrderParticipantRole::Warranty->value],
            ['organization_id' => $organization->id, 'person_id' => null, 'claim_reference' => $claim, 'is_primary' => true],
        );

        if ($adjuster === null) {
            RepairOrderParticipant::query()
                ->where('repair_order_id', $repairOrder->id)
                ->where('role', RepairOrderParticipantRole::Adjuster->value)
                ->delete();

            return;
        }

        RepairOrderParticipant::query()->updateOrCreate(
            ['repair_order_id' => $repairOrder->id, 'role' => RepairOrderParticipantRole::Adjuster->value],
            ['organization_id' => $organization->id, 'person_id' => $adjuster->id, 'claim_reference' => $claim, 'is_primary' => true],
        );
    }

    private function clean(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
