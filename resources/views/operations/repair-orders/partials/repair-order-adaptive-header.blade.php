@php
    $surface = $surface ?? 'workspace';
    $lane = \App\Ark\Operations\RepairOrders\ServiceLaneIdentityPresenter::forRepairOrder($repairOrder, $totals ?? null);
    $identity = $identity ?? \App\Ark\Operations\RepairOrders\OperationalIdentityPresenter::forRepairOrder($repairOrder);
    $nextCommitment = $repairOrder->operationalCommitments()->open()->orderBy('due_at')->orderBy('id')->first();
    $dueLabel = $nextCommitment?->due_at
        ? 'Due '.$nextCommitment->due_at->timezone(config('app.display_timezone'))->format('M j, g:i A')
        : 'No due time';
    $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
    $phoneHref = $lane['customer']['phoneHref'] ?? null;
    $phone = $lane['customer']['phone'] ?? null;
    $mileage = $lane['vehicle']['scanMileage'] ?? null;
    $advisor = $lane['ownership']['advisor'] ?? null;
    $technician = $lane['ownership']['technician'] ?? 'Unassigned';
    $bayLabel = $repairOrder->shopBoardBayLabel();
    $vehicleLines = collect($identity['vehicle']['lines'] ?? []);
    $vin = $vehicleLines->firstWhere('label', 'VIN')['value'] ?? ($repairOrder->vehicle?->authoritativeVin() ?: null);
    $plate = $lane['vehicle']['plate'] ?? ($vehicleLines->firstWhere('label', 'Plate')['value'] ?? null);
    $trim = $repairOrder->vehicle?->trim;
    $engine = $repairOrder->vehicle?->engine;
    $vehicleTitle = (string) ($repairOrder->vehicle?->display_name ?: ($identity['vehicle']['title'] ?? $lane['vehicle']['title'] ?? ''));
    $nickname = $repairOrder->vehicle?->nickname;
    $vehicleBits = collect([
        $vehicleTitle !== '' ? $vehicleTitle : null,
        filled($nickname) && strcasecmp(trim((string) $nickname), trim($vehicleTitle)) !== 0 ? $nickname : null,
        filled($trim) && ! str_contains(mb_strtolower($vehicleTitle), mb_strtolower((string) $trim)) ? $trim : null,
        filled($engine) && ! str_contains(mb_strtolower($vehicleTitle.' '.$nickname), mb_strtolower((string) $engine)) ? $engine : null,
    ])->filter()->implode(' · ');
    [$vehicleLead, $vehicleExtra] = array_pad(explode(' · ', $vehicleBits, 2), 2, '');
    $history = \App\Ark\Operations\RepairOrders\Workspace\RepairOrderServiceHistoryPresenter::history($repairOrder);
    $historyCounts = $history['counts'] ?? [];
    $customerAlert = $repairOrder->customerIdentityPressure()->showsChip();
    $vehicleAlert = $repairOrder->vehicleIdentityPressure()->showsChip();
    $partsAlert = $repairOrder->partsPressure()->showsChip();
    $pinnedAlerts = app(\App\Ark\Operations\ScopedNotes\Queries\ScopedNotesQuery::class)->pinnedAlertsForRepairOrder($repairOrder);
    $hasAlert = $customerAlert || $vehicleAlert || $partsAlert || $pinnedAlerts->isNotEmpty();
    $workspaceUrl = route('operations.repair-orders.show', $repairOrder);
    $builderUrl = route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']);
    $previewUrl = route('operations.repair-orders.portal-preview', $repairOrder);
    $sendUrl = $workspaceUrl.'?view=builder&panel=send';
    $authorizationUrl = $workspaceUrl.'?view=builder&panel=authorization';
    $canManageRepairOrder = (bool) auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value);
    $backHref = $surface === 'builder'
        ? $workspaceUrl
        : \App\Ark\Operations\Workboard\ShopBoardReturn::url();
    $backLabel = $surface === 'builder' ? 'Repair order workspace' : 'Shop Board';
    $title = 'Repair order #'.$repairOrder->repair_order_id;
    $condensedHeader = in_array($surface, ['workspace', 'builder'], true);
@endphp
@if ($condensedHeader && filled($shopName))
    @push('ark-sidebar-context')
        <li class="nav-item ark-sidebar-shop" title="{{ $shopName }}" data-ark-sidebar-shop><span class="visually-hidden">Shop: </span>{{ $shopName }}</li>
    @endpush
@endif
<header
    class="ark-ro-adaptive-header"
    data-ro-adaptive-header
    data-ro-workspace-header
    @if ($surface === 'builder') data-ro-builder-header @endif
    data-ro-header-surface="{{ $surface }}"
    @if ($condensedHeader) data-ro-header-condensed @endif
    data-ro-header-expanded="false"
    data-ro-header-sheet="false"
    data-ro-header-section="customer"
    x-data="arkRoAdaptiveHeader({ repairOrderId: @js((string) $repairOrder->repair_order_id) })"
    x-bind:data-ro-header-expanded="expanded ? 'true' : 'false'"
    x-bind:data-ro-header-sheet="sheetOpen ? 'true' : 'false'"
    x-bind:data-ro-header-section="section"
    x-bind:data-ro-header-compact="compact ? 'true' : 'false'"
>
    @if ($condensedHeader)
        @include('operations.repair-orders.partials.repair-order-phone-header')
    @endif
    <div class="ark-ro-adaptive-header__nav">
        <a href="{{ $backHref }}" class="ark-ro-adaptive-header__back" title="{{ $backLabel }}">
            <x-tabler.icon name="arrow-left" />
            <span class="ark-ro-adaptive-header__back-label">{{ $backLabel }}</span>
        </a>
        <p class="ark-ro-adaptive-header__shop">{{ $shopName }}</p>
    </div>

    <div class="ark-ro-adaptive-header__title-row">
        <h1 class="ark-ro-adaptive-header__title" aria-label="{{ $title }}">
            <span class="ark-ro-adaptive-header__title-desktop">{{ $title }}</span>
            <span class="ark-ro-adaptive-header__title-phone">RO #{{ $repairOrder->repair_order_id }}</span>
        </h1>
        <span class="badge bg-teal-lt" data-ro-workspace-status @if ($surface === 'builder') data-ro-builder-status @endif>{{ $repairOrder->statusDisplayLabel() }}</span>
        @if ($condensedHeader)
            @include('operations.repair-orders.partials.repair-order-adaptive-header-signals')
        @endif
        <div class="ark-ro-adaptive-header__workflow">
            @if ($canManageRepairOrder)
                <a href="{{ $previewUrl }}" class="btn btn-sm ark-ro-adaptive-header__workflow-secondary" data-ro-builder-preview @if ($condensedHeader) data-ro-header-fold="1" @endif>Preview</a>
                <a href="{{ $authorizationUrl }}" class="btn btn-sm ark-ro-adaptive-header__workflow-secondary" data-ro-builder-authorization @if ($condensedHeader) data-ro-header-fold="3" @endif>Authorization review</a>
                <a href="{{ $sendUrl }}" class="btn btn-sm btn-primary" data-ro-builder-send @if ($condensedHeader) data-ro-header-fold="4" @endif>Send estimate</a>
            @endif
            <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn btn-sm ark-ro-adaptive-header__workflow-secondary" data-ro-open-release @if ($condensedHeader && $canManageRepairOrder) data-ro-header-fold="2" @endif>Vehicle release</a>
            @if ($condensedHeader)
                <x-tabler.menu label="More repair order actions" class="ark-ro-adaptive-header__more" data-ro-header-more>
                    @if ($canManageRepairOrder)
                        <a href="{{ $sendUrl }}" data-ro-header-folded="4"><x-tabler.icon name="mail" />Send estimate</a>
                        <a href="{{ $previewUrl }}" data-ro-header-folded="1"><x-tabler.icon name="external-link" />Preview</a>
                        <a href="{{ $authorizationUrl }}" data-ro-header-folded="3"><x-tabler.icon name="circle-check" />Authorization review</a>
                        <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" data-ro-header-folded="2"><x-tabler.icon name="car" />Vehicle release</a>
                        <hr data-ro-header-folded="1">
                    @endif
                    <button type="button" @click="openSection('service-history')"><x-tabler.icon name="clock" />Service history <x-tabler.badge>{{ (int) ($historyCounts['repairs'] ?? 0) }}</x-tabler.badge></button>
                    <button type="button" @click="openSection('service-history')"><x-tabler.icon name="calendar" />Deferred work <x-tabler.badge>{{ (int) ($historyCounts['deferred'] ?? 0) }}</x-tabler.badge></button>
                    @if ($surface === 'builder')
                        <p class="ark-menu__note mb-0" data-ro-header-folded="1">Billing: {{ $repairOrder->customer?->customer_type ?: 'Retail' }}</p>
                    @endif
                </x-tabler.menu>
            @endif
        </div>
        <button
            type="button"
            class="btn btn-sm"
            data-ro-header-expand
            @click="toggle()"
            x-bind:aria-expanded="(mobile ? sheetOpen : expanded) ? 'true' : 'false'"
            x-bind:aria-label="mobile ? 'View details' : (expanded ? 'Hide details' : 'Expand details')"
        >
            @if ($condensedHeader)
                <span class="ark-ro-adaptive-header__expand-short" aria-hidden="true">Details</span>
            @endif
            <span class="ark-ro-adaptive-header__expand-desktop" x-text="expanded ? 'Hide details' : 'Expand details'">Expand details</span>
            <span class="ark-ro-adaptive-header__expand-phone">View details</span>
        </button>
    </div>

    <div class="ark-ro-adaptive-header__identity">
        <button type="button" class="ark-ro-adaptive-header__customer" data-ro-workspace-customer data-ro-header-section="customer" @click="openSection('customer')" title="{{ $lane['customer']['name'] }}{{ filled($phone) ? ' · '.$phone : '' }}">
            <span>
                <span class="ark-ro-adaptive-header__customer-name">{{ $lane['customer']['name'] }}</span>
                @if (filled($phone))
                    <span class="small text-secondary d-block" data-ro-workspace-phone>{{ $phone }}</span>
                @endif
            </span>
        </button>
        <div class="ark-ro-adaptive-header__actions">
            @if (filled($phoneHref))
                <a href="{{ $phoneHref }}" class="btn btn-icon" aria-label="Call {{ $lane['customer']['name'] }}" title="Call">
                    <x-tabler.icon name="phone" />
                </a>
            @endif
            <a href="#communication-rail" class="btn btn-icon" aria-label="Message {{ $lane['customer']['name'] }}" title="Message">
                <x-tabler.icon name="message" />
            </a>
        </div>

        <button type="button" class="ark-ro-adaptive-header__vehicle" data-ro-workspace-vehicle data-ro-header-section="vehicle" @click="openSection('vehicle')" title="{{ $vehicleBits }}">
            @if ($condensedHeader && $vehicleExtra !== '')
                <span class="fw-semibold">{{ $vehicleLead }}<span class="ark-ro-adaptive-header__vehicle-extra"> · {{ $vehicleExtra }}</span></span>
            @else
                <span class="fw-semibold">{{ $vehicleBits !== '' ? $vehicleBits : 'Vehicle not recorded' }}</span>
            @endif
            <span class="small text-secondary ark-ro-adaptive-header__vehicle-meta">
                <span>{{ filled($plate) ? $plate : 'Plate not recorded' }}</span>
                <span aria-hidden="true"> · </span>
                <span>{{ $mileage ?: 'Mileage not recorded' }}</span>
                <span aria-hidden="true"> · </span>
                <span>{{ $bayLabel ?: 'Bay not recorded' }}</span>
            </span>
        </button>
        <div class="ark-ro-adaptive-header__vin" data-ro-header-vin>
            @if ($condensedHeader)
                <span class="ark-ro-adaptive-header__label" aria-hidden="true">VIN</span>
            @endif
            @if (filled($vin))
                <x-tabler.vin-copy-chip :vin="$vin" :phonetic="false" :legacy="false" />
            @else
                <span class="small text-secondary">VIN not recorded</span>
            @endif
        </div>

        <dl class="ark-ro-adaptive-header__people">
            <div>
                <dt>Due</dt>
                <dd data-ro-workspace-due title="{{ $dueLabel }}">{{ $dueLabel }}</dd>
            </div>
            <div>
                <dt>Advisor</dt>
                <dd data-ro-workspace-advisor title="{{ filled($advisor) ? $advisor : 'Unassigned' }}">{{ filled($advisor) ? $advisor : 'Unassigned' }}</dd>
            </div>
            <div>
                <dt>Technician</dt>
                <dd data-ro-workspace-technician title="{{ $technician }}">{{ $technician }}</dd>
            </div>
        </dl>
    </div>

    @unless ($condensedHeader)
        @include('operations.repair-orders.partials.repair-order-adaptive-header-signals')
    @endunless

    <div class="ark-ro-adaptive-header__details" data-ro-header-details>
        <div class="ark-ro-adaptive-header__sheet-bar" x-show="sheetOpen" x-cloak>
            <strong>Repair order details</strong>
            <button type="button" class="btn btn-sm" data-ro-header-sheet-section="customer" @click="openSection('customer')" x-bind:aria-pressed="section === 'customer' ? 'true' : 'false'">Customer</button>
            <button type="button" class="btn btn-sm" data-ro-header-sheet-section="vehicle" @click="openSection('vehicle')" x-bind:aria-pressed="section === 'vehicle' ? 'true' : 'false'">Vehicle</button>
            <button type="button" class="btn btn-sm" data-ro-header-sheet-section="visit" @click="openSection('visit')" x-bind:aria-pressed="section === 'visit' ? 'true' : 'false'">Visit and assignment</button>
            <button type="button" class="btn btn-sm" data-ro-header-sheet-section="service-history" @click="openSection('service-history')" x-bind:aria-pressed="section === 'service-history' ? 'true' : 'false'">Service history</button>
            <button type="button" class="btn-close" aria-label="Close repair order details" data-ro-header-close @click="closeSheet()"></button>
        </div>
        @if ($condensedHeader && filled($shopName))
            <p class="ark-ro-adaptive-header__details-shop" data-ro-header-shop><span class="visually-hidden">Shop: </span>{{ $shopName }}</p>
        @endif
        @include('operations.repair-orders.partials.operational-identity-band', [
            'repairOrder' => $repairOrder,
            'identity' => $identity,
            'identityVariant' => 'staff',
            'estimateVersion' => $estimateVersion ?? null,
            'totals' => $totals ?? null,
            'visitCommands' => $visitCommands ?? null,
            'adaptiveHeader' => true,
        ])
    </div>
</header>
