<?php

require_once __DIR__.'/WorkspaceFixtures.php';

use App\Ark\Installation\Mail\InstallationMailConfiguration;
use App\Ark\Installation\Mail\InstallationMailTransportFactory;
use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentEmailDelivery;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Appointments\SendAppointmentReminderSmsAction;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderContactOverride;
use App\Ark\Operations\Directory\Routing\RecipientRoutingResolver;
use App\Ark\Operations\Directory\Routing\ResolvedRecipient;
use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($this->advisor);
});

function overridePerson(string $first, ?string $email, ?string $phone = null): DirectoryPerson
{
    return app(UpsertDirectoryPerson::class)->handle([
        'first_name' => $first,
        'last_name' => 'Override',
        'endpoints' => array_values(array_filter([
            $email ? ['channel' => 'email', 'label' => 'work', 'value' => $email, 'is_primary' => true] : null,
            $phone ? ['channel' => 'phone', 'label' => 'work', 'value' => $phone, 'is_primary' => true] : null,
        ])),
    ]);
}

function assignContact($ro, DirectoryPerson $person, string $role, ?int $vehicleId = null): void
{
    CustomerContactAssignment::query()->create([
        'customer_id' => $ro->customer_id,
        'person_id' => $person->id,
        'role' => $role,
        'vehicle_id' => $vehicleId,
    ]);
}

test('repair order override beats vehicle assignment, customer assignment, and the customer default, in that order', function () {
    $ro = workspaceRepairOrder();
    $resolver = app(RecipientRoutingResolver::class);

    // 4. customer record default
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Estimate))
        ->email->toBe('casey@example.test')
        ->emailSource->toBe(ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT);

    // 3. customer-scoped assignment
    assignContact($ro, overridePerson('Cust', 'customer-level@example.test'), 'repair_authorization');
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Estimate))
        ->email->toBe('customer-level@example.test')
        ->emailSource->toBe(ResolvedRecipient::SOURCE_CUSTOMER_ASSIGNMENT);

    // 2. vehicle-scoped assignment
    assignContact($ro, overridePerson('Veh', 'vehicle-level@example.test'), 'repair_authorization', $ro->vehicle_id);
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Estimate))
        ->email->toBe('vehicle-level@example.test')
        ->emailSource->toBe(ResolvedRecipient::SOURCE_VEHICLE_ASSIGNMENT);

    // 1. repair order override for the purpose
    $fleet = overridePerson('Fleet', 'fleet@example.test', '555-010-7000');
    RepairOrderContactOverride::query()->create(['repair_order_id' => $ro->id, 'purpose' => 'estimate', 'person_id' => $fleet->id]);

    $resolved = $resolver->forRepairOrder($ro->fresh(), RoutingPurpose::Estimate);
    expect($resolved->email)->toBe('fleet@example.test')
        ->and($resolved->emailSource)->toBe(ResolvedRecipient::SOURCE_REPAIR_ORDER_OVERRIDE)
        ->and($resolved->phone)->toBe('555-010-7000')
        ->and($resolved->emailPreview())->toContain('Fleet Override')->toContain('This repair order');

    // The override is per purpose and per repair order: other purposes and other repair orders are untouched.
    expect($resolver->forRepairOrder($ro->fresh(), RoutingPurpose::Invoice)->email)->toBe('casey@example.test')
        // Another repair order on a different vehicle of the same customer has no override and no vehicle assignment.
        ->and($resolver->forRepairOrder(workspaceRepairOrder(customer: $ro->customer), RoutingPurpose::Estimate)->email)->toBe('customer-level@example.test');

    // Customer-level resolution (no repair order) ignores overrides entirely.
    expect($resolver->forCustomer($ro->customer, RoutingPurpose::Estimate, $ro->vehicle_id)->email)->toBe('vehicle-level@example.test');
});

test('a company-only override resolves to the company endpoint, and a stale override falls through', function () {
    $ro = workspaceRepairOrder();
    $org = workspaceWarrantyOrg('Fleet Co');
    $override = RepairOrderContactOverride::query()->create(['repair_order_id' => $ro->id, 'purpose' => 'invoice', 'organization_id' => $org->id]);

    $resolved = app(RecipientRoutingResolver::class)->forRepairOrder($ro, RoutingPurpose::Invoice);
    expect($resolved->email)->toBe('claims@acme-warranty.test')
        ->and($resolved->emailPerson)->toBeNull()
        ->and($resolved->emailPreview())->toContain('Fleet Co');

    // An archived company no longer routes anything: the customer default is used again.
    $org->forceFill(['archived_at' => now()])->save();
    expect(app(RecipientRoutingResolver::class)->forRepairOrder($ro->fresh(), RoutingPurpose::Invoice))
        ->email->toBe('casey@example.test')
        ->emailSource->toBe(ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT);
    expect($override->fresh())->not->toBeNull();
});

test('staff set and clear an override from the repair order, with explicit confirmation, and defaults stay untouched', function () {
    $ro = workspaceRepairOrder();
    $assigned = overridePerson('Standing', 'standing@example.test');
    assignContact($ro, $assigned, 'repair_authorization');
    $fleet = overridePerson('Fleet', 'fleet@example.test');
    $store = route('operations.repair-orders.contact-overrides.store', $ro);

    // No confirmation, no override.
    $this->post($store, ['purpose' => 'estimate', 'person_id' => $fleet->id])->assertSessionHasErrors('confirm_routing_only');
    expect(RepairOrderContactOverride::query()->count())->toBe(0);

    // Needs someone to send to; accounts-receivable statements cannot be overridden per repair order.
    $this->post($store, ['purpose' => 'estimate', 'confirm_routing_only' => '1'])->assertSessionHasErrors('person_id');
    $this->post($store, ['purpose' => 'accounts_receivable', 'person_id' => $fleet->id, 'confirm_routing_only' => '1'])->assertSessionHasErrors('purpose');

    $this->post($store, ['purpose' => 'estimate', 'person_id' => $fleet->id, 'confirm_routing_only' => '1'])->assertSessionHasNoErrors();
    // Saving again for the same purpose replaces it; there is only ever one per purpose.
    $this->post($store, ['purpose' => 'estimate', 'person_id' => $assigned->id, 'confirm_routing_only' => '1']);
    $this->post($store, ['purpose' => 'estimate', 'person_id' => $fleet->id, 'confirm_routing_only' => '1']);

    $override = RepairOrderContactOverride::query()->sole();
    expect($override->person_id)->toBe($fleet->id)->and($override->set_by_user_id)->toBe($this->advisor->id);

    // Customer and vehicle defaults are unchanged; nothing was granted.
    expect($ro->customer->fresh()->email)->toBe('casey@example.test')
        ->and(CustomerContactAssignment::query()->count())->toBe(1)
        ->and(CustomerContactAssignment::query()->first()->person_id)->toBe($assigned->id);

    // An endpoint pinned to a different contact is refused.
    $strangerEndpoint = $assigned->endpoints()->first();
    $this->post($store, ['purpose' => 'invoice', 'person_id' => $fleet->id, 'endpoint_id' => $strangerEndpoint->id, 'confirm_routing_only' => '1'])->assertSessionHasErrors('endpoint_id');

    // The Manage contacts modal (lazy-loaded) shows it, with the confirmation language.
    $this->get(route('operations.repair-orders.show', $ro))->assertOk()
        ->assertSee('data-ro-modal="contacts"', false)
        ->assertSee('arkRoContactsModal', false);
    $this->get(route('operations.repair-orders.contacts-modal', $ro))->assertOk()
        ->assertSee('data-ro-contact-override="'.$override->id.'"', false)
        ->assertSee('does not change the customer')
        ->assertSee('authorize work');

    // Another repair order's override cannot be cleared through this one.
    $other = workspaceRepairOrder();
    $foreign = RepairOrderContactOverride::query()->create(['repair_order_id' => $other->id, 'purpose' => 'estimate', 'person_id' => $fleet->id]);
    $this->delete(route('operations.repair-orders.contact-overrides.destroy', [$ro, $foreign]))->assertNotFound();

    $this->delete(route('operations.repair-orders.contact-overrides.destroy', [$ro, $override]))->assertRedirect();
    expect(RepairOrderContactOverride::query()->whereKey($override->id)->exists())->toBeFalse()
        ->and(app(RecipientRoutingResolver::class)->forRepairOrder($ro->fresh(), RoutingPurpose::Estimate)->email)->toBe('standing@example.test');
});

test('overrides require repair order manage permission', function () {
    $ro = workspaceRepairOrder();
    $fleet = overridePerson('Fleet', 'fleet@example.test');

    $outsider = User::factory()->create();
    $this->actingAs($outsider)
        ->post(route('operations.repair-orders.contact-overrides.store', $ro), ['purpose' => 'estimate', 'person_id' => $fleet->id, 'confirm_routing_only' => '1'])
        ->assertForbidden();
});

test('an estimate email only uses the override when the sender picks the suggested recipient', function () {
    $ro = workspaceRepairOrder();
    $fleet = overridePerson('Fleet', 'fleet@example.test');
    RepairOrderContactOverride::query()->create(['repair_order_id' => $ro->id, 'purpose' => 'estimate', 'person_id' => $fleet->id]);
    $resolver = app(RecipientRoutingResolver::class);

    $plain = Request::create('/x', 'POST', []);
    expect($resolver->requestedSuggestion($plain, $ro, RoutingPurpose::Estimate))->toBeNull();

    $accepted = Request::create('/x', 'POST', ['recipient' => 'suggested']);
    expect($resolver->requestedSuggestion($accepted, $ro, RoutingPurpose::Estimate)->email)->toBe('fleet@example.test');

    // An override that matches the customer's own email is not a suggestion at all.
    RepairOrderContactOverride::query()->delete();
    $same = overridePerson('Same', 'casey@example.test');
    RepairOrderContactOverride::query()->create(['repair_order_id' => $ro->id, 'purpose' => 'estimate', 'person_id' => $same->id]);
    expect($resolver->suggestedEmail($ro->fresh(), RoutingPurpose::Estimate))->toBeNull();
});

test('pickup and repair update purposes resolve their own roles and fall back to primary and the customer default', function () {
    $ro = workspaceRepairOrder();
    $resolver = app(RecipientRoutingResolver::class);

    expect($resolver->forRepairOrder($ro, RoutingPurpose::Pickup)->emailSource)->toBe(ResolvedRecipient::SOURCE_CUSTOMER_DEFAULT);

    assignContact($ro, overridePerson('Primary', 'primary@example.test'), 'primary');
    expect($resolver->forRepairOrder($ro, RoutingPurpose::Pickup)->email)->toBe('primary@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::RepairUpdate)->email)->toBe('primary@example.test');

    assignContact($ro, overridePerson('Driver', 'driver@example.test', '555-010-8000'), 'driver');
    assignContact($ro, overridePerson('Auth', 'authorizer@example.test'), 'repair_authorization');

    expect($resolver->forRepairOrder($ro, RoutingPurpose::Pickup)->email)->toBe('driver@example.test')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::Pickup)->phone)->toBe('555-010-8000')
        ->and($resolver->forRepairOrder($ro, RoutingPurpose::RepairUpdate)->email)->toBe('authorizer@example.test')
        ->and(RoutingPurpose::Pickup->allowsRepairOrderOverride())->toBeTrue();

    // Both new purposes can carry a per-repair-order override.
    $fleet = overridePerson('Fleet', 'fleet@example.test');
    $this->post(route('operations.repair-orders.contact-overrides.store', $ro), ['purpose' => 'pickup', 'person_id' => $fleet->id, 'confirm_routing_only' => '1'])->assertSessionHasNoErrors();
    expect($resolver->forRepairOrder($ro->fresh(), RoutingPurpose::Pickup)->email)->toBe('fleet@example.test');
});

function configureAppointmentEmail(): ArrayTransport
{
    ShopSettings::current()->persistTrusted([
        'installation_mail_mode' => InstallationMailConfiguration::MODE_SHOP,
        'installation_mail_enabled' => true,
        'installation_mail_mailer' => 'smtp',
        'installation_mail_host' => '127.0.0.1',
        'installation_mail_port' => 587,
        'installation_mail_from_address' => 'shop@example.test',
        'cloud_status' => 'disconnected',
        'ark_mail_status' => null,
        'ark_mail_from_email' => null,
    ]);
    config(['mail.default' => 'array']);
    ShopSettings::current()->update(['appointments_enabled' => true]);

    $transport = new ArrayTransport;
    app()->instance(InstallationMailTransportFactory::class, new class($transport) extends InstallationMailTransportFactory
    {
        public function __construct(private ArrayTransport $transport) {}

        public function make(array $config): TransportInterface
        {
            return $this->transport;
        }
    });

    return $transport;
}

function appointmentFor($ro, ?int $repairOrderId = null): Appointment
{
    return Appointment::query()->create([
        'customer_id' => $ro->customer_id,
        'vehicle_id' => $ro->vehicle_id,
        'repair_order_id' => $repairOrderId,
        'created_by_user_id' => test()->advisor->id,
        'advisor_user_id' => test()->advisor->id,
        'starts_at' => now()->addDays(2)->setTime(9, 0),
        'ends_at' => now()->addDays(2)->setTime(10, 0),
        'concern' => 'Brake follow-up',
        'status' => AppointmentStatus::Scheduled,
    ]);
}

test('appointment purpose suggests the scheduling contact, then the repair order override, and never swaps silently', function () {
    $ro = workspaceRepairOrder();
    $resolver = app(RecipientRoutingResolver::class);
    $appointment = appointmentFor($ro);

    expect($resolver->suggestedEmail($appointment, RoutingPurpose::Appointment))->toBeNull();

    assignContact($ro, overridePerson('Sched', 'scheduler@example.test'), 'scheduling');
    expect($resolver->suggestedEmail($appointment->fresh(), RoutingPurpose::Appointment))->email->toBe('scheduler@example.test');

    // Linked to a repair order with an appointment override: the override wins.
    $linked = appointmentFor($ro, $ro->id);
    $fleet = overridePerson('Fleet', 'fleet@example.test');
    RepairOrderContactOverride::query()->create(['repair_order_id' => $ro->id, 'purpose' => 'appointment', 'person_id' => $fleet->id]);
    expect($resolver->suggestedEmail($linked->fresh(), RoutingPurpose::Appointment))->email->toBe('fleet@example.test')
        ->and($resolver->suggestedEmail($appointment->fresh(), RoutingPurpose::Appointment))->email->toBe('scheduler@example.test');

    // An unlinked booking snapshot has no customer to route for.
    $walkIn = Appointment::query()->create([
        'created_by_user_id' => $this->advisor->id,
        'advisor_user_id' => $this->advisor->id,
        'contact_name' => 'Walk In',
        'contact_phone' => '555-0100',
        'contact_email' => 'walkin@example.test',
        'starts_at' => now()->addDay()->setTime(9, 0),
        'ends_at' => now()->addDay()->setTime(10, 0),
        'concern' => 'Noise',
        'status' => AppointmentStatus::Scheduled,
    ]);
    expect($resolver->suggestedEmail($walkIn, RoutingPurpose::Appointment))->toBeNull();

    // The appointment page offers the suggestion as a choice; the booking email stays the default.
    configureAppointmentEmail();
    $this->get(route('operations.appointments.show', $linked))->assertOk()
        ->assertSee('data-appointment-email-confirmation', false)
        ->assertSee('Booking email: casey@example.test')
        ->assertSee('Suggested scheduling contact: Fleet Override (This repair order) fleet@example.test');
});

test('appointment confirmation email goes to the booking email unless the suggested contact is chosen', function () {
    $transport = configureAppointmentEmail();
    $ro = workspaceRepairOrder();
    assignContact($ro, overridePerson('Sched', 'scheduler@example.test'), 'scheduling');
    $appointment = appointmentFor($ro);
    $route = route('operations.appointments.email.confirmation', $appointment);
    $sent = fn (): array => $transport->messages()
        ->map(fn ($message) => collect($message->getOriginalMessage()->getTo())->map->getAddress()->all())
        ->flatten()
        ->all();

    $this->post($route, ['recipient' => 'default'])->assertRedirect()->assertSessionHas('status');
    expect($sent())->toBe(['casey@example.test']);

    $this->post($route, ['recipient' => 'suggested'])->assertRedirect()->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'scheduler@example.test'));
    expect($sent())->toBe(['casey@example.test', 'scheduler@example.test']);

    // Asking for a suggestion when none exists is refused rather than falling back silently.
    $lone = appointmentFor(workspaceRepairOrder(['email' => 'lone@example.test']));
    $this->post(route('operations.appointments.email.confirmation', $lone), ['recipient' => 'suggested'])->assertSessionHasErrors('email');
    expect($sent())->toHaveCount(2);
});

test('reminder, cancellation, and reschedule email use the booking email unless the suggested contact is explicitly chosen', function () {
    $transport = configureAppointmentEmail();
    $ro = workspaceRepairOrder();
    assignContact($ro, overridePerson('Sched', 'scheduler@example.test'), 'scheduling');
    $sent = fn (): array => $transport->messages()
        ->map(fn ($message) => collect($message->getOriginalMessage()->getTo())->map->getAddress()->all())
        ->flatten()
        ->all();
    \Illuminate\Support\Carbon::setTestNow('2026-06-10 08:00:00');
    $slot = ['starts_at' => '2026-06-10T11:00:00', 'ends_at' => '2026-06-10T12:00:00'];

    // Reschedule: default stays on the booking email, the suggestion only when asked for.
    $rescheduled = appointmentFor($ro);
    $this->patch(route('operations.appointments.reschedule', $rescheduled), $slot)->assertRedirect()->assertSessionHasNoErrors();
    expect($sent())->toBe(['casey@example.test']);
    $this->patch(route('operations.appointments.reschedule', $rescheduled), [...$slot, 'recipient' => 'suggested'])->assertRedirect();
    expect($sent())->toBe(['casey@example.test', 'scheduler@example.test']);

    // Cancellation follows the same rule, and a refused suggestion cancels nothing.
    $canceled = appointmentFor($ro);
    $this->patch(route('operations.appointments.status', $canceled), ['status' => 'canceled', 'recipient' => 'suggested'])->assertRedirect();
    expect($sent())->toBe(['casey@example.test', 'scheduler@example.test', 'scheduler@example.test'])
        ->and($canceled->fresh()->status)->toBe(AppointmentStatus::Canceled);
    $lone = appointmentFor(workspaceRepairOrder(['email' => 'lone@example.test']));
    $this->patch(route('operations.appointments.status', $lone), ['status' => 'canceled', 'recipient' => 'suggested'])->assertSessionHasErrors('email');
    expect($lone->fresh()->status)->toBe(AppointmentStatus::Scheduled)->and($sent())->toHaveCount(3);

    // Reminders accept an explicit recipient and otherwise keep the booking email.
    $delivery = app(AppointmentEmailDelivery::class);
    $reminded = appointmentFor($ro);
    $delivery->sendReminder($reminded, SendAppointmentReminderSmsAction::TYPE_DAY_BEFORE);
    $delivery->sendReminder($reminded, SendAppointmentReminderSmsAction::TYPE_DAY_BEFORE, 'scheduler@example.test');
    expect(array_slice($sent(), 3))->toBe(['casey@example.test', 'scheduler@example.test']);

    \Illuminate\Support\Carbon::setTestNow();
});
