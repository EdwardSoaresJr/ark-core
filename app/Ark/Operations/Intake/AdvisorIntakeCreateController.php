<?php

namespace App\Ark\Operations\Intake;

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerSearchQuery;
use App\Ark\Operations\Encounters\EncounterSource;
use App\Ark\Operations\Intake\IntakeWorkspaceSession;
use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadContactNameParser;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\PriorVisitMentionProjection;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderMention;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdvisorIntakeCreateController
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($redirect = IntakeWorkspaceSession::ensureOnRequest($request)) {
            return $redirect;
        }

        $searchQuery = trim((string) $request->query('q', ''));
        $prefillPhone = $this->prefillPhoneFromRequest($request);
        $lead = $request->integer('lead_id')
            ? Lead::query()->find($request->integer('lead_id'))
            : null;

        if ($prefillPhone === '' && $lead !== null && filled($lead->contact_phone)) {
            $prefillPhone = PhoneNumber::display((string) $lead->contact_phone)
                ?? (string) $lead->contact_phone;
        }

        if ($lead !== null && $searchQuery === '' && filled($lead->contact_name)) {
            $searchQuery = trim((string) $lead->contact_name);
        }

        $customerId = $request->integer('customer_id') ?: null;
        $vehicleId = $request->integer('vehicle_id') ?: null;
        $forceVehicleStep = $request->boolean('select_vehicle');

        $customer = $customerId
            ? Customer::query()->with([
                'vehicles' => fn ($q) => $q->orderByDesc('id'),
                'vehicles.repairOrders' => fn ($q) => $q
                    ->whereIn('status', RepairOrderStatus::operationalQueueValues())
                    ->latest()
                    ->limit(1),
            ])->find($customerId)
            : null;

        $searchCustomers = $searchQuery !== '' && $customer === null
            ? CustomerSearchQuery::matching($searchQuery)
            : collect();

        $intakeStep = 'customer';
        $selectedVehicle = null;
        $lastVisitVehicle = null;

        if ($customer) {
            if ($forceVehicleStep) {
                $intakeStep = 'vehicle';
                $selectedVehicle = null;
                $vehicleId = null;
            } elseif ($vehicleId) {
                $selectedVehicle = $customer->vehicles->firstWhere('id', $vehicleId);

                if ($selectedVehicle !== null) {
                    $intakeStep = 'open';
                } else {
                    $vehicleId = null;
                    $intakeStep = 'vehicle';
                }
            } else {
                $intakeStep = 'vehicle';
            }

            if ($intakeStep === 'vehicle' && $customer->vehicles->count() > 1) {
                $lastVisitVehicle = $this->lastVisitVehicleFor($customer);
            }
        }

        $initialVisitReason = trim((string) old('visit_reason', ''));

        if ($initialVisitReason === '') {
            $initialVisitReason = trim((string) $request->query('concern', ''));
        }

        if ($initialVisitReason === '' && $lead !== null) {
            $initialVisitReason = trim((string) $lead->concern);
        }

        $sourceRepairOrder = $customer !== null && $selectedVehicle !== null && $request->integer('source_repair_order_id')
            ? RepairOrder::query()
                ->whereKey($request->integer('source_repair_order_id'))
                ->where('customer_id', $customer->id)
                ->where('vehicle_id', $selectedVehicle->id)
                ->first()
            : null;

        if ($sourceRepairOrder !== null && (int) $sourceRepairOrder->repair_order_id > 0) {
            $sourceNumber = (int) $sourceRepairOrder->repair_order_id;

            if (! in_array($sourceNumber, RepairOrderMention::numbersIn($initialVisitReason), true)) {
                $sourceReference = 'Previous RO: '.RepairOrderMention::token($sourceNumber);
                $initialVisitReason = trim(implode("\n", array_filter([
                    $initialVisitReason,
                    $sourceReference,
                ])));
            }
        }

        $leadContactNames = $this->leadContactNamesFromRequest($request, $lead);
        $leadLastNameOptional = LeadContactNameParser::allowsOptionalLastName($lead)
            || ($leadContactNames['first_name'] !== '' && $leadContactNames['last_name'] === '');
        $leadReferralSource = $lead?->source === LeadSource::Website
            ? EncounterSource::Website->value
            : '';
        $appointment = $request->integer('appointment_id')
            ? Appointment::query()->with(['customer', 'vehicle', 'serviceTruck', 'workstation', 'technician', 'advisor'])->find($request->integer('appointment_id'))
            : null;

        return view('operations.intake.create', [
            'intakeWorkspaceParams' => IntakeWorkspaceSession::paramsFromRequest($request),
            'searchQuery' => $searchQuery,
            'prefillPhone' => $prefillPhone,
            'searchCustomers' => $searchCustomers,
            'customer' => $customer,
            'selectedVehicleId' => $vehicleId,
            'selectedVehicle' => $selectedVehicle,
            'intakeStep' => $intakeStep,
            'customerTypes' => \App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog::selectableForCustomers(ShopSettings::current()),
            'referralSources' => EncounterSource::options(),
            'initialVisitReason' => $initialVisitReason,
            'priorVisitMentions' => PriorVisitMentionProjection::for(
                $customer?->id,
                null,
                $selectedVehicle?->id,
            ),
            'lastVisitVehicle' => $lastVisitVehicle,
            'lead' => $lead,
            'leadContactNames' => $leadContactNames,
            'leadLastNameOptional' => $leadLastNameOptional,
            'leadReferralSource' => $leadReferralSource,
            'appointment' => $appointment,
        ]);
    }

    private function prefillPhoneFromRequest(Request $request): string
    {
        if ($request->integer('customer_id')) {
            return '';
        }

        $phone = trim((string) $request->query('phone', ''));

        if ($phone === '') {
            return '';
        }

        $normalized = PhoneNumber::normalize($phone);

        return PhoneNumber::display($normalized) ?? $phone;
    }

    /**
     * @return array{first_name: string, last_name: string}
     */
    private function leadContactNamesFromRequest(Request $request, ?Lead $lead): array
    {
        $fromLead = $lead !== null
            ? LeadContactNameParser::split($lead->contact_name)
            : ['first_name' => '', 'last_name' => ''];

        if ($lead !== null) {
            $metadata = is_array($lead->metadata) ? $lead->metadata : [];
            if ($fromLead['first_name'] === '') {
                $fromLead['first_name'] = trim((string) ($metadata['first_name'] ?? $metadata['contact_first_name'] ?? ''));
            }
            if ($fromLead['last_name'] === '') {
                $fromLead['last_name'] = trim((string) ($metadata['last_name'] ?? $metadata['contact_last_name'] ?? ''));
            }
        }

        // Query-string parts (IntakeEntryQuery) are a resilient fallback when Alpine
        // loses Blade-initialized state the same way phone survives via ?phone=.
        $fromQuery = [
            'first_name' => trim((string) $request->query('first_name', '')),
            'last_name' => trim((string) $request->query('last_name', '')),
        ];

        return [
            'first_name' => $fromLead['first_name'] !== '' ? $fromLead['first_name'] : $fromQuery['first_name'],
            'last_name' => $fromLead['last_name'] !== '' ? $fromLead['last_name'] : $fromQuery['last_name'],
        ];
    }

    private function lastVisitVehicleFor(Customer $customer): ?Vehicle
    {
        $lastVehicleId = RepairOrder::query()
            ->where('customer_id', $customer->id)
            ->whereNotNull('vehicle_id')
            ->latest('id')
            ->value('vehicle_id');

        if ($lastVehicleId === null) {
            return null;
        }

        return $customer->vehicles->firstWhere('id', $lastVehicleId);
    }
}
