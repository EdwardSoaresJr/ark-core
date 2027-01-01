@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $addUrl = route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]);
    $inspectionUrl = route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]);
    $selectedUrgency = old('urgency', $urgencies[0]->value ?? 'now');
    $mileage = $repairOrder->resolvedMileageIn();
@endphp
<x-operations.app :title="$finding['label'].' · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" :title="$finding['label']" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$addUrl" icon="arrow-left" label="Add recommendation" />
        </x-slot:actions>

        <div class="ark-ro-flow ark-ro-finding" data-recommendation-finding>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'recommendation',
            ])
            <a href="{{ $addUrl }}" class="ark-ro-finding__back" data-finding-back>Add recommendation</a>
            <h2 class="ark-ro-finding__title">{{ $finding['label'] }}</h2>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p class="text-secondary" data-finding-visit>RO #{{ $repairOrder->repair_order_id }} · {{ $mileage ? number_format($mileage).' mi' : 'Mileage not recorded' }}</p>

            <section class="card mb-2" data-finding-linked-inspection>
                <div class="card-header">
                    <h2 class="card-title">Linked inspection</h2>
                    @if (filled($finding['intent']))
                        <div class="card-actions">
                            <span class="badge bg-azure-lt">{{ $finding['intent'] }}</span>
                        </div>
                    @endif
                </div>
                <div class="card-body">
                    <div class="ark-ro-finding__linked">
                        @if (filled($finding['first_photo_url']))
                            <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" width="96" height="72">
                        @endif
                        <div>
                            <div class="fw-medium">{{ $finding['label'] }}</div>
                            <p class="mb-1">{{ $finding['category'] }}</p>
                            @if (filled($finding['measurement']))
                                <p class="mb-1">Measurement: {{ $finding['measurement'] }}</p>
                            @endif
                            @if (filled($finding['note']))
                                <p class="mb-0">{{ $finding['note'] }}</p>
                            @else
                                <p class="mb-0 text-secondary">No observation recorded.</p>
                            @endif
                        </div>
                    </div>
                    @if (! empty($finding['has_video']))
                        <p class="mb-2 mt-2">Video is attached to this finding.</p>
                    @endif
                </div>
            </section>

            @if ($existing)
                <div class="alert alert-info" data-recommendation-existing>
                    An open recommendation already exists for this finding: {{ $existing->title }}.
                    <a href="{{ route('operations.repair-orders.recommendations.review', [$repairOrder, $existing, 'concern_id' => $concern->id]) }}">Review recommendation</a>
                </div>
            @elseif ($canEdit)
                <form method="post" action="{{ route('operations.repair-orders.inspection.items.recommendations.store', [$repairOrder, $item]) }}" data-finding-recommendation-form>
                    @csrf
                    <input type="hidden" name="return_to" value="flow">
                    <input type="hidden" name="concern_id" value="{{ $concern->id }}">

                    <section class="card mb-2" data-finding-priority>
                        <div class="card-header">
                            <h2 class="card-title">Priority</h2>
                        </div>
                        <div class="card-body">
                            <div class="ark-ro-finding__priority" role="radiogroup" aria-label="Priority">
                                @foreach ($urgencies as $urgency)
                                    <label class="ark-ro-finding__chip">
                                        <input type="radio" name="urgency" value="{{ $urgency->value }}" @checked($selectedUrgency === $urgency->value)>
                                        <span>{{ $urgency->label() }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </section>

                    <section class="card mb-2" data-finding-observation>
                        <div class="card-header">
                            <h2 class="card-title">Finding</h2>
                        </div>
                        <div class="card-body">
                            <p class="mb-0">{{ filled($finding['note']) ? $finding['note'] : 'No observation recorded.' }}</p>
                            <p class="text-secondary mb-0 mt-2">Saving does not contact the customer or change approved totals.</p>
                        </div>
                    </section>

                    <section class="card mb-2" data-finding-recommendation>
                        <div class="card-header">
                            <h2 class="card-title">Recommendation</h2>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label" for="finding-recommendation-title">Recommended work</label>
                                <input id="finding-recommendation-title" name="title" class="form-control" maxlength="180" value="{{ old('title', $finding['label']) }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="finding-recommendation-description">Customer description</label>
                                <textarea id="finding-recommendation-description" name="customer_description" class="form-control" rows="2">{{ old('customer_description', $finding['note']) }}</textarea>
                            </div>
                            <div class="mb-0">
                                <label class="form-label" for="finding-recommendation-note">Internal note</label>
                                <textarea id="finding-recommendation-note" name="advisor_note" class="form-control" rows="2">{{ old('advisor_note') }}</textarea>
                            </div>
                        </div>
                    </section>

                    <section class="card mb-2" data-finding-photos>
                        <div class="card-header">
                            <h2 class="card-title">Photos & video</h2>
                        </div>
                        <div class="card-body">
                            <div class="ark-ro-finding__photos">
                                @if (filled($finding['first_photo_url']))
                                    <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" width="96" height="72">
                                @else
                                    <p class="mb-0 text-secondary">No photos or video recorded.</p>
                                @endif
                                <a href="{{ $inspectionUrl }}" class="ark-ro-finding__capture">Camera</a>
                                <a href="{{ $inspectionUrl }}" class="ark-ro-finding__capture">Video</a>
                            </div>
                        </div>
                    </section>

                    <p class="text-secondary" data-finding-advisor>Advisor · {{ $advisorName ?: 'Not assigned' }}</p>

                    <div class="ark-ro-finding__actions">
                        <button type="submit" class="btn btn-primary w-100">Review recommendation</button>
                    </div>
                </form>
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
