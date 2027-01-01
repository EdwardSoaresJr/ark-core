@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $backUrl = $concern
        ? route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern])
        : route('operations.repair-orders.show', $repairOrder);
    $finding = $recommendation->originatingInspectionItem;
@endphp
<x-operations.app :title="'Review recommendation · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Review recommendation" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$backUrl" icon="arrow-left" label="Back" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-review>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Finding</h2>
                </div>
                <div class="card-body">
                    <div class="fw-medium">{{ $row['source_finding_label'] ?: $recommendation->title }}</div>
                    @if (filled($recommendation->customer_description))
                        <p class="mb-1">{{ $recommendation->customer_description }}</p>
                    @endif
                    <p class="mb-0 text-secondary">{{ $row['urgency_label'] }} · {{ $row['due_kind_label'] }}</p>
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Recommended work</h2>
                </div>
                <div class="card-body">
                    <div class="fw-medium">{{ $recommendation->title }}</div>
                    @if ($row['on_current_estimate'])
                        <p class="mb-0">Already on this estimate.</p>
                    @else
                        <p class="mb-0">Not on this estimate yet.</p>
                    @endif
                </div>
            </section>

            @if ($finding)
                <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}" class="btn btn-sm mb-3">View inspection</a>
            @endif

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Internal review</h2>
                </div>
                <div class="card-body">
                    <p>Recipient: {{ $advisorName ?: 'Assigned advisor' }}</p>
                    @if (filled($recommendation->advisor_note))
                        <p>Internal note: {{ $recommendation->advisor_note }}</p>
                    @endif
                    <p class="text-secondary">Sending this for review does not contact the customer, authorize work, or change approved totals. Internal notes stay private.</p>
                    @if ($canEdit)
                        <form method="post" action="{{ route('operations.repair-orders.recommendations.present', [$repairOrder, $recommendation]) }}" class="mb-2">
                            @csrf
                            <input type="hidden" name="return_to" value="flow">
                            @if ($concern)
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                            @endif
                            <button type="submit" class="btn btn-primary">Send to advisor</button>
                        </form>
                    @endif
                    <a href="{{ route('operations.repair-orders.recommendations.finding-review', [$repairOrder, $recommendation, 'concern_id' => $concern?->id]) }}" class="btn">Open finding review</a>
                </div>
            </section>
        </div>
    </x-tabler.page>
</x-operations.app>
