@php
    $lane = \App\Ark\Operations\RepairOrders\ServiceLaneIdentityPresenter::forRepairOrder($repairOrder, $totals ?? null);
    $mileage = $lane['vehicle']['scanMileage'] ?? null;
    $advisor = $lane['ownership']['advisor'] ?? null;
    $billingClass = $repairOrder->customer?->customer_type ?: 'Retail';
    $workspaceUrl = route('operations.repair-orders.show', $repairOrder);
    $previewUrl = route('operations.repair-orders.portal-preview', $repairOrder);
    $sendUrl = $workspaceUrl.'?view=builder&panel=send';
    $authorizationUrl = $workspaceUrl.'?view=builder&panel=authorization';
@endphp
<header class="ark-ro-builder-header" data-ro-builder-header>
    <div class="ark-ro-builder-header__title-row">
        <a href="{{ $workspaceUrl }}" class="ark-ro-builder-header__back" aria-label="Repair order workspace">
            <x-tabler.icon name="arrow-left" />
        </a>
        <h1 class="ark-ro-builder-header__title">RO Builder · #{{ $repairOrder->repair_order_id }}</h1>
        <span class="badge bg-yellow-lt" data-ro-builder-status>{{ $repairOrder->statusDisplayLabel() }}</span>
        <div class="ark-ro-builder-header__actions">
            <span class="btn btn-sm" data-ro-builder-saved>Saved</span>
            <a href="{{ $previewUrl }}" class="btn btn-sm" data-ro-builder-preview>Preview</a>
            <a href="{{ $authorizationUrl }}" class="btn btn-sm" data-ro-builder-authorization>Authorization review</a>
            <a href="{{ $sendUrl }}" class="btn btn-sm btn-primary" data-ro-builder-send>Send estimate</a>
        </div>
    </div>

    <div class="ark-ro-builder-header__identity" data-ro-builder-identity>
        <div data-ro-builder-customer>
            <div class="small text-secondary">Customer</div>
            <div class="fw-semibold">{{ $lane['customer']['name'] }}</div>
        </div>
        <div data-ro-builder-vehicle>
            <div class="small text-secondary">Vehicle</div>
            <div class="fw-semibold">{{ $lane['vehicle']['title'] }}</div>
        </div>
        <div data-ro-builder-mileage>
            <div class="small text-secondary">Mileage</div>
            <div class="fw-semibold">{{ filled($mileage) ? $mileage : 'Mileage not recorded' }}</div>
        </div>
        <div data-ro-builder-advisor>
            <div class="small text-secondary">Advisor</div>
            <div class="fw-semibold">{{ filled($advisor) ? $advisor : 'Unassigned' }}</div>
        </div>
        <div data-ro-builder-billing>
            <div class="small text-secondary">Pricing class</div>
            <div class="fw-semibold">{{ $billingClass }}</div>
        </div>
    </div>
</header>
