@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
@endphp
<x-operations.app :title="'Review estimate · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Review estimate" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.visit.diagnosis', $repairOrder)" icon="arrow-left" label="Diagnosis" />
        </x-slot:actions>
        <div class="ark-ro-flow" data-visit-supplement>
            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-visit-supplement__back">RO #{{ $repairOrder->repair_order_id }}</a>
            <p class="text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <section class="card mb-3">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Approved diagnosis</span>
                        @if ($canSeeFinancials)
                            <span class="ark-visit-supplement__approved">{{ $forecast['approved_label'] }}</span>
                        @endif
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Additional request</span>
                        @if ($canSeeFinancials)
                            <span>{{ $forecast['pending_label'] }}</span>
                        @endif
                    </div>
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Projected total</span>
                        @if ($canSeeFinancials)
                            <span>{{ $forecast['projected_label'] }}</span>
                        @endif
                    </div>
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>New total</span>
                        @if ($canSeeFinancials)
                            <span>{{ $forecast['projected_label'] }}</span>
                        @endif
                    </div>
                </div>
            </section>
            <section class="card mb-3">
                <div class="card-header ark-visit-supplement__banner"><h2 class="card-title">New recommendation</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($recommended as $concern)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <div class="fw-medium">{{ $concern->summary }}</div>
                                @if ($canSeeFinancials)
                                    <div>{{ $money($totals->concernSubtotalCents($concern->id)) }}</div>
                                @endif
                            </div>
                            @php
                                $laborHours = (float) $concern->lines
                                    ->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor)
                                    ->sum(fn ($line) => (float) $line->quantity);
                                $laborHoursLabel = $laborHours > 0
                                    ? rtrim(rtrim(number_format($laborHours, 2), '0'), '.').' '.($laborHours == 1.0 ? 'hr' : 'hrs')
                                    : null;
                            @endphp
                            @if ($laborHoursLabel)
                                <div class="small text-secondary" data-visit-supplement-labor>Labor · {{ $laborHoursLabel }}</div>
                            @else
                                <div class="small text-secondary" data-visit-supplement-labor>Labor · No labor recorded</div>
                            @endif
                            @if (filled($concern->customer_description ?? null))
                                <div class="small text-secondary">{{ $concern->customer_description }}</div>
                            @elseif ($concern->lines->isNotEmpty())
                                <div class="small text-secondary">{{ $concern->lines->pluck('description')->filter()->implode(' · ') }}</div>
                            @else
                                <div class="small text-secondary">Recommendation details not recorded</div>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No additional recommendation is waiting for approval.</div>
                    @endforelse
                </div>
            </section>
            @if (($forecast['pending_cents'] ?? 0) > 0 || ($forecast['needs_authorization_cents'] ?? 0) > 0)
                <div class="alert alert-info d-flex justify-content-between gap-3">
                    <span>Additional approval needed</span>
                    @if ($canSeeFinancials)
                        <span>{{ $forecast['pending_label'] }}</span>
                    @endif
                </div>
            @endif
            <p class="text-secondary">Additional work stays unauthorized until the customer decides on the current estimate.</p>
            <div class="ark-visit-supplement__actions btn-list" data-visit-supplement-actions>
                @if ($canViewEstimates)
                    <a href="{{ route('operations.repair-orders.customer-preview', $repairOrder) }}" class="btn">Preview estimate</a>
                @endif
                @if ($canManageRepairOrder)
                    <a href="{{ route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder', 'panel' => 'send']) }}" class="btn btn-primary">Send for approval</a>
                @endif
                <a href="{{ route('operations.repair-orders.visit.approved', $repairOrder) }}" class="btn">Work approved</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
