<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderContactOverride;
use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Who should receive one kind of message for ONE repair order.
 *
 * Routing only. It never edits the customer or vehicle contact defaults, never grants portal access, never
 * records approval authority, and never moves financial liability. Staff must tick the confirmation that says so.
 * Senders still ask for the suggestion explicitly (`recipient=suggested`); saving an override sends nothing.
 */
final class RepairOrderContactOverrideController
{
    public function store(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(array_map(fn (RoutingPurpose $purpose): string => $purpose->value, RoutingPurpose::repairOrderOverridable()))],
            'person_id' => ['nullable', 'integer', 'exists:directory_people,id'],
            'organization_id' => ['nullable', 'integer', 'exists:directory_organizations,id'],
            'endpoint_id' => ['nullable', 'integer', 'exists:directory_endpoints,id'],
            'confirm_routing_only' => ['accepted'],
        ], [
            'confirm_routing_only.accepted' => 'Confirm that this only changes where messages go on this repair order.',
        ]);

        $personId = filled($data['person_id'] ?? null) ? (int) $data['person_id'] : null;
        $organizationId = filled($data['organization_id'] ?? null) ? (int) $data['organization_id'] : null;

        if ($personId === null && $organizationId === null) {
            throw ValidationException::withMessages(['person_id' => 'Pick a person or a company from the directory.']);
        }

        $person = $personId !== null ? DirectoryPerson::query()->active()->with('endpoints')->find($personId) : null;
        $organization = $organizationId !== null ? DirectoryOrganization::query()->active()->with('endpoints')->find($organizationId) : null;

        if (($personId !== null && ! $person instanceof DirectoryPerson) || ($organizationId !== null && ! $organization instanceof DirectoryOrganization)) {
            throw ValidationException::withMessages(['person_id' => 'Pick an active contact from the directory.']);
        }

        $endpointId = filled($data['endpoint_id'] ?? null) ? (int) $data['endpoint_id'] : null;

        if ($endpointId !== null) {
            $owned = ($person?->endpoints->contains('id', $endpointId) ?? false)
                || ($organization?->endpoints->contains('id', $endpointId) ?? false);

            if (! $owned) {
                throw ValidationException::withMessages(['endpoint_id' => 'That email or phone does not belong to the chosen contact.']);
            }
        }

        $purpose = RoutingPurpose::from($data['purpose']);

        RepairOrderContactOverride::query()->updateOrCreate(
            ['repair_order_id' => $repairOrder->id, 'purpose' => $purpose->value],
            [
                'person_id' => $personId,
                'organization_id' => $organizationId,
                'endpoint_id' => $endpointId,
                'set_by_user_id' => $request->user()?->id,
            ],
        );

        return back()->with('status', ucfirst($purpose->label()).' messages on this repair order will be suggested to '.($person?->name() ?? $organization->displayName()).'.');
    }

    public function destroy(RepairOrder $repairOrder, RepairOrderContactOverride $override): RedirectResponse
    {
        abort_unless((int) $override->repair_order_id === (int) $repairOrder->id, 404);

        $override->delete();

        return back()->with('status', 'Repair order recipient override removed.');
    }
}
