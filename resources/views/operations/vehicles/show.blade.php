<x-operations.app :title="$vehicle->operational_identity" ui="tabler">
    @php
        $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
        $engineLabel = $vehicle->engine_display ?: ($vehicle->engine ?: null);
        $trimLabel = $vehicle->trim ?: null;
        $plateLabel = trim(($vehicle->plate ?: '').($vehicle->plate_state ? ' / '.$vehicle->plate_state : ''));
        $tabs = [
            'overview' => ['label' => 'Overview', 'count' => null],
            'history' => ['label' => 'Service history', 'count' => $serviceHistory->count() ?: null],
            'inspections' => ['label' => 'Inspections', 'count' => $inspectionRepairOrders->count() ?: null],
            'recommendations' => ['label' => 'Recommendations', 'count' => ($recommendations['open_count'] ?? 0) ?: null],
            'documents' => ['label' => 'Documents', 'count' => $vehicleDocuments->count() ?: null],
        ];
        $deferredTotalCents = (int) $deferredConcerns->sum('amount_cents') + (int) ($recommendations['estimated_cents'] ?? 0);
    @endphp

    <x-tabler.page
        layout="fluid"
        :title="$vehicle->operational_identity"
        :breadcrumbs="[
            ['label' => 'Vehicles', 'url' => route('operations.vehicles.search')],
            ...($customer ? [['label' => $customer->name, 'url' => route('operations.customers.show', $customer)]] : []),
        ]"
        actions-label="Vehicle Commands"
    >
        <x-slot:actions>
            @if ($customer && filled($customer->phone))
                @php($callHref = \App\Ark\Operations\PhoneNumber::telUri($customer->phone))
                @if ($callHref)
                    <x-tabler.page-action :href="$callHref" icon="phone" label="Call Owner" />
                @endif
            @endif
            @if ($customer && \App\Ark\Operations\OperationsFeatures::appointmentsEnabled())
                <x-tabler.page-action
                    :href="\App\Ark\Operations\Appointments\ScheduleUrl::to([
                        'customer' => $customer->id,
                        'vehicle' => $vehicle->id,
                    ])"
                    icon="calendar"
                    label="Schedule"
                />
            @endif
            @can(App\Ark\Runtime\Authorization\ArkCapability::VehiclesManage->value)
                @if ($customer)
                    <x-tabler.page-action
                        :href="route('operations.customers.show', [
                            'customer' => $customer,
                            'vehicle' => $vehicle->id,
                            'tab' => 'vehicles',
                            'edit' => 1,
                        ])"
                        icon="pencil"
                        label="Edit Vehicle"
                    />
                @endif
            @endcan
            @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
                <x-tabler.page-action
                    :href="route('operations.intake.create', array_filter([
                        'customer_id' => $customer?->id,
                        'vehicle_id' => $vehicle->id,
                    ]))"
                    icon="plus"
                    label="Create RO"
                    primary
                />
            @endcan
        </x-slot:actions>

        <div x-data="{ tab: @js($initialTab), selectTab(name) { this.tab = name } }" data-ark-vehicle>
            <header class="ark-vehicle-header">
                <div class="ark-vehicle-header__copy">
                    <a href="{{ route('operations.vehicles.search') }}" class="ark-vehicle-header__back">
                        <x-tabler.icon name="arrow-left" />
                        Vehicles
                    </a>
                    <p class="ark-vehicle-header__shop">{{ $shopName }}</p>
                    <h1 class="ark-vehicle-header__title">{{ $vehicle->operational_identity }}</h1>
                    <div class="ark-vehicle-header__meta">
                        @if ($customer)
                            <a href="{{ route('operations.customers.show', $customer) }}">{{ $customer->name }}</a>
                        @else
                            <span>Owner not linked</span>
                        @endif
                        @if ($trimLabel)
                            <span>{{ $trimLabel }}</span>
                        @endif
                        @if ($engineLabel)
                            <span>{{ $engineLabel }}</span>
                        @endif
                        @if ($latestMileage)
                            <span>{{ number_format($latestMileage) }} mi</span>
                        @else
                            <span>Mileage not recorded</span>
                        @endif
                        @if ($plateLabel !== '')
                            <span>{{ $plateLabel }}</span>
                        @endif
                    </div>
                </div>
                <div class="ark-vehicle-header__actions">
                    @can(App\Ark\Runtime\Authorization\ArkCapability::VehiclesManage->value)
                        @if ($customer)
                            <a
                                href="{{ route('operations.customers.show', [
                                    'customer' => $customer,
                                    'vehicle' => $vehicle->id,
                                    'tab' => 'vehicles',
                                    'edit' => 1,
                                ]) }}"
                                class="btn btn-outline-secondary"
                            >
                                <x-tabler.icon name="pencil" />
                                Edit Vehicle
                            </a>
                        @endif
                    @endcan
                    @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
                        <a
                            href="{{ route('operations.intake.create', array_filter([
                                'customer_id' => $customer?->id,
                                'vehicle_id' => $vehicle->id,
                            ])) }}"
                            class="btn btn-primary"
                        >
                            <x-tabler.icon name="plus" />
                            Create RO
                        </a>
                    @endcan
                </div>
            </header>

            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif

            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" aria-label="Vehicle Sections">
                        @foreach ($tabs as $tabKey => $vehicleTab)
                            <li class="nav-item">
                                <a
                                    href="{{ route('operations.vehicles.show', ['vehicle' => $vehicle, 'tab' => $tabKey]) }}"
                                    class="nav-link @if ($initialTab === $tabKey) active @endif"
                                    :class="{ active: tab === '{{ $tabKey }}' }"
                                    x-on:click.prevent="selectTab('{{ $tabKey }}')"
                                    :aria-current="tab === '{{ $tabKey }}' ? 'page' : false"
                                >
                                    {{ $vehicleTab['label'] }}
                                    @if ($vehicleTab['count'] !== null)
                                        <span class="badge bg-secondary-lt ms-2">{{ $vehicleTab['count'] }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div x-show="tab === 'overview'" @if ($initialTab !== 'overview') x-cloak @endif class="card-body">
                    <div class="row g-3">
                        <div class="col-12 col-lg-5 col-xl-4">
                            <div class="card">
                                <div class="card-body">
                                    <h3 class="card-title mb-1">{{ $vehicle->operational_identity }}</h3>
                                    <div class="text-secondary small mb-3">
                                        @if ($customer)
                                            Owner
                                            <a href="{{ route('operations.customers.show', $customer) }}">{{ $customer->name }}</a>
                                        @else
                                            Owner not linked
                                        @endif
                                    </div>
                                    <dl class="row mb-0 small">
                                        <dt class="col-4 text-secondary">VIN</dt>
                                        <dd class="col-8">{{ $vehicle->normalized_vin ?: ($vehicle->vin ?: 'VIN not recorded') }}</dd>
                                        <dt class="col-4 text-secondary">Plate</dt>
                                        <dd class="col-8">
                                            {{ $vehicle->plate ?: '—' }}
                                            @if ($vehicle->plate_state)
                                                / {{ $vehicle->plate_state }}
                                            @endif
                                        </dd>
                                        <dt class="col-4 text-secondary">Engine</dt>
                                        <dd class="col-8">{{ $engineLabel ?: '—' }}</dd>
                                        <dt class="col-4 text-secondary">Drive</dt>
                                        <dd class="col-8">{{ $vehicle->drive ?: '—' }}</dd>
                                        <dt class="col-4 text-secondary">Color</dt>
                                        <dd class="col-8">{{ $vehicle->color ?: '—' }}</dd>
                                        <dt class="col-4 text-secondary">Mileage</dt>
                                        <dd class="col-8">{{ $latestMileage ? number_format($latestMileage).' mi' : 'Mileage not recorded' }}</dd>
                                    </dl>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-7 col-xl-8">
                            <div class="card mb-3">
                                <div class="card-body">
                                    <h3 class="card-title">{{ $activeRepairOrders->count() === 1 ? 'Active repair order' : 'Active repair orders' }}</h3>
                                    <span class="visually-hidden">Current Work</span>
                                    @forelse ($activeRepairOrders as $repairOrder)
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 @if (! $loop->first) border-top @endif">
                                            <div>
                                                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="fw-bold">
                                                    RO #{{ $repairOrder->repair_order_id }}
                                                </a>
                                                <div class="small text-secondary">
                                                    {{ $repairOrder->status->label() }}
                                                    @if ($repairOrder->concern_summary)
                                                        · {{ $repairOrder->concern_summary }}
                                                    @elseif ($repairOrder->lines->first()?->concern?->title)
                                                        · {{ $repairOrder->lines->first()->concern->title }}
                                                    @endif
                                                    @if (($activeTotals[$repairOrder->id] ?? 0) > 0)
                                                        · ${{ number_format(($activeTotals[$repairOrder->id] ?? 0) / 100, 2) }}
                                                    @endif
                                                </div>
                                            </div>
                                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-sm">Open RO</a>
                                        </div>
                                    @empty
                                        <p class="text-secondary mb-0 small">No active repair orders on this vehicle.</p>
                                    @endforelse
                                </div>
                            </div>

                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2">
                                        <h3 class="card-title mb-0">Deferred Work</h3>
                                        @if ($deferredTotalCents > 0)
                                            <span class="fw-bold">${{ number_format($deferredTotalCents / 100, 2) }}</span>
                                        @endif
                                    </div>
                                    @forelse ($deferredConcerns as $deferred)
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 @if (! $loop->first) border-top @endif">
                                            <div>
                                                <div class="fw-medium">{{ $deferred['title'] }}</div>
                                                <div class="small text-secondary">
                                                    {{ $deferred['disposition_label'] }}
                                                    · RO #{{ $deferred['repair_order']->repair_order_id }}
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                @if ($deferred['amount_cents'] > 0)
                                                    <span class="small">${{ number_format($deferred['amount_cents'] / 100, 2) }}</span>
                                                @endif
                                                <a href="{{ route('operations.repair-orders.show', $deferred['repair_order']) }}" class="btn btn-sm">Open RO</a>
                                            </div>
                                        </div>
                                    @empty
                                        @if (($recommendations['open_count'] ?? 0) === 0)
                                            <p class="text-secondary mb-0 small mt-2">No deferred recommendations on this vehicle.</p>
                                        @endif
                                    @endforelse
                                    @foreach ($recommendations['open'] as $recommendation)
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-top">
                                            <div>
                                                <div class="fw-medium">{{ $recommendation->title }}</div>
                                                <div class="small text-secondary">
                                                    Recommendation
                                                    @if ($recommendation->safety_related)
                                                        · Safety
                                                    @endif
                                                    @if ($recommendation->originatingRepairOrder)
                                                        · RO #{{ $recommendation->originatingRepairOrder->repair_order_id }}
                                                    @endif
                                                </div>
                                            </div>
                                            @if ($recommendation->originatingRepairOrder)
                                                <a href="{{ route('operations.repair-orders.show', $recommendation->originatingRepairOrder) }}" class="btn btn-sm">Open RO</a>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                        <h3 class="card-title mb-0">Service History</h3>
                                        <a href="{{ route('operations.vehicles.show', ['vehicle' => $vehicle, 'tab' => 'history']) }}" class="btn btn-sm" x-on:click.prevent="selectTab('history')">View all</a>
                                    </div>
                                    @if ($recentRepairOrders->isEmpty())
                                        <p class="text-secondary mb-0 small mt-2">No closed visits on file yet.</p>
                                    @else
                                        <div class="table-responsive mt-2">
                                            <table class="table table-sm mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Mileage</th>
                                                        <th>Date</th>
                                                        <th>Services</th>
                                                        <th>RO</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($recentRepairOrders as $repairOrder)
                                                        <tr>
                                                            <td>{{ $repairOrder->mileage_in ? number_format($repairOrder->mileage_in).' mi' : '—' }}</td>
                                                            <td>{{ $repairOrder->updated_at->timezone(config('app.display_timezone'))->format('M j, Y') }}</td>
                                                            <td>{{ $repairOrder->concern_summary ?: $repairOrder->status->label() }}</td>
                                                            <td>
                                                                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}">RO #{{ $repairOrder->repair_order_id }}</a>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-body">
                                    <h3 class="card-title">Inspection summary</h3>
                                    <span class="visually-hidden">Latest Inspection</span>
                                    @if ($latestInspection && $latestInspectionRepairOrder)
                                        <div class="small text-secondary mb-2">
                                            RO #{{ $latestInspectionRepairOrder->repair_order_id }}
                                            @if ($latestInspection['identity']['inspected_at_label'] ?? null)
                                                · {{ $latestInspection['identity']['inspected_at_label'] }}
                                            @endif
                                        </div>
                                        <div class="row g-2 text-center">
                                            <div class="col-4">
                                                <div class="p-2 rounded bg-green-lt">
                                                    <div class="fw-bold">{{ $latestInspection['summary']['ok_count'] ?? 0 }}</div>
                                                    <div class="small text-secondary">Passed</div>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <div class="p-2 rounded bg-yellow-lt">
                                                    <div class="fw-bold">{{ $latestInspection['summary']['monitor_count'] ?? 0 }}</div>
                                                    <div class="small text-secondary">Monitor</div>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <div class="p-2 rounded bg-red-lt">
                                                    <div class="fw-bold">{{ $latestInspection['summary']['headline_needs_attention'] ?? 0 }}</div>
                                                    <div class="small text-secondary">Attention</div>
                                                </div>
                                            </div>
                                        </div>
                                        <a href="{{ route('operations.repair-orders.inspection.show', $latestInspectionRepairOrder) }}" class="btn btn-sm mt-3">Open inspection</a>
                                    @else
                                        <p class="text-secondary mb-0 small">No inspection recorded on this vehicle yet.</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div x-show="tab === 'history'" @if ($initialTab !== 'history') x-cloak @endif class="card-body">
                    <h3 class="card-title">Service History</h3>
                    @forelse ($serviceHistory as $repairOrder)
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 @if (! $loop->first) border-top @endif">
                            <div>
                                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="fw-bold">
                                    RO #{{ $repairOrder->repair_order_id }}
                                </a>
                                <div class="small text-secondary">
                                    {{ $repairOrder->status->label() }}
                                    · {{ $repairOrder->updated_at->timezone(config('app.display_timezone'))->format('M j, Y') }}
                                    @if ($repairOrder->concern_summary)
                                        · {{ $repairOrder->concern_summary }}
                                    @endif
                                    @if ($repairOrder->mileage_in)
                                        · {{ number_format($repairOrder->mileage_in) }} mi
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-sm">Open RO</a>
                        </div>
                    @empty
                        <p class="text-secondary mb-0 small">No closed visits on file yet.</p>
                    @endforelse
                </div>

                <div x-show="tab === 'inspections'" @if ($initialTab !== 'inspections') x-cloak @endif class="card-body">
                    <h3 class="card-title">Inspections</h3>
                    @forelse ($inspectionRepairOrders as $repairOrder)
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 @if (! $loop->first) border-top @endif">
                            <div>
                                <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="fw-bold">
                                    RO #{{ $repairOrder->repair_order_id }}
                                </a>
                                <div class="small text-secondary">
                                    {{ $repairOrder->inspection?->template?->name ?: 'Vehicle Inspection' }}
                                    · {{ $repairOrder->updated_at->timezone(config('app.display_timezone'))->format('M j, Y') }}
                                </div>
                            </div>
                            <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="btn btn-sm">Open inspection</a>
                        </div>
                    @empty
                        <p class="text-secondary mb-0 small">No inspections recorded on this vehicle yet.</p>
                    @endforelse
                </div>

                <div x-show="tab === 'recommendations'" @if ($initialTab !== 'recommendations') x-cloak @endif class="card-body">
                    <h3 class="card-title">Recommendations</h3>
                    @forelse ($recommendations['open'] as $recommendation)
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 @if (! $loop->first) border-top @endif">
                            <div>
                                <div class="fw-medium">{{ $recommendation->title }}</div>
                                <div class="small text-secondary">
                                    @if ($recommendation->safety_related)
                                        Safety
                                    @else
                                        Follow-up
                                    @endif
                                    @if ($recommendation->discovered_at)
                                        · {{ $recommendation->discovered_at->timezone(config('app.display_timezone'))->format('M j, Y') }}
                                    @endif
                                    @if ($recommendation->latestEstimatedAmountCents())
                                        · ${{ number_format($recommendation->latestEstimatedAmountCents() / 100, 2) }}
                                    @endif
                                </div>
                            </div>
                            @if ($recommendation->originatingRepairOrder)
                                <a href="{{ route('operations.repair-orders.show', $recommendation->originatingRepairOrder) }}" class="btn btn-sm">Open RO</a>
                            @endif
                        </div>
                    @empty
                        <p class="text-secondary mb-0 small">No open recommendations on this vehicle.</p>
                    @endforelse
                </div>

                <div x-show="tab === 'documents'" @if ($initialTab !== 'documents') x-cloak @endif class="card-body">
                    <h3 class="card-title">Documents</h3>
                    @forelse ($vehicleDocuments as $document)
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 @if (! $loop->first) border-top @endif">
                            <div>
                                <a href="{{ $document['viewer_url'] }}" class="fw-bold">{{ $document['title'] }}</a>
                                <div class="small text-secondary">
                                    {{ $document['type_label'] }}
                                    @if ($document['repair_order_number'])
                                        · RO #{{ $document['repair_order_number'] }}
                                    @endif
                                    @if ($document['created_label'])
                                        · {{ $document['created_label'] }}
                                    @endif
                                </div>
                            </div>
                            <a href="{{ $document['viewer_url'] }}" class="btn btn-sm">Open</a>
                        </div>
                    @empty
                        <p class="text-secondary mb-0 small">No documents attached to this vehicle yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
