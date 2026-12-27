@php
    $lifecyclePlacement = $lifecyclePlacement ?? 'rail';
    $partsPressure = $repairOrder->partsPressure();
    $partsPressureSummary = $repairOrder->partsPressureSummary();
    $customerIdentityPressure = $repairOrder->customerIdentityPressure();
    $customerIdentityHint = $repairOrder->customerIdentityPressureHint();
    $vehicleIdentityPressure = $repairOrder->vehicleIdentityPressure();
    $vehicleIdentityHint = $repairOrder->vehicleIdentityPressureHint();
    $showRailPressure = $customerIdentityPressure->showsChip()
        || $vehicleIdentityPressure->showsChip()
        || $partsPressure->showsChip();
@endphp

@if ($lifecyclePlacement === 'history')
    @php
        $lifecycleMilestones = app(\App\Ark\Operations\RepairOrders\RepairOrderLifecycleProjection::class)->for($repairOrder);
        $productionMetrics = app(\App\Ark\Operations\RepairOrders\RepairOrderWorkDurationProjection::class)->for($repairOrder);
        $displayTimezone = config('app.display_timezone');
    @endphp
    <section class="d-flex flex-column gap-3" aria-label="Repair Order Status History" data-lifecycle-history>
        <div class="card card-sm">
            <div class="card-header">
                <h3 class="card-title">Status History</h3>
            </div>
            <div class="list-group list-group-flush">
                @foreach ($lifecycleMilestones as $milestone)
                    <div class="list-group-item d-flex align-items-baseline justify-content-between gap-3 py-2">
                        <span class="small text-secondary">{{ $milestone['label'] }}</span>
                        @if ($milestone['occurred_at'] instanceof \Illuminate\Support\Carbon)
                            <time
                                datetime="{{ $milestone['occurred_at']->toIso8601String() }}"
                                class="small fw-medium ark-money text-nowrap"
                                title="{{ $milestone['source'] }}"
                            >
                                {{ $milestone['occurred_at']->timezone($displayTimezone)->format('M j, g:i A') }}
                            </time>
                        @else
                            <span class="small text-secondary" title="{{ $milestone['note'] ?? $milestone['source'] }}">-</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @if (collect($productionMetrics)->contains(fn (array $metric): bool => $metric['duration_label'] !== null))
            <div class="card card-sm">
                <div class="card-header">
                    <h3 class="card-title">Production Metrics</h3>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($productionMetrics as $metric)
                        @if ($metric['duration_label'] !== null)
                            <div class="list-group-item d-flex align-items-baseline justify-content-between gap-3 py-2">
                                <span class="small text-secondary">{{ $metric['label'] }}</span>
                                <span class="small fw-medium ark-money text-nowrap">{{ $metric['duration_label'] }}</span>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    </section>
@endif
