@php
    $customerTitle = $identity['customer']['title'] ?? ($repairOrder->customer?->name ?? 'Customer');
    $mileageIn = $repairOrder->resolvedMileageIn();
    $mileageLabel = $mileageIn !== null ? number_format($mileageIn).' mi' : 'Mileage not recorded';
    $templateLabel = $template_name ?? 'Vehicle Inspection';
    $checkedCount = (int) ($checked ?? 0);
    $totalCount = (int) ($total ?? 0);
    $remainingCount = (int) ($remaining ?? max(0, $totalCount - $checkedCount));
    $checkedLabel = $totalCount > 0
        ? $checkedCount.' of '.$totalCount.' checked'
        : 'Not started';
    $progressPct = $totalCount > 0 ? (int) round(($checkedCount / $totalCount) * 100) : 0;
@endphp
<header class="ark-inspection-workflow" data-inspection-workflow>
    <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-inspection-workflow__back" data-inspection-back>RO #{{ $repairOrder->repair_order_id }}</a>
    <div class="ark-inspection-workflow__title-row">
        <div>
            <h2 class="ark-inspection-workflow__title">Inspection</h2>
            <div class="ark-inspection-workflow__identity visually-hidden">
                <div data-inspection-workflow-vehicle>{{ $vehicleTitle }}</div>
                <div data-inspection-workflow-customer>{{ $customerTitle }} · {{ $mileageLabel }}</div>
                <div data-inspection-workflow-bay>{{ $repairOrder->shopBoardBayLabel() ?: 'Bay not recorded' }}</div>
            </div>
        </div>
        <div class="ark-inspection-workflow__actions">
            <a href="#inspection-review" class="btn btn-sm" data-inspection-review-jump>Review inspection</a>
            <a href="{{ route('operations.repair-orders.inspection-portal-preview', $repairOrder) }}" class="btn btn-sm" data-inspection-preview>Preview</a>
        </div>
    </div>
    <div class="ark-inspection-workflow__progress" data-inspection-workflow-progress>
        <div class="fw-semibold">{{ $templateLabel }}</div>
        <div class="text-secondary" data-inspection-checked>{{ $checkedLabel }}@if ($remainingCount > 0) · {{ $remainingCount }} remaining @endif</div>
        <div class="progress progress-sm mt-2">
            <div
                class="progress-bar bg-success"
                role="progressbar"
                aria-label="Inspection progress"
                style="width: {{ $progressPct }}%"
                aria-valuenow="{{ $checkedCount }}"
                aria-valuemin="0"
                aria-valuemax="{{ $totalCount }}"
            ></div>
        </div>
    </div>
</header>
