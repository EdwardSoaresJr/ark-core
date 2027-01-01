@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Finding review · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Finding review" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.work.queue', ['queue' => 'tasks'])" icon="arrow-left" label="Needs attention" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-advisor>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif · RO #{{ $repairOrder->repair_order_id }}</p>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Finding</h2>
                </div>
                <div class="card-body">
                    <div class="fw-medium">{{ $row['source_finding_label'] ?: $recommendation->title }}</div>
                    @if (filled($recommendation->customer_description))
                        <p>{{ $recommendation->customer_description }}</p>
                    @endif
                    @if (filled($recommendation->advisor_note))
                        <p class="mb-0">Private note: {{ $recommendation->advisor_note }}</p>
                    @endif
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-header">
                    <h2 class="card-title">Recommended work</h2>
                </div>
                <div class="card-body">
                    <p class="mb-0">{{ $recommendation->title }}</p>
                </div>
            </section>

            <p class="text-secondary">Keeping this on file does not record a customer decision.</p>
            <div class="btn-list">
                @if ($canEdit && ! $row['on_current_estimate'])
                    <form method="post" action="{{ route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $recommendation]) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="flow">
                        @if ($concern)
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                        @endif
                        <button type="submit" class="btn btn-primary">Build estimate</button>
                    </form>
                @elseif ($row['on_current_estimate'])
                    <a href="{{ route('operations.repair-orders.recommendations.addon', [$repairOrder, $recommendation, 'concern_id' => $concern?->id]) }}" class="btn btn-primary">Open estimate add-on</a>
                @endif
                @if ($concern)
                    <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn">Ask for clarification</a>
                @else
                    <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn">Ask for clarification</a>
                @endif
                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn">Keep on file</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
