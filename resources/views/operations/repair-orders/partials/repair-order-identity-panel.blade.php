@php
    use App\Ark\Operations\RepairOrders\RepairOrderVisitMode;
    use App\Ark\Runtime\Authorization\ArkCapability;

    $identity = $identity ?? App\Ark\Operations\RepairOrders\OperationalIdentityPresenter::forRepairOrder($repairOrder);
    $visitMode = RepairOrderVisitMode::fromRepairOrder($repairOrder);
    $mileageLineLabels = ['Mileage', 'Mileage In', 'Mileage Out', 'Mileage in', 'Mileage out'];
    $user = auth()->user();
    $showMileageInlineEditor = (bool) $user?->can(ArkCapability::RepairOrdersManage->value) && ($mileageEditable ?? true);
    // Identity stays editable after close - same posture as mileage. Visit posture stays open-RO only.
    $canEditCustomer = (bool) $user?->can(ArkCapability::CustomersManage->value);
    $canEditVehicle = (bool) $user?->can(ArkCapability::VehiclesManage->value);
    $canEditVisitPosture = ! $repairOrder->isTerminal()
        && (bool) $user?->can(ArkCapability::RepairOrdersManage->value);
    $customerProfileHref = route('operations.customers.show', $repairOrder->customer);
    $scheduleFromRoHref = \App\Ark\Operations\OperationsFeatures::appointmentsEnabled()
        ? \App\Ark\Operations\Appointments\ScheduleUrl::to([
            'repair_order' => $repairOrder->id,
        ])
        : null;
    $newRoFromExistingHref = $user?->can(ArkCapability::RepairOrdersManage->value)
        ? route('operations.intake.create', array_filter([
            'customer_id' => $repairOrder->customer_id,
            'vehicle_id' => $repairOrder->vehicle_id ?: null,
            'source_repair_order_id' => $repairOrder->id,
        ]))
        : null;
    $vehicleProfileHref = route('operations.customers.show', [
        'customer' => $repairOrder->customer,
        'vehicle' => $repairOrder->vehicle_id,
    ]);
    $customer = $repairOrder->customer;
    $vehicle = $repairOrder->vehicle;
    $customerType = $identity['customer']['type'] ?? ($canEditCustomer ? ($customer->customer_type ?: 'Retail') : 'Retail');
    $vehicleLines = collect($identity['vehicle']['lines'])
        ->reject(fn (array $line): bool => in_array($line['label'], $mileageLineLabels, true));
    $statusSelectShown = isset($visitCommands)
        && ! $repairOrder->isTerminal()
        && (bool) $user?->canAny([ArkCapability::RepairOrdersManage->value, ArkCapability::RepairOrdersLifecycle->value]);
    $visitLines = collect($identity['visit']['lines'])
        ->reject(fn (array $line): bool => $showMileageInlineEditor && in_array($line['label'], $mileageLineLabels, true))
        ->reject(fn (array $line): bool => $line['label'] === 'Status');
    $arrivalPosture = isset($visitCommands) && \App\Ark\Operations\OperationsFeatures::appointmentsEnabled()
        ? app(\App\Ark\Operations\Appointments\ArrivalPostureProjection::class)->forRepairOrder($repairOrder)
        : null;
    $customerNotes = trim($customer->notes ?? '');

    // Workspace extras (Core #337): service history, warranty, customer contacts.
    $canManageRepairOrder = (bool) $user?->can(ArkCapability::RepairOrdersManage->value);
    $canManageContacts = (bool) $user?->can(ArkCapability::CustomersManage->value);
    $canUseDirectory = (bool) $user?->can(ArkCapability::DirectoryManage->value);
    $serviceHistory = \App\Ark\Operations\RepairOrders\Workspace\RepairOrderServiceHistoryPresenter::history($repairOrder);
    $visitParties = \App\Ark\Operations\RepairOrders\Workspace\RepairOrderServiceHistoryPresenter::visit($repairOrder);
    $contactSummary = \App\Ark\Operations\RepairOrders\Workspace\RepairOrderServiceHistoryPresenter::contacts($repairOrder);
    $openOverlay = fn (string $name, array $detail = []): string => "window.dispatchEvent(new CustomEvent('ark-ro-overlay', { detail: ".json_encode(['name' => $name] + $detail, JSON_HEX_APOS | JSON_HEX_QUOT)." }))";
    $adaptiveHeader = (bool) ($adaptiveHeader ?? false);
@endphp

{{-- Worksheet continuity replaces this card by its id. --}}
<div class="card mb-3" id="ro-identity-band" data-identity-band @if ($adaptiveHeader) data-identity-adaptive @endif>
    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2" data-identity-band-summary @if ($adaptiveHeader) hidden @endif>
        <span class="small text-secondary">Customer, vehicle, visit, and service history stay available here.</span>
        <button
            type="button"
            class="btn btn-sm"
            data-bs-toggle="collapse"
            data-bs-target="#ro-identity-details"
            aria-expanded="false"
            aria-controls="ro-identity-details"
        >Show details</button>
    </div>
    <div @class(['collapse' => ! $adaptiveHeader]) id="ro-identity-details">
    <div class="row g-0 ark-identity-panel">
        <section class="col-12 col-md-6 col-lg-3 px-2 py-1 px-md-3 py-md-2 min-w-0" data-identity-present="customer" aria-labelledby="ro-identity-customer-heading">
            <h3 class="subheader mb-0" id="ro-identity-customer-heading">Customer</h3>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if ($canEditCustomer)
                    <button
                        type="button"
                        class="btn btn-link p-0 fw-bold text-reset text-start"
                        title="Open to Edit Customer"
                        data-identity-edit="customer"
                        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'customer-identity', invokeEl: $event.currentTarget } }))"
                    >
                        {{ $identity['customer']['title'] }}
                    </button>
                @else
                    <a href="{{ $customerProfileHref }}" class="fw-bold">{{ $identity['customer']['title'] }}</a>
                @endif
                <span class="d-inline-flex align-items-center gap-1">
                    @if ($customer->isBusiness())
                        <span class="badge bg-azure-lt">Business</span>
                    @endif
                    <span class="badge bg-secondary-lt">{{ $customerType }}</span>
                    @if ($canEditCustomer)
                        <x-operations.help-tip
                            text="Billing class sets default scope billing and standing discounts. Customer type (Individual vs Business) is separate and does not change pricing by itself."
                            label="Billing Class Help"
                        />
                    @endif
                </span>
            </div>
            <div class="d-flex flex-wrap gap-2 small mt-1" data-ro-customer-actions>
                @php
                    $customerPhoneHref = collect($identity['customer']['lines'])->firstWhere('label', 'Phone')['href'] ?? null;
                @endphp
                @if (filled($customerPhoneHref))
                    <a href="{{ $customerPhoneHref }}">Call</a>
                @endif
                <a href="#communication-rail">Message</a>
                @if ($scheduleFromRoHref)
                    <a href="{{ $scheduleFromRoHref }}">Schedule Follow-Up</a>
                @endif
                @if ($newRoFromExistingHref)
                    <a href="{{ $newRoFromExistingHref }}" title="Open Another Repair Order for This Customer and Vehicle">Create RO</a>
                @endif
            </div>

            <div class="small mt-1 d-flex flex-wrap align-items-center gap-2" data-customer-contacts>
                <span class="text-secondary">Contacts:</span>
                <span class="fw-medium">{{ $contactSummary['count'] > 0 ? $contactSummary['count'].' assigned' : 'Customer record only' }}</span>
                @if ($canManageContacts)
                    <button type="button" class="btn btn-link btn-sm p-0" data-ro-contacts-manage @click="{{ $openOverlay('contacts') }}">Manage</button>
                @endif
            </div>

            @if ($canEditCustomer ? $customer->identityPressure()->showsChip() : $repairOrder->customerIdentityPressure()->showsChip())
                <div class="mt-1">
                    @include('operations.repair-orders.partials.repair-order-customer-identity-pressure', [
                        'repairOrder' => $canEditCustomer ? null : $repairOrder,
                        'customer' => $customer,
                        'showMissingFields' => true,
                        'ui' => 'tabler',
                    ])
                </div>
            @endif

            <dl class="row g-0 small mt-1 mb-0">
                @foreach ($identity['customer']['lines'] as $line)
                    <dt class="col-4 text-secondary fw-normal">{{ $line['label'] }}</dt>
                    <dd class="col-8 mb-0 fw-medium text-break">
                        @if ($line['href'] ?? null)
                            @if (str_starts_with((string) $line['href'], 'mailto:') && str_contains((string) $line['value'], '@'))
                                <a href="{{ $line['href'] }}" class="text-reset">{{ \Illuminate\Support\Str::before($line['value'], '@') }}<wbr>{{ '@'.\Illuminate\Support\Str::after($line['value'], '@') }}</a>
                            @else
                                <a href="{{ $line['href'] }}" class="text-reset">{{ $line['value'] }}</a>
                            @endif
                            @if (! $canEditCustomer && filled($line['secondary_value'] ?? null))
                                <span class="d-block">{{ $line['secondary_value'] }}</span>
                            @endif
                        @else
                            <span class="d-block">{{ $line['value'] }}</span>
                            @if (filled($line['secondary_value'] ?? null))
                                <span class="d-block">{{ $line['secondary_value'] }}</span>
                            @endif
                        @endif
                    </dd>
                @endforeach
            </dl>
        </section>

        <section class="col-12 col-md-6 col-lg-3 px-2 py-1 px-md-3 py-md-2 min-w-0" data-identity-present="vehicle" aria-labelledby="ro-identity-vehicle-heading">
            <h3 class="subheader mb-0" id="ro-identity-vehicle-heading">Vehicle</h3>
            @if ($canEditVehicle)
                <button
                    type="button"
                    class="btn btn-link p-0 fw-bold text-reset text-start"
                    title="Open to Edit Vehicle"
                    data-identity-edit="vehicle"
                    @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'vehicle-identity', invokeEl: $event.currentTarget } }))"
                >
                    {{ $identity['vehicle']['title'] }}
                </button>

                @include('operations.repair-orders.partials.repair-order-vehicle-change', [
                    'repairOrder' => $repairOrder,
                ])
            @else
                <a href="{{ $vehicleProfileHref }}" class="fw-bold d-block">{{ $identity['vehicle']['title'] }}</a>
            @endif

            @if (filled($identity['vehicle']['subtitle'] ?? null))
                <div class="small text-secondary mt-1">{{ $identity['vehicle']['subtitle'] }}</div>
            @endif

            @if ($canEditVehicle ? ! filled($vehicle->authoritativeVin()) : $repairOrder->vehicleIdentityPressure()->showsChip())
                <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                    @include('operations.repair-orders.partials.repair-order-vehicle-identity-pressure-chip', [
                        'repairOrder' => $repairOrder,
                        'ui' => 'tabler',
                    ])
                    @if (! $canEditVehicle && ($vehicleIdentityHint = $repairOrder->vehicleIdentityPressureHint()))
                        <span class="small text-warning">{{ $vehicleIdentityHint }}</span>
                    @endif
                </div>
            @endif

            <dl class="row g-0 small mt-1 mb-0">
                @foreach ($vehicleLines as $line)
                    <dt class="col-4 text-secondary fw-normal">{{ $line['label'] }}</dt>
                    <dd class="col-8 mb-0 fw-medium text-break">
                        @if ($line['label'] === 'VIN')
                            <x-tabler.vin-display :vin="$line['value']" />
                        @else
                            {{ $line['value'] }}
                        @endif
                    </dd>
                @endforeach
            </dl>
        </section>

        <section class="col-12 col-md-6 col-lg-3 px-2 py-1 px-md-3 py-md-2 min-w-0 ark-identity-panel__visit" data-identity-present="visit" aria-labelledby="ro-identity-visit-heading">
            <h3 class="subheader mb-0" id="ro-identity-visit-heading">Visit and assignment</h3>
            <div class="ark-ro-visit">
                {{-- On the RO editor (with visit commands) the top bar carries the RO number and Visit actions. --}}
                @unless (isset($visitCommands))
                    <div class="d-flex flex-wrap align-items-center gap-2 min-w-0 mb-1" data-ro-visit-heading>
                        <h2 class="page-title mb-0 text-nowrap" data-ro-number>RO #{{ $repairOrder->repair_order_id }}</h2>
                        <span class="badge bg-secondary-lt" data-ro-status>{{ $repairOrder->statusDisplayLabel() }}</span>
                    </div>
                @endunless

                {{-- One labeled column: Status/Technician (toolbar) then Visit Type/Billing/Mileage. --}}
                <div class="min-w-0 ark-ro-visit__details">
                    @isset($visitCommands)
                        @include('operations.repair-orders.partials.repair-order-visit-commands', $visitCommands)
                    @endisset

                    <dl class="row g-0 small mb-0 ark-ro-visit__facts">
                        @php
                            $visitDue = $repairOrder->operationalCommitments()->open()->orderBy('due_at')->orderBy('id')->first();
                            $visitDueLabel = $visitDue?->due_at
                                ? $visitDue->due_at->timezone(config('app.display_timezone'))->format('M j, g:i A')
                                : 'No due time';
                        @endphp
                        <dt class="col-4 text-secondary fw-normal">Due</dt>
                        <dd class="col-8 fw-medium" data-identity-present="due">{{ $visitDueLabel }}</dd>
                        <dt class="col-4 text-secondary fw-normal">Visit Type</dt>
                        <dd class="col-8 fw-medium" data-identity-present="visit-posture">
                            @if ($canEditVisitPosture)
                                <button
                                    type="button"
                                    class="ark-visit-inline-trigger fw-medium"
                                    title="Open to Edit Visit Type"
                                    @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'visit-posture', invokeEl: $event.currentTarget } }))"
                                ><span class="ark-visit-inline-value">{{ $visitMode?->label() ?? 'Not set' }}</span></button>
                            @else
                                {{ $visitMode?->label() ?? 'Not set' }}
                            @endif
                        </dd>
                        @if ($showMileageInlineEditor)
                            @include('operations.repair-orders.partials.repair-order-mileage-inline', [
                                'repairOrder' => $repairOrder,
                                'estimateVersion' => $estimateVersion,
                                'mileageInlineAsFacts' => true,
                            ])
                        @endif
                        @foreach ($visitLines as $line)
                            {{-- The presenter's "Advisor" is who last prepared the estimate (RepairOrder::serviceAdvisorName); documents keep their own label. --}}
                            <dt class="col-4 text-secondary fw-normal">{{ $line['label'] === 'Advisor' ? 'Estimate by' : $line['label'] }}</dt>
                            <dd class="col-8 fw-medium text-break">{{ $line['value'] }}</dd>
                        @endforeach
                        @if ($arrivalPosture?->present)
                            <dt class="col-4 text-secondary fw-normal">Appointment</dt>
                            <dd
                                class="col-8 fw-medium"
                                data-arrival-posture="{{ $arrivalPosture->posture }}"
                                @if (filled($arrivalPosture->subtitle)) title="{{ $arrivalPosture->subtitle }}" @endif
                            >
                                @if ($arrivalPosture->appointmentUrl)
                                    <a href="{{ $arrivalPosture->appointmentUrl }}">{{ $arrivalPosture->headline }}</a>
                                @else
                                    {{ $arrivalPosture->headline }}
                                @endif
                                @if (filled($arrivalPosture->whenLabel))
                                    <span class="text-secondary">· {{ $arrivalPosture->whenLabel }}</span>
                                @endif
                            </dd>
                        @endif
                    </dl>

                    @include('operations.repair-orders.partials.repair-order-identity-warranty', [
                        'repairOrder' => $repairOrder,
                        'visitParties' => $visitParties,
                        'canManageRepairOrder' => $canManageRepairOrder,
                        'canUseDirectory' => $canUseDirectory,
                        'openOverlay' => $openOverlay,
                    ])

                    @if ($repairOrder->partsPressure()->showsChip())
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                            @include('operations.repair-orders.partials.repair-order-parts-pressure-chip', [
                                'repairOrder' => $repairOrder,
                                'ui' => 'tabler',
                            ])
                            @if ($partsPressureSummary = $repairOrder->partsPressureSummary())
                                <span class="small text-warning">{{ $partsPressureSummary }}</span>
                            @endif
                        </div>
                    @endif

                    @if (filled($identity['visit']['posture'] ?? null))
                        <div class="small fw-bold text-primary mt-1">{{ $identity['visit']['posture'] }}</div>
                    @endif
                </div>
            </div>
        </section>

        <section class="col-12 col-md-6 col-lg-3 px-2 py-1 px-md-3 py-md-2 min-w-0" data-identity-present="service-history" aria-labelledby="ro-identity-history-heading">
            <h3 class="subheader mb-0" id="ro-identity-history-heading">Service History</h3>
            @if (! $serviceHistory['has_vehicle'])
                <p class="small text-secondary mb-0">Add a vehicle to see its service history.</p>
            @else
                @php
                    $historyCounts = $serviceHistory['counts'];
                    // Mirror every history-overlay tab, including Warranty history.
                    $historyRows = [
                        ['tab' => 'repairs', 'label' => 'Previous Repairs', 'count' => $historyCounts['repairs']],
                        ['tab' => 'deferred', 'label' => 'Deferred Services', 'count' => $historyCounts['deferred']],
                        ['tab' => 'notes', 'label' => 'Vehicle Notes', 'count' => $historyCounts['notes']],
                        ['tab' => 'inspections', 'label' => 'Inspections', 'count' => $historyCounts['inspections']],
                        ['tab' => 'other', 'label' => 'Warranty History', 'count' => $historyCounts['warranty']],
                    ];
                @endphp
                <dl class="row g-0 small mt-1 mb-1" data-service-history-counts>
                    @foreach ($historyRows as $historyRow)
                        <dt class="col-8 text-secondary fw-normal">{{ $historyRow['label'] }}</dt>
                        <dd class="col-4 mb-0 fw-medium text-end">
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0 fw-bold"
                                data-history-open="{{ $historyRow['tab'] }}"
                                data-history-count="{{ $historyRow['count'] }}"
                                title="Open {{ strtolower($historyRow['label']) }}"
                                @click="{{ $openOverlay('history', ['tab' => $historyRow['tab']]) }}"
                            >{{ $historyRow['count'] }}</button>
                        </dd>
                    @endforeach
                </dl>
                @if ($historyCounts['pinned_notes'] > 0)
                    <div class="small text-warning mb-1" data-history-pinned>{{ $historyCounts['pinned_notes'] }} pinned {{ $historyCounts['pinned_notes'] === 1 ? 'note' : 'notes' }}</div>
                @endif
                <button type="button" class="btn btn-sm" data-history-open="repairs" @click="{{ $openOverlay('history', ['tab' =>'repairs']) }}">View Full History</button>
            @endif
        </section>
    </div>

    @if ($customerNotes !== '')
        @include('operations.repair-orders.partials.repair-order-customer-notes-band', [
            'repairOrder' => $repairOrder,
        ])
    @elseif ($adaptiveHeader)
        <div class="card-footer py-2" data-customer-notes-band data-identity-present="customer-notes">
            <span class="subheader text-warning">Customer notes</span>
            <span class="small text-secondary">No customer notes recorded</span>
        </div>
    @endif
    @include('operations.scoped-notes.partials.pinned-alerts', ['repairOrder' => $repairOrder])
    </div>
</div>
