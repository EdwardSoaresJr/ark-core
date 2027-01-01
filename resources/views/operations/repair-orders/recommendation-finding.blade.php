@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $addUrl = route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]);
@endphp
<x-operations.app :title="'Document finding · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Document finding" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$addUrl" icon="arrow-left" label="Add recommendation" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-finding>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Linked inspection</h2>
                </div>
                <div class="card-body">
                    <div class="fw-medium">{{ $finding['label'] }}</div>
                    <p class="mb-1">{{ $finding['category'] }}@if (filled($finding['intent'])) · {{ $finding['intent'] }}@endif</p>
                    @if (filled($finding['measurement']))
                        <p class="mb-1">Measurement: {{ $finding['measurement'] }}</p>
                    @endif
                    @if (filled($finding['note']))
                        <p class="mb-1">Observation: {{ $finding['note'] }}</p>
                    @endif
                    @if (filled($finding['first_photo_url']))
                        <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" width="160" height="120" class="mb-2">
                    @endif
                    @if (! empty($finding['has_video']))
                        <p class="mb-1">Video is attached to this finding.</p>
                    @endif
                    <a href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}" class="btn btn-sm">Open inspection</a>
                </div>
            </section>

            @if ($existing)
                <div class="alert alert-info" data-recommendation-existing>
                    An open recommendation already exists for this finding: {{ $existing->title }}.
                    <a href="{{ route('operations.repair-orders.recommendations.review', [$repairOrder, $existing, 'concern_id' => $concern->id]) }}">Review recommendation</a>
                </div>
            @elseif ($canEdit)
                <section class="card mb-3">
                    <div class="card-header">
                        <h2 class="card-title">Recommendation</h2>
                    </div>
                    <div class="card-body">
                        <p>Keep the observation separate from the proposed work. Saving does not contact the customer or change approved totals.</p>
                        <form method="post" action="{{ route('operations.repair-orders.inspection.items.recommendations.store', [$repairOrder, $item]) }}">
                            @csrf
                            <input type="hidden" name="return_to" value="flow">
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                            <div class="mb-3">
                                <label class="form-label" for="finding-recommendation-title">Recommended work</label>
                                <input id="finding-recommendation-title" name="title" class="form-control" maxlength="180" value="{{ $finding['label'] }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="finding-recommendation-description">Customer description</label>
                                <textarea id="finding-recommendation-description" name="customer_description" class="form-control" rows="2">{{ $finding['note'] }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="finding-recommendation-note">Internal note</label>
                                <textarea id="finding-recommendation-note" name="advisor_note" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="finding-recommendation-urgency">Priority</label>
                                <select id="finding-recommendation-urgency" name="urgency" class="form-select">
                                    @foreach ($urgencies as $urgency)
                                        <option value="{{ $urgency->value }}">{{ $urgency->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <p class="text-secondary">Assigned advisor: {{ $advisorName ?: 'Not assigned' }}</p>
                            <button type="submit" class="btn btn-primary">Review recommendation</button>
                        </form>
                    </div>
                </section>
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
