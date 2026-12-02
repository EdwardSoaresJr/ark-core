<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Routing;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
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
 * Order, per channel: vehicle-specific assignment for the role, customer-level assignment for the role,
 * vehicle-specific Primary, customer-level Primary, then the customer's own email/phone. A customer with no
 * assignments therefore resolves exactly to the customer record (the single-contact default), and callers
 * must keep using that default unless staff explicitly accept a suggestion.
 */
final class RecipientRoutingResolver
{
    public function forRepairOrder(RepairOrder $repairOrder, RoutingPurpose $purpose): ResolvedRecipient
    {
        $repairOrder->loadMissing('customer');

        return $this->resolve($repairOrder->customer, $purpose, $repairOrder->vehicle_id ? (int) $repairOrder->vehicle_id : null);
    }

    public function forCustomer(Customer $customer, RoutingPurpose $purpose, ?int $vehicleId = null): ResolvedRecipient
    {
        return $this->resolve($customer, $purpose, $vehicleId);
    }

    /**
     * The assigned email, only when it differs from the customer's own email. Null means "keep the default".
     */
    public function suggestedEmail(RepairOrder|Customer $subject, RoutingPurpose $purpose): ?ResolvedRecipient
    {
        $resolved = $subject instanceof RepairOrder
            ? $this->forRepairOrder($subject, $purpose)
            : $this->forCustomer($subject, $purpose);

        $customer = $subject instanceof RepairOrder ? $subject->customer : $subject;

        if (! $resolved->emailIsAssigned()) {
            return null;
        }

        if (strtolower((string) $resolved->email) === strtolower(trim((string) $customer->email))) {
            return null;
        }

        return $resolved;
    }

    /**
     * The suggestion, only when the sender explicitly asked for it (`recipient=suggested`).
     * Without that flag callers keep their existing recipient; nothing is ever swapped silently.
     */
    public function requestedSuggestion(Request $request, RepairOrder|Customer $subject, RoutingPurpose $purpose): ?ResolvedRecipient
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

    private function resolve(Customer $customer, RoutingPurpose $purpose, ?int $vehicleId): ResolvedRecipient
    {
        $assignments = $customer->contactAssignments()
            ->with('person.endpoints')
            ->get()
            ->filter(fn (CustomerContactAssignment $assignment): bool => $assignment->person !== null && ! $assignment->person->isArchived());

        $candidates = $this->orderedCandidates($assignments, $purpose->preferredRole(), $vehicleId);

        [$email, $emailPerson, $emailRole, $emailSource] = $this->firstEndpoint($candidates, EndpointChannel::Email);
        [$phone, $phonePerson, $phoneRole, $phoneSource] = $this->firstEndpoint($candidates, EndpointChannel::Phone);

        $customerEmail = trim((string) $customer->email);
        $customerPhone = trim((string) $customer->phone);

        return new ResolvedRecipient(
            email: $email ?? ($customerEmail !== '' ? strtolower($customerEmail) : null),
            phone: $phone ?? ($customerPhone !== '' ? $customerPhone : null),
            emailSource: $email !== null ? $emailSource : ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT,
            phoneSource: $phone !== null ? $phoneSource : ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT,
            emailPerson: $email !== null ? $emailPerson : null,
            phonePerson: $phone !== null ? $phonePerson : null,
            emailRole: $email !== null ? $emailRole : null,
            phoneRole: $phone !== null ? $phoneRole : null,
        );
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
