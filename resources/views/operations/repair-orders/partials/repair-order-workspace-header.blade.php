@php
    $lane = \App\Ark\Operations\RepairOrders\ServiceLaneIdentityPresenter::forRepairOrder($repairOrder, $totals ?? null);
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
    $visitMode = $lane['ownership']['visitModeLabel'] ?? null;
    $bayLabel = $repairOrder->shopBoardBayLabel();
@endphp
<header class="ark-ro-workspace-header" data-ro-workspace-header>
    <div class="ark-ro-workspace-header__nav">
        <a href="{{ \App\Ark\Operations\Workboard\ShopBoardReturn::url() }}" class="ark-ro-workspace-header__back">
            <x-tabler.icon name="arrow-left" />
            Shop Board
        </a>
        <p class="ark-ro-workspace-header__shop">{{ $shopName }}</p>
    </div>

    <div class="ark-ro-workspace-header__title-row">
        <h1 class="ark-ro-workspace-header__title">
            <span class="ark-ro-workspace-header__title-desktop">Repair order #{{ $repairOrder->repair_order_id }}</span>
            <span class="ark-ro-workspace-header__title-phone">RO #{{ $repairOrder->repair_order_id }}</span>
        </h1>
        <span class="badge bg-teal-lt" data-ro-workspace-status>{{ $repairOrder->statusDisplayLabel() }}</span>
        <a href="{{ route('operations.repair-orders.portal-preview', $repairOrder) }}" class="btn btn-sm" data-ro-builder-preview>Preview</a>
        <a href="{{ route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder', 'panel' => 'send']) }}" class="btn btn-sm btn-primary" data-ro-builder-send>Send estimate</a>
        <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn btn-sm" data-ro-open-release>Vehicle release</a>
    </div>

    <div class="ark-ro-workspace-header__identity">
        <div class="ark-ro-workspace-header__customer" data-ro-workspace-customer>
            <div>
                <div class="ark-ro-workspace-header__customer-name">{{ $lane['customer']['name'] }}</div>
                @if (filled($phone))
                    <div class="small text-secondary" data-ro-workspace-phone>{{ $phone }}</div>
                @endif
            </div>
            <div class="ark-ro-workspace-header__actions">
                @if (filled($phoneHref))
                    <a href="{{ $phoneHref }}" class="btn btn-icon" aria-label="Call {{ $lane['customer']['name'] }}" title="Call">
                        <x-tabler.icon name="phone" />
                    </a>
                @endif
                <a href="#communication-rail" class="btn btn-icon" aria-label="Message {{ $lane['customer']['name'] }}" title="Message">
                    <x-tabler.icon name="message" />
                </a>
            </div>
        </div>

        <div class="ark-ro-workspace-header__vehicle" data-ro-workspace-vehicle>
            <div class="fw-semibold">{{ $lane['vehicle']['title'] }}</div>
            <div class="small text-secondary">
                {{ collect([$mileage ?: 'Mileage not recorded', $bayLabel ?: 'Bay not recorded', $visitMode, $dueLabel])->filter()->implode(' · ') }}
            </div>
        </div>

        <dl class="ark-ro-workspace-header__people">
            <div>
                <dt>Due</dt>
                <dd data-ro-workspace-due>{{ $dueLabel }}</dd>
            </div>
            <div>
                <dt>Advisor</dt>
                <dd data-ro-workspace-advisor>{{ filled($advisor) ? $advisor : 'Unassigned' }}</dd>
            </div>
            <div>
                <dt>Technician</dt>
                <dd data-ro-workspace-technician>{{ $technician }}</dd>
            </div>
        </dl>
    </div>
</header>
