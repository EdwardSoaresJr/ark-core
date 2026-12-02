<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Routing;

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentBookingIdentity;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
use App\Ark\Operations\Directory\RepairOrderContactOverride;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Suggests where a customer-facing message should go, from the customer's contact assignments.
 *
 * Four different questions share the word "contact". This class answers only the first:
 *
 *  - ROUTING   - which email/phone should we address for an estimate, invoice, appointment, or statement?
 *                (answered here, as a suggestion only)
 *  - APPROVAL  - who may authorize work? Still recorded by the existing approval flow; a
 *                "repair authorization" assignment never approves anything by itself.
 *  - PORTAL    - who may open the customer portal? Portal access stays token/customer based; no assignment grants it.
 *  - LIABILITY - who owes the money? Always the customer record; no assignment (including billing/AP) changes the payer.
 *
 * Order, per channel: (1) the repair order's own override for the purpose, then (2) vehicle-specific
 * assignment for the role, (3) customer-level assignment for the role, vehicle-specific Primary, customer-level
 * Primary, and finally (4) the customer's own email/phone. A customer with no assignments and no override
 * therefore resolves exactly to the customer record (the single-contact default), and callers must keep using
 * that default unless staff explicitly accept a suggestion.
 */
final class RecipientRoutingResolver
{
    public function forRepairOrder(RepairOrder $repairOrder, RoutingPurpose $purpose): ResolvedRecipient
    {
        $repairOrder->loadMissing('customer');

        return $this->resolve(
            $repairOrder->customer,
            $purpose,
            $repairOrder->vehicle_id ? (int) $repairOrder->vehicle_id : null,
            $repairOrder,
        );
    }

    public function forCustomer(Customer $customer, RoutingPurpose $purpose, ?int $vehicleId = null): ResolvedRecipient
    {
        return $this->resolve($customer, $purpose, $vehicleId, null);
    }

    /**
     * An appointment follows its repair order when it has one (so RO overrides apply), otherwise its linked
     * customer and vehicle. Null when the appointment is an unlinked booking snapshot: there is nothing to route.
     */
    public function forAppointment(Appointment $appointment, RoutingPurpose $purpose): ?ResolvedRecipient
    {
        $appointment->loadMissing(['customer', 'repairOrder.customer']);

        if ($appointment->repairOrder instanceof RepairOrder && $appointment->repairOrder->customer !== null) {
            return $this->forRepairOrder($appointment->repairOrder, $purpose);
        }

        if ($appointment->customer === null) {
            return null;
        }

        return $this->forCustomer($appointment->customer, $purpose, $appointment->vehicle_id ? (int) $appointment->vehicle_id : null);
    }

    /**
     * The assigned email, only when it differs from the address the message would use today. Null means "keep the default".
     */
    public function suggestedEmail(RepairOrder|Customer|Appointment $subject, RoutingPurpose $purpose): ?ResolvedRecipient
    {
        $resolved = match (true) {
            $subject instanceof RepairOrder => $this->forRepairOrder($subject, $purpose),
            $subject instanceof Appointment => $this->forAppointment($subject, $purpose),
            default => $this->forCustomer($subject, $purpose),
        };

        if ($resolved === null || ! $resolved->emailIsAssigned()) {
            return null;
        }

        $current = match (true) {
            $subject instanceof RepairOrder => $subject->customer->email,
            $subject instanceof Appointment => AppointmentBookingIdentity::displayEmail($subject),
            default => $subject->email,
        };

        if (strtolower((string) $resolved->email) === strtolower(trim((string) $current))) {
            return null;
        }

        return $resolved;
    }

    /**
     * The suggestion, only when the sender explicitly asked for it (`recipient=suggested`).
     * Without that flag callers keep their existing recipient; nothing is ever swapped silently.
     */
    public function requestedSuggestion(Request $request, RepairOrder|Customer|Appointment $subject, RoutingPurpose $purpose): ?ResolvedRecipient
    {
        if ($request->input('recipient') !== 'suggested') {
            return null;
        }

        $suggestion = $this->suggestedEmail($subject, $purpose);

        if ($suggestion === null) {
            throw ValidationException::withMessages([
                'email' => 'No contact is assigned for this '.$purpose->label().'. Use the customer email or enter one.',
            ]);
        }

        return $suggestion;
    }

    private function resolve(Customer $customer, RoutingPurpose $purpose, ?int $vehicleId, ?RepairOrder $repairOrder): ResolvedRecipient
    {
        $override = $repairOrder !== null && $purpose->allowsRepairOrderOverride()
            ? RepairOrderContactOverride::query()
                ->with(['person.endpoints', 'organization.endpoints'])
                ->where('repair_order_id', $repairOrder->id)
                ->where('purpose', $purpose->value)
                ->first()
            : null;

        [$overrideEmail, $overridePerson, $overrideEmailHolder] = $this->overrideEndpoint($override, EndpointChannel::Email);
        [$overridePhone, $overridePhonePerson, $overridePhoneHolder] = $this->overrideEndpoint($override, EndpointChannel::Phone);

        $assignments = $customer->contactAssignments()
            ->with('person.endpoints')
            ->get()
            ->filter(fn (CustomerContactAssignment $assignment): bool => $assignment->person !== null && ! $assignment->person->isArchived());

        $candidates = $this->orderedCandidates($assignments, $purpose->preferredRole(), $vehicleId);

        [$email, $emailPerson, $emailRole, $emailSource] = $this->firstEndpoint($candidates, EndpointChannel::Email);
        [$phone, $phonePerson, $phoneRole, $phoneSource] = $this->firstEndpoint($candidates, EndpointChannel::Phone);

        $customerEmail = trim((string) $customer->email);
        $customerPhone = trim((string) $customer->phone);

        // The repair order override wins per channel; everything else falls through unchanged.
        if ($overrideEmail !== null) {
            [$email, $emailPerson, $emailRole, $emailSource] = [$overrideEmail, $overridePerson, null, ResolvedRecipient::SOURCE_REPAIR_ORDER_OVERRIDE];
        }

        if ($overridePhone !== null) {
            [$phone, $phonePerson, $phoneRole, $phoneSource] = [$overridePhone, $overridePhonePerson, null, ResolvedRecipient::SOURCE_REPAIR_ORDER_OVERRIDE];
        }

        return new ResolvedRecipient(
            email: $email ?? ($customerEmail !== '' ? strtolower($customerEmail) : null),
            phone: $phone ?? ($customerPhone !== '' ? $customerPhone : null),
            emailSource: $email !== null ? $emailSource : ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT,
            phoneSource: $phone !== null ? $phoneSource : ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT,
            emailPerson: $email !== null ? $emailPerson : null,
            phonePerson: $phone !== null ? $phonePerson : null,
            emailRole: $email !== null ? $emailRole : null,
            phoneRole: $phone !== null ? $phoneRole : null,
            emailHolder: $overrideEmail !== null ? $overrideEmailHolder : null,
            phoneHolder: $overridePhone !== null ? $overridePhoneHolder : null,
        );
    }

    /**
     * The override's value for one channel: the pinned endpoint when it fits, else the person's primary endpoint,
     * else the company's. Archived people and companies are ignored, so a stale override quietly falls through.
     *
     * @return array{0: ?string, 1: ?DirectoryPerson, 2: ?string}
     */
    private function overrideEndpoint(?RepairOrderContactOverride $override, EndpointChannel $channel): array
    {
        if ($override === null) {
            return [null, null, null];
        }

        $person = $override->person !== null && ! $override->person->isArchived() ? $override->person : null;
        $organization = $override->organization !== null && ! $override->organization->isArchived() ? $override->organization : null;
        $owners = array_values(array_filter([$person, $organization]));

        $pick = function (iterable $endpoints) use ($channel): ?DirectoryEndpoint {
            return collect($endpoints)
                ->filter(fn (DirectoryEndpoint $endpoint): bool => $endpoint->channel === $channel && filled($endpoint->value))
                ->sortByDesc(fn (DirectoryEndpoint $endpoint): int => (int) $endpoint->is_primary)
                ->first();
        };

        $endpoint = null;
        $holder = null;

        if ($override->endpoint_id !== null) {
            foreach ($owners as $owner) {
                $pinned = $owner->endpoints->firstWhere('id', (int) $override->endpoint_id);

                if ($pinned instanceof DirectoryEndpoint && $pinned->channel === $channel && filled($pinned->value)) {
                    $endpoint = $pinned;
                    $holder = $owner;

                    break;
                }
            }
        }

        if ($endpoint === null) {
            foreach ($owners as $owner) {
                $found = $pick($owner->endpoints);

                if ($found instanceof DirectoryEndpoint) {
                    $endpoint = $found;
                    $holder = $owner;

                    break;
                }
            }
        }

        if ($endpoint === null) {
            return [null, null, null];
        }

        $value = trim((string) $endpoint->value);

        return [
            $channel === EndpointChannel::Email ? strtolower($value) : $value,
            $holder instanceof DirectoryPerson ? $holder : null,
            $holder instanceof DirectoryPerson ? $holder->name() : $holder->displayName(),
        ];
    }

    /**
     * @param  Collection<int, CustomerContactAssignment>  $assignments
     * @return list<array{assignment: CustomerContactAssignment, source: string}>
     */
    private function orderedCandidates(Collection $assignments, CustomerContactRole $role, ?int $vehicleId): array
    {
        $ordered = [];
        $roles = $role === CustomerContactRole::Primary ? [$role] : [$role, CustomerContactRole::Primary];

        foreach ($roles as $wantedRole) {
            $ofRole = $assignments
                ->filter(fn (CustomerContactAssignment $assignment): bool => $assignment->role === $wantedRole)
                ->sortByDesc(fn (CustomerContactAssignment $assignment): int => (int) $assignment->is_default);

            if ($vehicleId !== null) {
                foreach ($ofRole->filter(fn (CustomerContactAssignment $a): bool => (int) $a->vehicle_id === $vehicleId) as $assignment) {
                    $ordered[] = ['assignment' => $assignment, 'source' => ResolvedRecipient::SOURCE_VEHICLE_ASSIGNMENT];
                }
            }

            foreach ($ofRole->filter(fn (CustomerContactAssignment $a): bool => $a->vehicle_id === null) as $assignment) {
                $ordered[] = ['assignment' => $assignment, 'source' => ResolvedRecipient::SOURCE_CUSTOMER_ASSIGNMENT];
            }
        }

        return $ordered;
    }

    /**
     * @param  list<array{assignment: CustomerContactAssignment, source: string}>  $candidates
     * @return array{0: ?string, 1: ?DirectoryPerson, 2: ?CustomerContactRole, 3: string}
     */
    private function firstEndpoint(array $candidates, EndpointChannel $channel): array
    {
        foreach ($candidates as $candidate) {
            $endpoint = $candidate['assignment']->person->endpoints
                ->filter(fn (DirectoryEndpoint $endpoint): bool => $endpoint->channel === $channel && filled($endpoint->value))
                ->sortByDesc(fn (DirectoryEndpoint $endpoint): int => (int) $endpoint->is_primary)
                ->first();

            if ($endpoint instanceof DirectoryEndpoint) {
                $value = trim((string) $endpoint->value);

                return [
                    $channel === EndpointChannel::Email ? strtolower($value) : $value,
                    $candidate['assignment']->person,
                    $candidate['assignment']->role,
                    $candidate['source'],
                ];
            }
        }

        return [null, null, null, ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT];
    }
}
