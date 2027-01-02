<div class="ark-ro-adaptive-header__signals">
    <button type="button" class="btn btn-sm ark-ro-adaptive-header__signal-secondary" data-ro-header-section="service-history" @click="openSection('service-history')">
        History {{ (int) ($historyCounts['repairs'] ?? 0) }}
    </button>
    <button type="button" class="btn btn-sm ark-ro-adaptive-header__signal-secondary" data-ro-header-section="service-history" @click="openSection('service-history')">
        Deferred {{ (int) ($historyCounts['deferred'] ?? 0) }}
    </button>
    @if ($hasAlert)
        <button type="button" class="badge bg-orange-lt" data-ro-header-alert @click="openSection('customer')">
            Alert
        </button>
    @endif
    @if ($surface === 'builder')
        <span class="small text-secondary" data-ro-builder-billing>{{ $repairOrder->customer?->customer_type ?: 'Retail' }}</span>
        <span class="visually-hidden" data-ro-builder-identity>
            <span data-ro-builder-customer>{{ $lane['customer']['name'] }}</span>
            <span data-ro-builder-vehicle>{{ $lane['vehicle']['title'] }}</span>
            <span data-ro-builder-mileage>{{ filled($mileage) ? $mileage : 'Mileage not recorded' }}</span>
            <span data-ro-builder-advisor>{{ filled($advisor) ? $advisor : 'Unassigned' }}</span>
        </span>
    @endif
</div>
