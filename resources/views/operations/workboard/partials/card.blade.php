@php
    /** @var \App\Ark\Operations\Workboard\WorkboardTriageCard $card */
    use App\Ark\Operations\Inspections\InspectionCoverageProjection;
    use App\Ark\Operations\RepairOrders\RepairOrderLifecycleSelectProjection;

    $repairOrder = $card->repairOrder;
    $inspectionCoverage = InspectionCoverageProjection::for($repairOrder, auth()->user());
    $canRecordFinding = $inspectionCoverage['can_record'];
    $customerHubUrl = $repairOrder->customer_id !== null
        ? route('operations.customers.show', $repairOrder->customer_id)
        : null;
    $customerPhone = filled($repairOrder->customer?->display_phone)
        ? $repairOrder->customer->display_phone
        : null;
    $textUrl = $customerHubUrl !== null && filled($customerPhone)
        ? $customerHubUrl.'?compose=text#customer-communication'
        : null;
    $statusMoves = $repairOrder->isTerminal()
        ? []
        : RepairOrderLifecycleSelectProjection::forCatalogTargets($repairOrder, auth()->user())->boardMoves();
    $customerName = trim((string) ($repairOrder->customer?->name ?? ''));
    $tone = match ($card->signalTone) {
        'alert' => 'danger',
        'warn' => 'warning',
        default => 'secondary',
    };
@endphp

<article
    id="ops-card-ro-{{ $repairOrder->repair_order_id }}"
    class="card mb-2"
    @if ($card->countsAsNeedsAttention) data-workboard-attention="needs" @endif
>
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <a href="{{ $card->href }}#builder" class="fw-bold">RO #{{ $repairOrder->repair_order_id }}</a>
            <x-operations.lifecycle-status-menu
                :repair-order="$repairOrder"
                :label="$repairOrder->statusDisplayLabel()"
                :tone="RepairOrderLifecycleSelectProjection::statusTone($repairOrder)"
                :status-moves="$statusMoves"
                :confirm-base-url="$card->href"
            />
        </div>

        <p class="mb-1">
            @if ($customerHubUrl)
                <a href="{{ $customerHubUrl }}">{{ $customerName !== '' ? $customerName : 'Unknown customer' }}</a>
            @else
                <span>{{ $customerName !== '' ? $customerName : 'Unknown customer' }}</span>
            @endif
            @if ($textUrl)
                <a href="{{ $textUrl }}" class="ms-1" title="Open Communications">{{ $customerPhone }}</a>
            @elseif (filled($customerPhone))
                <span class="ms-1 text-secondary">{{ $customerPhone }}</span>
            @endif
        </p>

        <a href="{{ $card->href }}#builder" class="d-block">{{ $card->vehicleLabel }}</a>

        @if ($card->signalLabel)
            <p class="mb-1 text-{{ $tone }}">
                @if ($card->signalTone === 'alert' || $card->signalTone === 'warn')
                    <span aria-hidden="true">⚠</span>
                @endif
                {{ $card->signalLabel }}
            </p>
        @endif

        <p class="mb-1">{{ $card->concernHeadline }}</p>
        <p class="small text-secondary mb-0">{{ $card->ageLabel }}</p>
        @php
            $boardAppointment = \App\Ark\Operations\OperationsFeatures::appointmentsEnabled()
                ? app(\App\Ark\Operations\Appointments\ArrivalPostureProjection::class)->forRepairOrder($repairOrder)
                : null;
        @endphp
        @if ($boardAppointment?->present && filled($boardAppointment->whenLabel))
            <p class="small text-secondary mb-0">{{ $boardAppointment->headline }} · {{ $boardAppointment->whenLabel }}</p>
        @endif
    </div>

    @if ($canRecordFinding && ! $repairOrder->isTerminal())
        <div class="card-footer">
            <a
                href="{{ $inspectionCoverage['capture_url'] }}"
                class="btn btn-sm"
                data-inspection-capture-cta
                data-capture-surface="{{ $inspectionCoverage['capture_surface'] }}"
                data-desktop-walk-url="{{ $inspectionCoverage['walk_url'] }}"
                data-tablet-url="{{ $inspectionCoverage['tablet_url'] }}"
            >{{ $inspectionCoverage['cta_label'] }}</a>
        </div>
    @endif
</article>
