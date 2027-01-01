@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $mileage = $repairOrder->resolvedMileageIn();
    $finding = $recommendation->originatingInspectionItem;
    $findingPhoto = $finding?->photos?->first(fn ($photo) => $photo->isImage());
    $findingPhotoUrl = $findingPhoto
        ? route('operations.repair-orders.inspection.photos.show', [$repairOrder, $findingPhoto])
        : null;
@endphp
<x-operations.app :title="'Advisor review · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Advisor review" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.work.queue', ['queue' => 'tasks'])" icon="arrow-left" label="Needs attention" />
        </x-slot:actions>

        <div class="ark-ro-flow ark-ro-advisor" data-recommendation-advisor>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'recommendation',
            ])
            <a href="{{ route('operations.work.queue', ['queue' => 'tasks']) }}" class="ark-ro-advisor__back" data-advisor-back>Needs attention</a>
            <h2 class="ark-ro-advisor__title">Advisor review</h2>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p class="text-secondary" data-advisor-visit>RO #{{ $repairOrder->repair_order_id }} · {{ $mileage ? number_format($mileage).' mi' : 'Mileage not recorded' }}</p>

            <section class="card mb-3" data-advisor-finding>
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
                    @if (filled($recommendation->customer_description))
                        <p>{{ $recommendation->customer_description }}</p>
                    @endif
                    <div class="fw-medium">Recommended work</div>
                    <p class="mb-2">{{ $recommendation->title }}</p>
                    @if ($finding)
                        <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}">View inspection</a>
                    @endif
                </div>
            </section>

            @if (filled($recommendation->advisor_note))
                <section class="card mb-3" data-advisor-note>
                    <div class="card-header">
                        <h2 class="card-title">Internal note</h2>
                    </div>
                    <div class="card-body">
                        <p class="mb-0">{{ $recommendation->advisor_note }}</p>
                    </div>
                </section>
            @endif

            <section class="card mb-3" data-advisor-next>
                <div class="card-header">
                    <h2 class="card-title">Choose next step</h2>
                </div>
                <div class="card-body">
                    <p class="text-secondary">Keeping this on file does not record a customer decision.</p>
                    <div class="ark-ro-advisor__choices" data-advisor-next-actions>
                        @if ($canEdit && ! $row['on_current_estimate'])
                            <form method="post" action="{{ route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $recommendation]) }}" class="ark-ro-advisor__choice">
                                @csrf
                                <input type="hidden" name="return_to" value="flow">
                                @if ($concern)
                                    <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                @endif
                                <label>
                                    <input type="radio" name="advisor_next_step" value="build" checked>
                                    <span>
                                        <strong>Build estimate</strong>
                                        <small>Price the work for {{ $repairOrder->customer?->name ?: 'the customer' }}</small>
                                    </span>
                                </label>
                                <button type="submit" class="btn btn-primary w-100">Build estimate</button>
                            </form>
                        @elseif ($row['on_current_estimate'])
                            <a href="{{ route('operations.repair-orders.recommendations.addon', [$repairOrder, $recommendation, 'concern_id' => $concern?->id]) }}" class="ark-ro-advisor__choice">
                                <span>
                                    <strong>Open estimate add-on</strong>
                                    <small>Review the proposed work already on this estimate</small>
                                </span>
                            </a>
                        @endif
                        @if ($concern)
                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="ark-ro-advisor__choice">
                                <span>
                                    <strong>Ask for clarification</strong>
                                    <small>Request more details</small>
                                </span>
                            </a>
                        @else
                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-ro-advisor__choice">
                                <span>
                                    <strong>Ask for clarification</strong>
                                    <small>Request more details</small>
                                </span>
                            </a>
                        @endif
                        <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-ro-advisor__choice">
                            <span>
                                <strong>Keep on file</strong>
                                <small>Save for a future visit</small>
                            </span>
                        </a>
                    </div>
                </div>
            </section>
        </div>
    </x-tabler.page>
</x-operations.app>
