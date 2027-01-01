@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $mileage = $repairOrder->resolvedMileageIn();
    $finding = $recommendation->originatingInspectionItem;
    $backUrl = $concern
        ? route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern])
        : route('operations.repair-orders.show', $repairOrder);
    $editUrl = $finding && $concern
        ? route('operations.repair-orders.jobs.findings.show', [$repairOrder, $concern, $finding])
        : $backUrl;
    $findingPhoto = $finding?->photos?->first(fn ($photo) => $photo->isImage());
    $findingPhotoUrl = $findingPhoto
        ? route('operations.repair-orders.inspection.photos.show', [$repairOrder, $findingPhoto])
        : null;
@endphp
<x-operations.app :title="'Review recommendation · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Review recommendation" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$editUrl" icon="arrow-left" :label="$finding ? 'Edit finding' : 'Back'" />
        </x-slot:actions>

        <div class="ark-ro-flow ark-ro-review" data-recommendation-review>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'recommendation',
            ])
            <a href="{{ $editUrl }}" class="ark-ro-review__back" data-review-back>{{ $finding ? 'Edit finding' : 'Back' }}</a>
            <h2 class="ark-ro-review__title">Review recommendation</h2>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p class="text-secondary" data-review-visit>RO #{{ $repairOrder->repair_order_id }} · {{ $mileage ? number_format($mileage).' mi' : 'Mileage not recorded' }}</p>

            <section class="card mb-2" data-review-finding>
                <div class="card-header">
                    <h2 class="card-title">{{ $row['source_finding_label'] ?: $recommendation->title }}</h2>
                    <div class="card-actions">
                        <span class="badge bg-azure-lt">{{ $row['urgency_label'] }}</span>
                    </div>
                </div>
                <div class="card-body">
                    @if ($findingPhotoUrl)
                        <img src="{{ $findingPhotoUrl }}" alt="{{ $recommendation->title }}" class="ark-ro-review__photo mb-2" width="320" height="160">
                    @endif
                    <div class="mb-2">
                        <div class="fw-medium">Finding</div>
                        <p class="mb-0">{{ filled($recommendation->customer_description) ? $recommendation->customer_description : ($row['source_finding_label'] ?: $recommendation->title) }}</p>
                    </div>
                    <div class="mb-2">
                        <div class="fw-medium">Recommended work</div>
                        <p class="mb-0">{{ $recommendation->title }}</p>
                        @if ($row['on_current_estimate'])
                            <p class="mb-0 text-secondary">Already on this estimate.</p>
                        @else
                            <p class="mb-0 text-secondary">Not on this estimate yet.</p>
                        @endif
                    </div>
                    @if ($finding)
                        <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}">View inspection</a>
                    @endif
                </div>
            </section>

            <section class="card mb-2" data-review-send>
                <div class="card-header">
                    <h2 class="card-title">Send to advisor</h2>
                </div>
                <div class="card-body">
                    <p class="mb-2">{{ $advisorName ?: 'Assigned advisor' }}</p>
                    @if (filled($recommendation->advisor_note))
                        <p>Internal note: {{ $recommendation->advisor_note }}</p>
                    @endif
                    <p class="text-secondary mb-2">Sending this for review does not contact the customer. No work is authorized.</p>
                    <div class="ark-ro-review__actions">
                        @if ($canEdit)
                            <form method="post" action="{{ route('operations.repair-orders.recommendations.present', [$repairOrder, $recommendation]) }}" class="mb-2">
                                @csrf
                                <input type="hidden" name="return_to" value="flow">
                                @if ($concern)
                                    <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                @endif
                                <button type="submit" class="btn btn-primary w-100">Send to advisor</button>
                            </form>
                        @endif
                        <a href="{{ $editUrl }}" class="btn w-100 mb-2">Edit</a>
                        <a href="{{ route('operations.repair-orders.recommendations.finding-review', [$repairOrder, $recommendation, 'concern_id' => $concern?->id]) }}" class="btn w-100">Open finding review</a>
                    </div>
                </div>
            </section>
        </div>
    </x-tabler.page>
</x-operations.app>
