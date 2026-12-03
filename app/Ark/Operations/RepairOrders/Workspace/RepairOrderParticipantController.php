<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Other third parties on a visit (supplier, driver, anyone else). Warranty company and adjuster are managed
 * through the warranty control so the repair order columns and participant rows never disagree.
 * Participant notes are staff-only and are never part of any customer-facing document or portal page.
 */
final class RepairOrderParticipantController
{
    public function store(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in([
                RepairOrderParticipantRole::Supplier->value,
                RepairOrderParticipantRole::Driver->value,
                RepairOrderParticipantRole::Other->value,
            ])],
            'organization_id' => ['nullable', 'integer', 'exists:directory_organizations,id'],
            'person_id' => ['nullable', 'integer', 'exists:directory_people,id'],
            'authorization_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (blank($data['organization_id'] ?? null) && blank($data['person_id'] ?? null)) {
            throw ValidationException::withMessages(['organization_id' => 'Pick a company or a person from the directory.']);
        }

        RepairOrderParticipant::query()->create([
            'repair_order_id' => $repairOrder->id,
            'role' => $data['role'],
            'organization_id' => filled($data['organization_id'] ?? null) ? (int) $data['organization_id'] : null,
            'person_id' => filled($data['person_id'] ?? null) ? (int) $data['person_id'] : null,
            'authorization_reference' => filled($data['authorization_reference'] ?? null) ? trim($data['authorization_reference']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ]);

        return back()->with('status', 'Participant added.');
    }

    public function destroy(RepairOrder $repairOrder, RepairOrderParticipant $participant): RedirectResponse
    {
        abort_unless((int) $participant->repair_order_id === (int) $repairOrder->id, 404);

        if (in_array($participant->role, [RepairOrderParticipantRole::Warranty, RepairOrderParticipantRole::Adjuster], true)) {
            throw ValidationException::withMessages(['participant' => 'Clear the warranty company from the Visit section instead.']);
        }

        $participant->delete();

        return back()->with('status', 'Participant removed.');
    }
}
