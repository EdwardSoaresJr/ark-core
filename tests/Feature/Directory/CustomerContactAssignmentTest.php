<?php

require_once __DIR__.'/../RepairOrders/Workspace/WorkspaceFixtures.php';

use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Operations\Directory\Routing\RecipientRoutingResolver;
use App\Ark\Operations\Directory\Routing\ResolvedRecipient;
use App\Ark\Operations\Financial\CustomerAccountStatementEmailDelivery;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($this->advisor);
});

function contactPerson(string $first, ?string $email = null, ?string $phone = null)
{
    $endpoints = array_values(array_filter([
        $email ? ['channel' => 'email', 'label' => 'work', 'value' => $email, 'is_primary' => true] : null,
        $phone ? ['channel' => 'phone', 'label' => 'work', 'value' => $phone, 'is_primary' => true] : null,
    ]));

    return app(\App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson::class)->handle([
        'first_name' => $first,
        'last_name' => 'Contact',
        'endpoints' => $endpoints,
    ]);
}

test('contacts can be assigned to a customer by role, for the whole account or one vehicle', function () {
    $ro = workspaceRepairOrder();
    $customer = $ro->customer;
    $authorizer = contactPerson('Riley', 'riley@example.test', '555-010-3000');
    $driver = contactPerson('Drew', null, '555-010-4000');

    $this->post(route('operations.customers.contact-assignments.store', $customer), [
        'person_id' => $authorizer->id,
        'role' => 'repair_authorization',
        'is_default' => '1',
    ])->assertRedirect();

    $this->post(route('operations.customers.contact-assignments.store', $customer), [
        'person_id' => $driver->id,
        'role' => 'driver',
        'vehicle_id' => $ro->vehicle_id,
    ])->assertRedirect();

    $assignments = $customer->contactAssignments()->get();
    expect($assignments)->toHaveCount(2)
        ->and($assignments->firstWhere('role', CustomerContactRole::RepairAuthorization)->vehicle_id)->toBeNull()
        ->and($assignments->firstWhere('role', CustomerContactRole::RepairAuthorization)->is_default)->toBeTrue()
        ->and($assignments->firstWhere('role', CustomerContactRole::Driver)->vehicle_id)->toBe($ro->vehicle_id)
        ->and($ro->vehicle->contactAssignments)->toHaveCount(1);

    // Re-adding the same role for the same contact does not duplicate it.
    $this->post(route('operations.customers.contact-assignments.store', $customer), ['person_id' => $authorizer->id, 'role' => 'repair_authorization'])->assertRedirect();
    expect($customer->contactAssignments()->count())->toBe(2);

    // Every documented role is accepted.
    foreach (CustomerContactRole::cases() as $role) {
        $this->post(route('operations.customers.contact-assignments.store', $customer), ['person_id' => $authorizer->id, 'role' => $role->value])->assertRedirect()->assertSessionHasNoErrors();
    }

    // A vehicle from another customer is refused.
    $stranger = workspaceRepairOrder(['first_name' => 'Other', 'phone' => '555-0199', 'email' => 'other@example.test']);
    $this->post(route('operations.customers.contact-assignments.store', $customer), ['person_id' => $driver->id, 'role' => 'driver', 'vehicle_id' => $stranger->vehicle_id])
        ->assertSessionHasErrors('vehicle_id');

    $assignment = $assignments->first();
    $this->delete(route('operations.customers.contact-assignments.destroy', [$customer, $assignment]))->assertRedirect();
    expect(CustomerContactAssignment::query()->whereKey($assignment->id)->exists())->toBeFalse();

    // Another customer's assignment cannot be removed through this customer.
    $foreign = CustomerContactAssignment::query()->create(['customer_id' => $stranger->customer_id, 'person_id' => $driver->id, 'role' => 'driver']);
    $this->delete(route('operations.customers.contact-assignments.destroy', [$customer, $foreign]))->assertNotFound();
});

test('assigning a contact grants no portal access and no billing liability', function () {
    foreach (CustomerContactRole::cases() as $role) {
        expect($role->grantsPortalAccess())->toBeFalse()->and($role->grantsFinancialLiability())->toBeFalse();
    }

    $ro = workspaceRepairOrder();
    $billing = contactPerson('Bailey', 'ap@fleet.test');
    CustomerContactAssignment::query()->create(['customer_id' => $ro->customer_id, 'person_id' => $billing->id, 'role' => 'billing_ap']);

    // The customer record is still the payer and the only portal identity.
    expect($ro->customer->fresh()->email)->toBe('casey@example.test')
        ->and($billing->fresh()->linked_customer_id)->toBeNull();

    $this->get(route('operations.customers.show', $ro->customer))->assertOk()
        ->assertSee('<strong>not</strong> give them portal access', false)
        ->assertSee('Bailey Contact');
});

test('the repair order manage contacts modal and the customer contacts tab show the same assignments', function () {
    $ro = workspaceRepairOrder();
    $person = contactPerson('Sam', 'sam@example.test');
    CustomerContactAssignment::query()->create(['customer_id' => $ro->customer_id, 'person_id' => $person->id, 'role' => 'scheduling', 'vehicle_id' => $ro->vehicle_id]);

    $roPage = $this->get(route('operations.repair-orders.show', $ro))->assertOk()->getContent();
    expect($roPage)->toContain('data-ro-modal="contacts"')->toContain('1 assigned')->toContain('arkRoContactsModal');

    $contactsModal = $this->get(route('operations.repair-orders.contacts-modal', $ro))->assertOk()->getContent();
    expect($contactsModal)->toContain('Sam Contact')->toContain('Scheduling')->toContain('data-contact-assignment-form');

    $customerPage = $this->get(route('operations.customers.show', ['customer' => $ro->customer, 'tab' => 'contacts']))->assertOk()->getContent();
    expect($customerPage)->toContain('id="customer-contacts"')->toContain('Sam Contact')->toContain('Scheduling');
});

test('without any assignments the single contact on the customer record is the default recipient', function () {
    $ro = workspaceRepairOrder();
    $resolver = app(RecipientRoutingResolver::class);

    foreach (RoutingPurpose::cases() as $purpose) {
        $resolved = $resolver->forRepairOrder($ro, $purpose);

        expect($resolved->email)->toBe('casey@example.test')
            ->and($resolved->phone)->toBe($ro->customer->phone)
            ->and($resolved->emailSource)->toBe(ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT)
            ->and($resolved->emailIsAssigned())->toBeFalse()
            ->and($resolver->suggestedEmail($ro, $purpose))->toBeNull();
    }
});

test('the resolver prefers vehicle override, then role, then primary, then the customer record', function () {
    $ro = workspaceRepairOrder();
    $otherVehicle = Vehicle::query()->create(['customer_id' => $ro->customer_id, 'year' => 2021, 'make' => 'Kia', 'model' => 'Soul', 'plate' => 'OTH123']);
    $resolver = app(RecipientRoutingResolver::class);

    $primary = contactPerson('Pat', 'pat@example.test', '555-010-5000');
    $ap = contactPerson('Alex', 'ap@example.test');
    $fleetAp = contactPerson('Fran', 'fleet-ap@example.test');
    $noEmail = contactPerson('Nia', null, '555-010-6000');

    $assign = fn ($person, string $role, ?int $vehicleId = null) => CustomerContactAssignment::query()->create([
        'customer_id' => $ro->customer_id, 'person_id' => $person->id, 'role' => $role, 'vehicle_id' => $vehicleId,
    ]);

    // Primary alone routes everything (except what it has no endpoint for).
    $assign($primary, 'primary');
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Estimate)->email)->toBe('pat@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::Estimate)->phone)->toBe('555-010-5000');

    // Billing/AP role wins for invoices and statements only.
    $assign($ap, 'billing_ap');
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Invoice)->email)->toBe('ap@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::AccountsReceivable)->email)->toBe('ap@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::Estimate)->email)->toBe('pat@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::Invoice)->emailRole)->toBe(CustomerContactRole::BillingAp);

    // A vehicle-specific override beats the account-level role, for that vehicle only.
    $assign($fleetAp, 'billing_ap', $ro->vehicle_id);
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Invoice)->email)->toBe('fleet-ap@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::Invoice)->emailSource)->toBe(ResolvedRecipient::SOURCE_VEHICLE_ASSIGNMENT)
        ->and($resolver->forCustomer($ro->customer, RoutingPurpose::Invoice, $otherVehicle->id)->email)->toBe('ap@example.test');

    // A scheduling contact with only a phone supplies the phone and leaves email to the next candidate.
    $assign($noEmail, 'scheduling');
    $appointment = $resolver->forRepairOrder($ro, RoutingPurpose::Appointment);
    expect($appointment->phone)->toBe('555-010-6000')
        ->and($appointment->email)->toBe('pat@example.test');

    // Suggestions only appear when the assigned email differs from the customer's own.
    expect($resolver->suggestedEmail($ro, RoutingPurpose::Invoice)->email)->toBe('fleet-ap@example.test');

    $same = contactPerson('Same', 'casey@example.test');
    CustomerContactAssignment::query()->where('customer_id', $ro->customer_id)->delete();
    $assign($same, 'repair_authorization');
    expect($resolver->suggestedEmail($ro, RoutingPurpose::Estimate))->toBeNull();
});

test('a suggested recipient is used only when explicitly requested and statements stay locked otherwise', function () {
    $ro = workspaceRepairOrder();
    $customer = $ro->customer;
    $ap = contactPerson('Alex', 'ap@example.test');
    CustomerContactAssignment::query()->create(['customer_id' => $customer->id, 'person_id' => $ap->id, 'role' => 'billing_ap']);
    $resolver = app(RecipientRoutingResolver::class);

    $plain = \Illuminate\Http\Request::create('/x', 'POST', ['email' => 'casey@example.test']);
    expect($resolver->requestedSuggestion($plain, $ro, RoutingPurpose::Invoice))->toBeNull();

    $explicit = \Illuminate\Http\Request::create('/x', 'POST', ['recipient' => 'suggested']);
    expect($resolver->requestedSuggestion($explicit, $ro, RoutingPurpose::Invoice)->email)->toBe('ap@example.test');

    // Asking for a suggestion that does not exist is an error, never a silent fallback to someone else.
    expect(fn () => $resolver->requestedSuggestion($explicit, $ro, RoutingPurpose::Estimate))->toThrow(ValidationException::class);

    // The suggested AP address is previewed on the statement page; delivery still refuses unrelated addresses.
    $this->get(route('operations.financials.accounts-receivable.statement.show', $customer))->assertOk()
        ->assertSee('Email to Alex Contact (Billing / AP) ap@example.test', false);

    expect(fn () => app(CustomerAccountStatementEmailDelivery::class)->send($customer, $this->advisor, 'stranger@example.test'))
        ->toThrow(ValidationException::class, 'Statements may only be emailed');
    expect(fn () => app(CustomerAccountStatementEmailDelivery::class)->send($customer, $this->advisor, 'stranger@example.test', 'ap@example.test'))
        ->toThrow(ValidationException::class, 'Statements may only be emailed');
});
