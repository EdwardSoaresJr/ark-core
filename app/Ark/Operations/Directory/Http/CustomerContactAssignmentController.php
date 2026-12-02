<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Who the shop talks to on a customer account, by role, optionally for one vehicle only.
 *
 * Assigning a contact is routing and bookkeeping only. It does NOT give that person portal access, does NOT
 * make them financially liable (the customer record remains the payer), and does NOT approve work. See
 * RecipientRoutingResolver for how roles are used.
 */
class CustomerContactAssignmentController
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'person_id' => ['required', 'integer', 'exists:directory_people,id'],
            'role' => ['required', Rule::enum(CustomerContactRole::class)],
            'vehicle_id' => ['nullable', 'integer'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $person = DirectoryPerson::query()->active()->find((int) $data['person_id']);

        if (! $person instanceof DirectoryPerson) {
            throw ValidationException::withMessages(['person_id' => 'Pick an active contact from the directory.']);
        }

        $vehicleId = filled($data['vehicle_id'] ?? null) ? (int) $data['vehicle_id'] : null;

        if ($vehicleId !== null && ! $customer->vehicles()->whereKey($vehicleId)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => 'That vehicle is not on this customer account.']);
        }

        $role = CustomerContactRole::from($data['role']);

        DB::transaction(function () use ($customer, $person, $role, $vehicleId, $request): void {
            $isDefault = $request->boolean('is_default');

            if ($isDefault) {
                CustomerContactAssignment::query()
                    ->where('customer_id', $customer->id)
                    ->where('role', $role->value)
                    ->when($vehicleId === null, fn ($query) => $query->whereNull('vehicle_id'), fn ($query) => $query->where('vehicle_id', $vehicleId))
                    ->update(['is_default' => false]);
            }

            CustomerContactAssignment::query()->updateOrCreate(
                ['customer_id' => $customer->id, 'person_id' => $person->id, 'role' => $role->value, 'vehicle_id' => $vehicleId],
                ['is_default' => $isDefault],
            );
        });

        return back()->with('status', $role->label().' contact saved: '.$person->name().'.');
    }

    public function destroy(Customer $customer, CustomerContactAssignment $assignment): RedirectResponse
    {
        abort_unless((int) $assignment->customer_id === (int) $customer->id, 404);

        $assignment->delete();

        return back()->with('status', 'Contact role removed.');
    }
}
