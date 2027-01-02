{{-- Phone layout of the condensed header. It opens the same details sheet as the wider layout. --}}
@php
    $phoneVehicleTitle = collect([
        $vehicleTitle !== '' ? $vehicleTitle : null,
        filled($trim) && ! str_contains(mb_strtolower($vehicleTitle), mb_strtolower((string) $trim)) ? $trim : null,
    ])->filter()->implode(' ');
    $phoneDue = $nextCommitment?->due_at?->timezone(config('app.display_timezone'));
    $phoneVehicleMeta = collect([
        $mileage ?: 'No mileage',
        $bayLabel ?: 'No bay',
        $phoneDue ? 'Due '.$phoneDue->format($phoneDue->isSameDay(now(config('app.display_timezone'))) ? 'g:i A' : 'M j, g:i A') : 'No due time',
    ])->implode(' · ');
    $phonePeople = ['Advisor' => filled($advisor) ? $advisor : null, 'Technician' => $technician !== 'Unassigned' ? $technician : null];
@endphp
<div class="ark-ro-phone-header" data-ro-phone-header>
    <x-tabler.heading :title="'RO #'.$repairOrder->repair_order_id" :back-url="$backHref" :back-label="$surface === 'builder' ? 'Repair order' : $backLabel" :context="$shopName">
        <x-slot:badge>
            <x-tabler.badge :tone="\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusColor::sharedTone($lane['ownership']['statusTone'] ?? null)">{{ $repairOrder->statusDisplayLabel() }}</x-tabler.badge>
        </x-slot:badge>
        <x-slot:actions>
            @if ($hasAlert)
                <button type="button" class="ark-ro-phone-header__alert" data-ro-phone-alert aria-label="Alert: open details" title="Alert" @click="openSection('customer')"><x-tabler.icon name="alert-triangle" /></button>
            @endif
            <x-tabler.menu label="Repair order actions" data-ro-phone-menu>
                @if ($canManageRepairOrder)
                    <a href="{{ $sendUrl }}"><x-tabler.icon name="mail" />Send estimate</a>
                    <a href="{{ $previewUrl }}"><x-tabler.icon name="external-link" />Preview</a>
                    <a href="{{ $authorizationUrl }}"><x-tabler.icon name="circle-check" />Authorization review</a>
                @endif
                <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}"><x-tabler.icon name="car" />Vehicle release</a>
                <hr>
                <button type="button" @click="openSection('customer')"><x-tabler.icon name="list" />View details</button>
                <button type="button" @click="openSection('vehicle')"><x-tabler.icon name="file-text" />VIN and plate</button>
                <button type="button" @click="openSection('service-history')"><x-tabler.icon name="clock" />Service history <x-tabler.badge>{{ (int) ($historyCounts['repairs'] ?? 0) }}</x-tabler.badge></button>
                @if ((int) ($historyCounts['deferred'] ?? 0) > 0)
                    <button type="button" @click="openSection('service-history')"><x-tabler.icon name="calendar" />Deferred work <x-tabler.badge tone="warning">{{ (int) $historyCounts['deferred'] }}</x-tabler.badge></button>
                @endif
            </x-tabler.menu>
        </x-slot:actions>
    </x-tabler.heading>

    <x-tabler.panel aria-label="Customer, vehicle and team">
        <x-tabler.row type="button" class="ark-row--inline" :title="$lane['customer']['name']" data-ro-phone-customer @click="openSection('customer')">
            <x-slot:actions>
                @if (filled($phoneHref))
                    <a href="{{ $phoneHref }}" class="btn btn-icon ark-btn-outline" aria-label="Call {{ $lane['customer']['name'] }}" title="Call {{ $phone }}" data-ro-phone-call><x-tabler.icon name="phone" /></a>
                @endif
                <a href="#communication-rail" class="btn btn-icon ark-btn-outline" aria-label="Message {{ $lane['customer']['name'] }}" title="Message" data-ro-phone-message @click.prevent="window.arkSelectRepairOrderWorkspaceTab?.('comms')"><x-tabler.icon name="message" /></a>
            </x-slot:actions>
        </x-tabler.row>
        <x-tabler.row type="button" icon="car" tone="info" :title="$phoneVehicleTitle !== '' ? $phoneVehicleTitle : 'Vehicle not recorded'" :detail="$phoneVehicleMeta" data-ro-phone-vehicle @click="openSection('vehicle')" />
        <button type="button" class="ark-people" data-ro-phone-people @click="openSection('visit')">
            @foreach ($phonePeople as $phoneRole => $phonePerson)
                <span class="ark-person" title="{{ $phonePerson ?? 'Unassigned' }}">
                    <span>{{ $phoneRole }}</span>
                    @if ($phonePerson)
                        <x-tabler.avatar :name="$phonePerson" />
                    @endif
                    <strong>{{ $phonePerson ? \Illuminate\Support\Str::before(trim($phonePerson), ' ') : 'Unassigned' }}</strong>
                </span>
            @endforeach
        </button>
    </x-tabler.panel>
</div>
