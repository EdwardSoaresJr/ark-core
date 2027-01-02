@php
    $phoneSummary = $phoneInspection['has_inspection'] ? \App\Ark\Operations\Inspections\InspectionSummaryProjection::for($repairOrder) : null;
    $phoneFinding = $phoneSummary['findings'][0] ?? null;
    $phoneInspectionUrl = route('operations.repair-orders.inspection.show', $repairOrder);
    $phoneTechnician = $repairOrder->assignedTechnician?->name ?: 'Unassigned';
@endphp
<div class="ark-ro-phone-jobs ark-panels mb-3" data-ro-phone-jobs>
    @forelse ($worksheetConcerns as $phoneConcern)
        @php
            $phoneDisposition = $phoneConcern->disposition ?? \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Draft;
            $phoneConcernApproved = $phoneDisposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved;
            $phoneConcernStatus = $phoneConcern->productionStatus();
            $phoneLaborLines = $phoneConcern->lines->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor);
            $phonePartLines = $phoneConcern->lines->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part);
            $phoneLaborHours = $phoneLaborLines->sum(fn ($line) => (float) $line->quantity);
            $phoneLaborHoursLabel = rtrim(rtrim(number_format($phoneLaborHours, 2), '0'), '.').' '.($phoneLaborHours == 1.0 ? 'hr' : 'hrs');
            $phonePartsLabel = $phonePartLines->pluck('description')->filter()->implode(', ');
            $phoneDescription = collect([$phoneConcern->recommendation, $phoneConcern->customer_states, $phoneConcern->lines->first()?->description])
                ->first(fn ($text) => filled($text) && strcasecmp(trim($text), trim((string) $phoneConcern->summary)) !== 0);
            $phoneCanWork = ! $repairOrder->isTerminal() && $phoneConcernApproved && $phoneCanProduce;
            $phonePrimary = match (true) {
                $phoneCanWork && $phoneConcernStatus === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Pending => 'start',
                $phoneCanWork && $phoneConcernStatus === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::InProgress => 'complete',
                $phoneConcernStatus === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed => 'verify',
                $phoneConcernApproved => 'approved',
                default => null,
            };
            $phoneApprovedUrl = route('operations.repair-orders.jobs.approved', [$repairOrder, $phoneConcern]);
            $phoneVerifyUrl = route('operations.repair-orders.verification', $repairOrder);
        @endphp
        <x-tabler.panel tag="article" :title="$phoneConcern->summary" icon="tool" accent class="ark-panel--open" data-view-job="{{ $phoneConcern->id }}">
            <x-slot:aside>
                <x-tabler.badge :tone="$phoneDisposition->tone()">{{ $phoneDisposition->label() }}</x-tabler.badge>
                @if ($phoneConcernApproved && $phonePrimary !== 'approved')
                    <x-tabler.menu :label="'More actions for '.$phoneConcern->summary" data-ro-phone-job-menu>
                        <a href="{{ $phoneApprovedUrl }}"><x-tabler.icon name="circle-check" />Work approved</a>
                    </x-tabler.menu>
                @endif
            </x-slot:aside>
            <div class="ark-panel__body" data-ro-phone-job-meta>
                <div class="ark-panel__text">@if ($phoneDescription){{ rtrim(\Illuminate\Support\Str::limit($phoneDescription, 110), '.') }} · @endif<span class="ark-row__detail">{{ $phoneTechnician }} · {{ $phoneConcernStatus->label() }}</span></div>
            </div>
            <div class="ark-lines ark-lines--clip">
                <div data-ro-phone-labor>
                    <span><strong>Labor</strong> · {{ $phoneLaborLines->isEmpty() ? 'No labor recorded' : $phoneLaborHoursLabel }}</span>
                    @if ($phoneCanSeeFinancials)
                        <span class="ark-amount">{{ $totals->format((int) $phoneLaborLines->sum('total_cents')) }}</span>
                    @endif
                </div>
                <div data-ro-phone-parts>
                    <span><strong>Parts</strong> · {{ $phonePartLines->isEmpty() ? 'No parts recorded' : ($phonePartsLabel !== '' ? $phonePartsLabel : 'Parts recorded') }}</span>
                    @if ($phoneCanSeeFinancials)
                        <span class="ark-amount">{{ $totals->format((int) $phonePartLines->sum('total_cents')) }}</span>
                    @endif
                </div>
            </div>
            @if ($phoneCanSeeFinancials)
                <div class="ark-panel__total ark-panel__total--plain">
                    <span>Job subtotal</span>
                    <span>{{ $totals->format($totals->concernSubtotalCents($phoneConcern->id)) }}</span>
                </div>
            @endif
            <div class="ark-actions">
                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $phoneConcern]) }}" class="btn">View job</a>
                @if ($phonePrimary === 'start')
                    <form method="post" action="{{ route('operations.repair-orders.concerns.production-status', [$repairOrder, $phoneConcern]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                        <button type="submit" name="production_status" value="in_progress" class="btn btn-primary">Start job</button>
                    </form>
                @elseif ($phonePrimary === 'complete')
                    <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $phoneConcern, 'complete' => 1]) }}" class="btn btn-primary">Complete job</a>
                @elseif ($phonePrimary === 'verify')
                    <a href="{{ $phoneVerifyUrl }}" class="btn btn-primary">View verification</a>
                @elseif ($phonePrimary === 'approved')
                    <a href="{{ $phoneApprovedUrl }}" class="btn btn-primary">Work approved</a>
                @endif
            </div>
        </x-tabler.panel>
    @empty
        <x-tabler.panel><div class="ark-panel__empty">No jobs on this repair order.</div></x-tabler.panel>
    @endforelse

    <x-tabler.panel title="Inspection" icon="clipboard-check" data-ro-phone-inspection>
        <x-slot:aside>
            <a href="{{ $phoneInspectionUrl }}" class="ark-more-link">View all<x-tabler.icon name="chevron-right" /></a>
        </x-slot:aside>
        @if (($phoneSummary['recorded'] ?? 0) > 0)
            <div class="ark-counts" data-ro-phone-inspection-counts>
                <span class="ark-tone--success"><x-tabler.icon name="circle-check" />{{ $phoneSummary['passed'] }} passed</span>
                <span class="ark-tone--warning"><x-tabler.icon name="alert-triangle" />{{ $phoneSummary['monitor'] }} monitor</span>
                <span class="ark-tone--danger"><x-tabler.icon name="circle-x" />{{ $phoneSummary['attention'] }} attention</span>
            </div>
            @if ($phoneFinding)
                <x-tabler.row
                    :href="$phoneFinding['concern_id'] ? route('operations.repair-orders.jobs.findings.show', [$repairOrder, $phoneFinding['concern_id'], $phoneFinding['id']]) : $phoneInspectionUrl"
                    :image="$phoneFinding['first_photo_url']"
                    :icon="$phoneFinding['has_video'] ? 'video' : 'clipboard-check'"
                    :tone="$phoneFinding['tone']"
                    :dot="$phoneFinding['tone']"
                    :title="collect([$phoneFinding['label'], $phoneFinding['measurement']])->filter()->implode(' · ')"
                    :detail="$phoneFinding['concern'] ? 'Linked to '.$phoneFinding['concern'] : collect([$phoneFinding['state'], $phoneFinding['category']])->filter()->implode(' · ')"
                    data-ro-phone-finding
                />
            @endif
            <div class="ark-panel__foot" data-ro-phone-inspection-status>
                {{ $phoneSummary['recorded'] }} recorded {{ $phoneSummary['recorded'] === 1 ? 'finding' : 'findings' }}
                @if ($phoneInspection['total'] > 0)
                    · {{ $phoneInspection['checked'] }} checked · {{ $phoneInspection['remaining'] }} remaining
                @endif
            </div>
        @else
            <div class="ark-panel__empty" data-ro-phone-inspection-status>
                {{ $phoneInspection['started'] ? $phoneInspection['posture_label'] : 'Inspection not started' }}
                @if ($phoneInspection['total'] > 0)
                    · {{ $phoneInspection['checked'] }} checked · {{ $phoneInspection['remaining'] }} remaining
                @endif
            </div>
        @endif
    </x-tabler.panel>

    <x-tabler.panel title="Visit steps" icon="list-check" data-ro-phone-visit>
        <nav class="ark-link-grid" aria-label="Visit steps">
            <a href="{{ route('operations.repair-orders.visit.diagnosis', $repairOrder) }}">Diagnosis</a>
            <a href="{{ route('operations.repair-orders.visit.supplement', $repairOrder) }}">Review estimate</a>
            <a href="{{ route('operations.repair-orders.visit.approved', $repairOrder) }}">Work approved</a>
            <a href="{{ route('operations.repair-orders.verification', $repairOrder) }}">Repair verification</a>
            @if ($phoneCanCloseout)
                <a href="{{ route('operations.repair-orders.visit.payment', $repairOrder) }}">Collect payment</a>
            @endif
            <a href="{{ route('operations.repair-orders.visit.complete', $repairOrder) }}">Visit complete</a>
            @if ($phoneCanViewEstimates)
                <a href="{{ route('operations.repair-orders.customer-preview', $repairOrder) }}">Customer preview</a>
            @endif
        </nav>
    </x-tabler.panel>
</div>
