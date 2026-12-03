<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Acceptance;

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerIdentityType;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use App\Ark\Operations\Directory\RepairOrderContactOverride;
use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\Inspections\InspectionTemplate;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\Workspace\SyncRepairOrderWarranty;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\LinkScopedNoteToRepairOrder;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent synthetic dataset for Core #337 owner acceptance on staging demo shops.
 * Marked with account_reference / email suffixes containing 337-ACC so re-runs update in place.
 * Never sends external SMS/email.
 *
 * @return array{scenarios: array<string, array{label: string, urls: list<string>, actions: list<string>}>}
 */
final class Seed337WorkspaceAcceptance
{
    public const MARKER = '337-ACC';

    public function __construct(
        private readonly UpsertDirectoryOrganization $organizations,
        private readonly UpsertDirectoryPerson $people,
        private readonly SyncRepairOrderWarranty $warranty,
        private readonly CreateScopedNote $notes,
        private readonly LinkScopedNoteToRepairOrder $linkNotes,
        private readonly ConversationRecorder $conversations,
        private readonly ConversationResolver $conversationResolver,
    ) {}

    /** @return array{scenarios: array<string, array{label: string, urls: list<string>, actions: list<string>}>} */
    public function handle(?User $actor = null): array
    {
        $actor ??= User::query()->where('is_master_admin', true)->orderBy('id')->first()
            ?? User::query()->orderBy('id')->first();

        return DB::transaction(function () use ($actor): array {
            // Drop corrupt Gate D probe overrides that used an invalid purpose string.
            RepairOrderContactOverride::query()
                ->whereNotIn('purpose', array_column(RoutingPurpose::cases(), 'value'))
                ->delete();

            $a = $this->scenarioWarrantyEngine($actor);
            $b = $this->scenarioReturningRetail($actor);
            $c = $this->scenarioDiagnosticNotes($actor);
            $d = $this->scenarioFleet($actor);
            $e = $this->scenarioDirectory($actor);

            return ['scenarios' => [
                'A' => $a,
                'B' => $b,
                'C' => $c,
                'D' => $d,
                'E' => $e,
            ]];
        });
    }

    /** @return array{label: string, urls: list<string>, actions: list<string>} */
    private function scenarioWarrantyEngine(?User $actor): array
    {
        $org = $this->organizations->handle([
            'name' => 'Premier Protect Warranty [337-ACC-A]',
            'kind' => 'warranty',
            'account_reference' => self::MARKER.'-A-ORG',
            'tags' => [self::MARKER, 'acceptance-a'],
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'claims', 'value' => '719-555-3371', 'is_primary' => true],
                ['channel' => 'email', 'label' => 'claims', 'value' => 'claims+337acca@example.test', 'is_primary' => true],
            ],
        ], DirectoryOrganization::query()->where('account_reference', self::MARKER.'-A-ORG')->first());

        $adjuster = $this->people->handle([
            'first_name' => 'Alex',
            'last_name' => 'Adjuster337A',
            'organization_id' => $org->id,
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'mobile', 'value' => '719-555-3372', 'is_primary' => true],
                ['channel' => 'email', 'label' => 'work', 'value' => 'alex.adjuster+337acca@example.test', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', 'alex.adjuster+337acca@example.test'))->first());

        $rep = $this->people->handle([
            'first_name' => 'Riley',
            'last_name' => 'Rep337A',
            'organization_id' => $org->id,
            'endpoints' => [
                ['channel' => 'email', 'label' => 'work', 'value' => 'riley.rep+337acca@example.test', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', 'riley.rep+337acca@example.test'))->first());

        $customer = $this->customer('Jordan', 'Tacoma337A', 'jordan.tacoma+337acca@example.test', '719-555-3373');
        // VINs are varchar(17); keep synthetic markers inside that length.
        $vehicle = $this->vehicle($customer, 2017, 'Toyota', 'Tacoma', '337ACC1', '1T337ACCATEST0001');

        $current = $this->repairOrder($customer, $vehicle, RepairOrderStatus::InProgress, '337-ACC-A engine replacement — editable', now()->subHours(2));
        $this->warranty->assign($current, (int) $org->id, 'PP-337-ENGINE-01', (int) $adjuster->id);

        $concern = $this->concern($current, 'Engine replacement (warranty)', RepairOrderConcernDisposition::Approved, 1, 'Internal knock; oil analysis pending.', 'Authorize short-block replacement under contract.');
        $this->line($current, $concern, RepairOrderLineType::Labor, 'Engine R&R labor (synthetic)', 185000);
        $supplemental = $this->concern($current, 'Supplemental labor discussion', RepairOrderConcernDisposition::Recommended, 2, 'Labor hours may exceed authorization.', 'Discuss with adjuster before proceeding.');
        $this->line($current, $supplemental, RepairOrderLineType::Labor, 'Supplemental diagnose/setup (synthetic)', 24000);

        if ($actor !== null) {
            // Recorded history only — never delivers externally.
            $this->conversations->recordRepairOrderEmail(
                $current,
                $actor,
                'claims+337acca@example.test',
                '[337-ACC-A] Outbound: claim PP-337-ENGINE-01 opened for short-block authorization.',
                OperationalCommunicationChannel::Email,
                [
                    'third_party' => true,
                    'organization_id' => $org->id,
                    'person_id' => $adjuster->id,
                    'synthetic' => true,
                    'acceptance_marker' => self::MARKER,
                ],
            );
            $this->conversations->recordAdvisorLog(
                $current,
                $actor,
                OperationalCommunicationChannel::Email,
                OperationalCommunicationDirection::Inbound,
                '[337-ACC-A] Inbound: claims desk requested oil analysis photos before approving supplemental labor.',
                [
                    'third_party' => true,
                    'organization_id' => $org->id,
                    'person_id' => $adjuster->id,
                    'repair_order_id' => $current->id,
                    'synthetic' => true,
                    'acceptance_marker' => self::MARKER,
                ],
            );
            $this->conversations->recordAdvisorLog(
                $current,
                $actor,
                OperationalCommunicationChannel::Phone,
                OperationalCommunicationDirection::Outbound,
                '[337-ACC-A] Phone with Alex Adjuster337A: reviewed knock complaint, pending oil analysis, claim PP-337-ENGINE-01.',
                [
                    'third_party' => true,
                    'organization_id' => $org->id,
                    'person_id' => $adjuster->id,
                    'repair_order_id' => $current->id,
                    'synthetic' => true,
                    'acceptance_marker' => self::MARKER,
                ],
            );
        }

        $prior = $this->repairOrder($customer, $vehicle, RepairOrderStatus::Closed, '337-ACC-A prior claim different number', now()->subMonths(8));
        $this->warranty->assign($prior, (int) $org->id, 'PP-337-PRIOR-88', null);
        $this->concern($prior, 'Water pump (prior warranty)', RepairOrderConcernDisposition::Approved, 1);

        return [
            'label' => 'Scenario A — Warranty engine replacement (2017 Tacoma)',
            'urls' => [
                '/app/repair-orders/'.$current->id,
                '/app/directory/organizations/'.$org->id,
            ],
            'actions' => [
                'Assign/change adjuster and claim #; Message/Call/Log activity; Correspondence',
                'Open Service History → Other (warranty) for prior claim PP-337-PRIOR-88',
                'Manage contacts; inspect Premier Protect reps Alex + Riley',
                'Review seeded inbound/outbound email + phone note on this RO and org correspondence',
            ],
        ];
    }

    /** @return array{label: string, urls: list<string>, actions: list<string>} */
    private function scenarioReturningRetail(?User $actor): array
    {
        $customer = $this->customer('Morgan', 'Retail337B', 'morgan.retail+337accb@example.test', '719-555-3374');
        $vehicle = $this->vehicle($customer, 2015, 'Honda', 'Civic', '337ACC2', '2H337ACCATEST0002');

        foreach ([
            ['summary' => 'Oil service', 'months' => 14, 'cents' => 8900],
            ['summary' => 'Brake flush', 'months' => 9, 'cents' => 14900],
            ['summary' => 'Battery test + cables', 'months' => 4, 'cents' => 22000],
        ] as $visit) {
            $prior = $this->repairOrder($customer, $vehicle, RepairOrderStatus::Closed, '337-ACC-B '.$visit['summary'], now()->subMonths($visit['months']));
            $c = $this->concern($prior, $visit['summary'], RepairOrderConcernDisposition::Approved, 1, 'Completed synthetic visit.', null);
            $this->line($prior, $c, RepairOrderLineType::Labor, $visit['summary'].' labor', $visit['cents']);
        }

        $deferredHost = $this->repairOrder($customer, $vehicle, RepairOrderStatus::Closed, '337-ACC-B deferred host visit', now()->subMonths(2));
        foreach ([
            ['summary' => 'Front struts (deferred)', 'cents' => 68000],
            ['summary' => 'Cabin filter (declined)', 'cents' => 4500, 'disposition' => RepairOrderConcernDisposition::Declined],
            ['summary' => 'Alignment after tires (deferred)', 'cents' => 12900],
        ] as $i => $item) {
            $c = $this->concern(
                $deferredHost,
                $item['summary'],
                $item['disposition'] ?? RepairOrderConcernDisposition::Deferred,
                $i + 1,
                'Finding recorded on prior visit.',
                'Recommend next visit.',
            );
            $this->line($deferredHost, $c, RepairOrderLineType::Labor, $item['summary'], $item['cents']);
        }

        $template = InspectionTemplate::query()->firstOrCreate(['name' => '337-ACC Multi-point']);
        Inspection::query()->firstOrCreate(
            ['repair_order_id' => $deferredHost->id, 'inspection_template_id' => $template->id],
            ['completed_at' => now()->subMonths(2)],
        );

        $current = $this->repairOrder($customer, $vehicle, RepairOrderStatus::Estimate, '337-ACC-B current — add deferred to estimate', now());
        $this->concern($current, 'Customer concern: noise over bumps', RepairOrderConcernDisposition::Recommended, 1);

        return [
            'label' => 'Scenario B — Returning retail with deferred services',
            'urls' => [
                '/app/repair-orders/'.$current->id,
            ],
            'actions' => [
                'Service History → Deferred: add front struts / alignment to this estimate',
                'Confirm declined cabin filter stays out; prior invoices in Repairs tab',
                'Inspections tab shows prior multi-point',
            ],
        ];
    }

    /** @return array{label: string, urls: list<string>, actions: list<string>} */
    private function scenarioDiagnosticNotes(?User $actor): array
    {
        $customer = $this->customer('Casey', 'Diag337C', 'casey.diag+337accc@example.test', '719-555-3375');
        $vehicle = $this->vehicle($customer, 2019, 'Ford', 'F-150', '337ACC3', '1F337ACCATEST0003');

        $pinned = $this->note($actor, $vehicle->id, '[337-ACC-C] PINNED: misfire on #5 — keep plug wires labeled.', pinned: true);
        $this->note($actor, $vehicle->id, '[337-ACC-C] Unresolved: intermittent P0305 after rain.');
        $resolved = $this->note($actor, $vehicle->id, '[337-ACC-C] Resolved: battery cable cleaned 2025.');
        $resolved->forceFill(['resolved_at' => now()->subDays(10)])->save();

        $current = $this->repairOrder($customer, $vehicle, RepairOrderStatus::InProgress, '337-ACC-C diagnostic — link notes from history', now());
        $this->concern($current, 'Check engine light / misfire', RepairOrderConcernDisposition::Recommended, 1, 'Scan pending.', null);
        $this->linkNotes->handle($pinned, $current, $actor, snapshot: false);

        return [
            'label' => 'Scenario C — Vehicle diagnostic notes',
            'urls' => [
                '/app/repair-orders/'.$current->id,
            ],
            'actions' => [
                'Service History → Vehicle notes: pinned + unresolved + resolved',
                'Create a new global note from the overlay and link to this RO',
                'Confirm pinned alert on the RO header',
            ],
        ];
    }

    /** @return array{label: string, urls: list<string>, actions: list<string>} */
    private function scenarioFleet(?User $actor): array
    {
        $customer = $this->businessCustomer(
            'Summit Fleet Solutions [337-ACC-D]',
            'ap+337accd@example.test',
            '719-555-3376',
            [
                'address_line_1' => '1200 Fleet Yard Rd',
                'city' => 'Colorado Springs',
                'state' => 'CO',
                'postal_code' => '80903',
            ],
        );
        $v1 = $this->vehicle($customer, 2021, 'Chevrolet', 'Express', 'FLT3371', '1G337ACCATEST0004');
        $v2 = $this->vehicle($customer, 2020, 'Chevrolet', 'Express', 'FLT3372', '1G337ACCATEST0005');

        $manager = $this->people->handle([
            'first_name' => 'Fran',
            'last_name' => 'FleetMgr337D',
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'mobile', 'value' => '719-555-3377', 'is_primary' => true],
                ['channel' => 'email', 'label' => 'work', 'value' => 'fran.mgr+337accd@example.test', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', 'fran.mgr+337accd@example.test'))->first());

        $ap = $this->people->handle([
            'first_name' => 'Pat',
            'last_name' => 'Billing337D',
            'endpoints' => [
                ['channel' => 'email', 'label' => 'ap', 'value' => 'ap.desk+337accd@example.test', 'is_primary' => true],
                ['channel' => 'phone', 'label' => 'desk', 'value' => '719-555-3382', 'is_primary' => false],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', 'ap.desk+337accd@example.test'))->first());

        $scheduler = $this->people->handle([
            'first_name' => 'Sam',
            'last_name' => 'Schedule337D',
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'desk', 'value' => '719-555-3378', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', '719-555-3378'))->first());

        $driver = $this->people->handle([
            'first_name' => 'Drew',
            'last_name' => 'Driver337D',
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'mobile', 'value' => '719-555-3379', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', '719-555-3379'))->first());

        $driverTwo = $this->people->handle([
            'first_name' => 'Kim',
            'last_name' => 'Driver337D2',
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'mobile', 'value' => '719-555-3383', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->whereHas('endpoints', fn ($q) => $q->where('value', '719-555-3383'))->first());

        $this->assignContact($customer, $manager, CustomerContactRole::Primary, null, true);
        $this->assignContact($customer, $manager, CustomerContactRole::AccountAdmin, null, true);
        $this->assignContact($customer, $manager, CustomerContactRole::RepairAuthorization, null, true);
        $this->assignContact($customer, $ap, CustomerContactRole::BillingAp, null, true);
        $this->assignContact($customer, $scheduler, CustomerContactRole::Scheduling, null, true);
        $this->assignContact($customer, $driver, CustomerContactRole::Driver, $v1->id, true);
        $this->assignContact($customer, $driverTwo, CustomerContactRole::Driver, $v2->id, true);

        $current = $this->repairOrder($customer, $v1, RepairOrderStatus::Estimate, '337-ACC-D fleet estimate — recipient overrides', now());
        $this->concern($current, 'Fleet PM package', RepairOrderConcernDisposition::Recommended, 1);
        RepairOrderContactOverride::query()->updateOrCreate(
            ['repair_order_id' => $current->id, 'purpose' => RoutingPurpose::Estimate->value],
            [
                'person_id' => $manager->id,
                'organization_id' => null,
                'endpoint_id' => $manager->endpoints()->value('id'),
                'set_by_user_id' => $actor?->id,
            ],
        );

        return [
            'label' => 'Scenario D — Commercial fleet business account',
            'urls' => [
                '/app/repair-orders/'.$current->id,
                '/app/customers/'.$customer->id,
            ],
            'actions' => [
                'Customer modal shows Business name Summit Fleet Solutions [337-ACC-D] (not First/Last)',
                'Manage contacts: primary/fleet admin, AP, dispatch, vehicle drivers',
                'RO recipient override for estimate → Fran FleetMgr',
            ],
        ];
    }

    /** @return array{label: string, urls: list<string>, actions: list<string>} */
    private function scenarioDirectory(?User $actor): array
    {
        $warranty = $this->organizations->handle([
            'name' => 'Directory Warranty Hub [337-ACC-E]',
            'kind' => 'warranty',
            'account_reference' => self::MARKER.'-E-WAR',
            'tags' => [self::MARKER, 'acceptance-e'],
            'endpoints' => [
                ['channel' => 'email', 'label' => 'shared', 'value' => 'shared+337acce@example.test', 'is_primary' => true],
                ['channel' => 'phone', 'label' => 'main', 'value' => '719-555-3380', 'is_primary' => true],
            ],
        ], DirectoryOrganization::query()->where('account_reference', self::MARKER.'-E-WAR')->first());

        $supplier = $this->organizations->handle([
            'name' => 'Parts Partner Supply [337-ACC-E]',
            'kind' => 'supplier',
            'account_reference' => self::MARKER.'-E-SUP',
            'tags' => [self::MARKER, 'acceptance-e'],
            'endpoints' => [
                ['channel' => 'email', 'label' => 'orders', 'value' => 'orders+337acce@example.test', 'is_primary' => true],
            ],
        ], DirectoryOrganization::query()->where('account_reference', self::MARKER.'-E-SUP')->first());

        $this->people->handle([
            'first_name' => 'Shared',
            'last_name' => 'Endpoint337E',
            'organization_id' => $warranty->id,
            'endpoints' => [
                ['channel' => 'email', 'label' => 'shared', 'value' => 'shared+337acce@example.test', 'is_primary' => true],
            ],
        ], DirectoryPerson::query()->where('last_name', 'Endpoint337E')->first());

        if ($actor !== null) {
            // Linked synthetic email on the warranty org thread (recorded only).
            $linkedCustomer = $this->customer('Dana', 'Dir337E', 'dana.dir+337acce@example.test', '719-555-3381');
            $linkedVehicle = $this->vehicle($linkedCustomer, 2018, 'Nissan', 'Rogue', '337ACCE', '5N337ACCATEST000E');
            $linkedRo = $this->repairOrder($linkedCustomer, $linkedVehicle, RepairOrderStatus::Closed, '337-ACC-E directory correspondence host', now()->subWeeks(3));
            $this->conversations->recordRepairOrderEmail(
                $linkedRo,
                $actor,
                'shared+337acce@example.test',
                '[337-ACC-E] Linked email to Directory Warranty Hub about parts authorization follow-up.',
                OperationalCommunicationChannel::Email,
                [
                    'third_party' => true,
                    'organization_id' => $warranty->id,
                    'synthetic' => true,
                    'acceptance_marker' => self::MARKER,
                ],
            );
            $this->conversations->recordOutboundSms(
                $linkedCustomer,
                $actor,
                '[337-ACC-E] Synthetic SMS about supplier ETA — recorded only, not delivered.',
                'SYN337ACCE0001',
                $linkedRo,
                [
                    'synthetic' => true,
                    'acceptance_marker' => self::MARKER,
                    'delivery_suppressed' => true,
                ],
            );
            // Unassigned / ambiguous contact surface: email conversation without a customer link beyond the address.
            $this->conversations->recordSystemEmail(
                $this->conversationResolver->forEmail('unassigned+337acce@example.test'),
                'unassigned+337acce@example.test',
                '[337-ACC-E] Unassigned inbound-looking synthetic note awaiting directory link.',
                [
                    'synthetic' => true,
                    'acceptance_marker' => self::MARKER,
                    'unassigned' => true,
                ],
            );
        }

        return [
            'label' => 'Scenario E — Communications directory search set',
            'urls' => [
                '/app/directory?q=337-ACC-E',
                '/app/directory/organizations/'.$warranty->id,
                '/app/directory/organizations/'.$supplier->id,
            ],
            'actions' => [
                'Search 337-ACC-E: warranty + supplier orgs',
                'Open shared+337acce@example.test as ambiguous/shared endpoint example',
                'Filter Organizations → Warranty',
                'Inspect linked email/SMS on Directory Warranty Hub and unassigned+337acce thread',
            ],
        ];
    }

    private function customer(string $first, string $last, string $email, string $phone, string $lastNameExtra = ''): Customer
    {
        $lastName = trim($last.' '.$lastNameExtra);

        return Customer::query()->updateOrCreate(
            ['email' => $email],
            [
                'identity_type' => CustomerIdentityType::Individual,
                'business_name' => null,
                'first_name' => $first,
                'last_name' => $lastName,
                'phone' => $phone,
                'contact_preference' => 'phone',
            ],
        );
    }

    /** @param  array<string, mixed>  $address */
    private function businessCustomer(string $businessName, string $email, string $phone, array $address = []): Customer
    {
        return Customer::query()->updateOrCreate(
            ['email' => $email],
            array_merge([
                'identity_type' => CustomerIdentityType::Business,
                'business_name' => $businessName,
                'first_name' => '',
                'last_name' => $businessName,
                'phone' => $phone,
                'contact_preference' => 'email',
            ], $address),
        );
    }

    private function vehicle(Customer $customer, int $year, string $make, string $model, string $plate, string $vin): Vehicle
    {
        return Vehicle::query()->updateOrCreate(
            ['vin' => $vin],
            [
                'customer_id' => $customer->id,
                'year' => $year,
                'make' => $make,
                'model' => $model,
                'plate' => $plate,
            ],
        );
    }

    private function repairOrder(Customer $customer, Vehicle $vehicle, RepairOrderStatus $status, string $summary, $openedAt): RepairOrder
    {
        $existing = RepairOrder::query()
            ->where('customer_id', $customer->id)
            ->where('vehicle_id', $vehicle->id)
            ->where('concern_summary', $summary)
            ->first();

        if ($existing) {
            $existing->forceFill([
                'status' => $status,
                'opened_at' => $openedAt,
            ])->save();

            return $existing->refresh();
        }

        return RepairOrder::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => $status,
            'concern_summary' => $summary,
            'opened_at' => $openedAt,
        ]);
    }

    private function concern(
        RepairOrder $ro,
        string $summary,
        RepairOrderConcernDisposition $disposition,
        int $position,
        ?string $findings = null,
        ?string $recommendation = null,
    ): RepairOrderConcern {
        return RepairOrderConcern::query()->updateOrCreate(
            ['repair_order_id' => $ro->id, 'summary' => $summary],
            [
                'verified_findings' => $findings,
                'recommendation' => $recommendation,
                'disposition' => $disposition,
                'position' => $position,
            ],
        );
    }

    private function line(RepairOrder $ro, RepairOrderConcern $concern, RepairOrderLineType $type, string $description, int $cents): RepairOrderLine
    {
        return RepairOrderLine::query()->updateOrCreate(
            [
                'repair_order_id' => $ro->id,
                'repair_order_concern_id' => $concern->id,
                'description' => $description,
            ],
            [
                'type' => $type,
                'quantity' => '1.00',
                'unit_price_cents' => $cents,
                'subtotal_cents' => $cents,
                'tax_cents' => 0,
                'shop_fee_cents' => 0,
                'total_cents' => $cents,
            ],
        );
    }

    private function assignContact(Customer $customer, DirectoryPerson $person, CustomerContactRole $role, ?int $vehicleId, bool $isDefault): void
    {
        CustomerContactAssignment::query()->updateOrCreate(
            [
                'customer_id' => $customer->id,
                'person_id' => $person->id,
                'role' => $role->value,
                'vehicle_id' => $vehicleId,
            ],
            ['is_default' => $isDefault],
        );
    }

    private function note(?User $actor, int $vehicleId, string $body, bool $pinned = false): ScopedNote
    {
        $existing = ScopedNote::query()
            ->where('scope_type', ScopedNoteScope::Vehicle->value)
            ->where('scope_id', $vehicleId)
            ->where('body', $body)
            ->first();

        if ($existing) {
            $existing->forceFill(['pinned' => $pinned, 'resolved_at' => null])->save();

            return $existing->refresh();
        }

        return $this->notes->handle($actor, ScopedNoteScope::Vehicle, $vehicleId, $body, pinned: $pinned);
    }
}
