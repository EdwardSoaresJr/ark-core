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
                    <div class="d-grid gap-2" data-advisor-next-actions>
                        @if ($canEdit && ! $row['on_current_estimate'])
                            <form method="post" action="{{ route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $recommendation]) }}">
                                @csrf
                                <input type="hidden" name="return_to" value="flow">
                                @if ($concern)
                                    <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                @endif
                                <button type="submit" class="btn btn-primary w-100">Build estimate</button>
                            </form>
                        @elseif ($row['on_current_estimate'])
                            <a href="{{ route('operations.repair-orders.recommendations.addon', [$repairOrder, $recommendation, 'concern_id' => $concern?->id]) }}" class="btn btn-primary w-100">Open estimate add-on</a>
                        @endif
                        @if ($concern)
                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn w-100">Ask for clarification</a>
                        @else
                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn w-100">Ask for clarification</a>
                        @endif
                        <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn w-100">Keep on file</a>
                    </div>
                </div>
            </section>
        </div>
    </x-tabler.page>
</x-operations.app>
