@if (is_array($currentSituation ?? null) && isset($workspaceStrip))
    @php
        $strip = $workspaceStrip;
        $identityTitle = collect([
            $strip->roLabel,
            $strip->customerLabel,
            $strip->vehicleLabel,
            $strip->vin,
        ])->filter()->implode(' · ');
        $ownerSignal = (string) ($currentSituation['owner_signal'] ?? 'system');
        $ownerSignalColor = match ($ownerSignal) {
            'customer' => 'green',
            'warranty' => 'yellow',
            'technician' => 'azure',
            'parts' => 'orange',
            default => 'secondary',
        };
    @endphp

    {{--
      Contextual dock - next step, not a status dashboard. Fixed to the viewport bottom (CSS); sticky-bottom alone
      floats mid-page on short ROs. Worksheet continuity replaces it by its id; the rail and inspect popovers measure
      it through data-ro-orientation-header.
    --}}
    <aside
        class="card sticky-bottom mt-3 shadow-lg"
        id="ro-orientation-header"
        data-ro-orientation-header
        @if (filled($footerWorkspaceFallback ?? null)) data-ro-dock-subpage @endif
        @if (filled($dockPrimaryAction ?? null)) data-ro-dock-merged @endif
        aria-label="Repair Order Next Step"
    >
        <div class="card-status-top bg-primary"></div>
        <div class="card-body px-2 px-md-3 py-1 py-md-2">
            {{-- One line on every width. Phones keep RO, customer and vehicle; status and owner text show from sm. --}}
            <div class="d-flex flex-nowrap align-items-baseline justify-content-between gap-2 small" data-ro-dock-summary>
                <div class="d-flex gap-1 gap-sm-2 min-w-0 text-truncate fw-bold" title="{{ $identityTitle }}">
                    <span class="flex-shrink-0">{{ $strip->roLabel }}</span>
                    <span class="text-secondary" aria-hidden="true">·</span>
                    @if (filled($strip->vin))
                        <x-tabler.vin-copy-chip :vin="$strip->vin" :legacy="false" class="flex-shrink-0" />
                    @else
                        <span class="flex-shrink-0 fw-normal text-secondary" data-ro-dock-vin-missing title="This vehicle has no VIN on file">VIN not recorded</span>
                    @endif
                    <span class="text-secondary" aria-hidden="true" data-ro-dock-break>·</span>
                    <span class="text-truncate" data-ro-dock-customer>{{ $strip->customerLabel }}</span>
                    <span class="text-secondary" aria-hidden="true">·</span>
                    <span class="text-truncate">{{ $strip->vehicleLabel }}</span>
                </div>

                <div class="d-flex align-items-center gap-2 min-w-0 ms-auto" title="{{ $repairOrder->statusDisplayLabel() }} · {{ $currentSituation['owner'] }}">
                    {{-- Workflow status label - not orientation "Waiting on Diagnosis" (not every RO is diagnostic). --}}
                    <span class="fw-bold text-truncate d-none d-sm-inline" data-ro-dock-status>{{ $repairOrder->statusDisplayLabel() }}</span>
                    <span class="status-dot status-{{ $ownerSignalColor }} flex-shrink-0" data-ro-owner-signal="{{ $ownerSignal }}" aria-hidden="true"></span>
                    <span class="text-secondary flex-shrink-0 d-none d-sm-inline">{{ $currentSituation['owner'] }}</span>
                </div>
            </div>

            @if ($dockApprovedSubtotal ?? false)
                @php($dockApproved = app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder))
                <div class="ark-ro-dock-total" data-ro-phone-approved-subtotal title="Before taxes and fees">
                    <span>Approved subtotal</span>
                    <strong>{{ $dockApproved->format($dockApproved->subtotalBeforeTaxCents()) }}</strong>
                    <a href="#estimate-total-panel" class="ark-more-link" data-ro-summary-toggle aria-controls="estimate-builder-rail" aria-expanded="false">View totals<x-tabler.icon name="chevron-right" /></a>
                </div>
            @endif

            @isset($repairOrderFooter)
                @include('operations.repair-orders.partials.repair-order-footer', [
                    'repairOrder' => $repairOrder,
                    'repairOrderFooter' => $repairOrderFooter,
                    'financial' => $financial ?? null,
                    'estimatingTools' => $estimatingTools ?? null,
                    'docked' => true,
                    'footerWorkspaceFallback' => $footerWorkspaceFallback ?? null,
                    'footerSummaryToggle' => $footerSummaryToggle ?? false,
                ])
            @endisset
        </div>
    </aside>
@endif
