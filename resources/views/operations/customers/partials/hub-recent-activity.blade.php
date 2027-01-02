@php
    $recentActivity = $customer->vehicles
        ->flatMap(function ($vehicle) use ($vehicleTimelineEntries) {
            return $vehicleTimelineEntries->get($vehicle->id, collect())->map(function (array $entry) use ($vehicle) {
                $entry['vehicle'] = $vehicle;

                return $entry;
            });
        })
        ->sortByDesc(fn (array $entry) => optional($entry['occurred_at'] ?? null)?->timestamp ?? 0)
        ->take(6)
        ->values();

    if ($recentActivity->isEmpty()) {
        $recentActivity = $customer->repairOrders
            ->map(function ($repairOrder) {
                return [
                    'title' => 'RO #'.$repairOrder->repair_order_id.' opened',
                    'detail' => $repairOrder->concern_summary ?: $repairOrder->status->label(),
                    'occurred_at' => $repairOrder->created_at,
                    'vehicle' => $repairOrder->vehicle,
                ];
            })
            ->filter(fn (array $entry) => $entry['vehicle'] !== null)
            ->take(6)
            ->values();
    }
@endphp
<section class="card" data-customer-recent-activity>
    <div class="card-header">
        <h2 class="card-title">Recent activity</h2>
    </div>
    @if ($recentActivity->isEmpty())
        <div class="card-body text-secondary">No recent activity recorded for this customer.</div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($recentActivity as $entry)
                <div class="list-group-item">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div>
                            <div class="fw-bold">{{ $entry['title'] }}</div>
                            <div class="small text-secondary">{{ $entry['detail'] }}</div>
                            <a
                                href="{{ route('operations.vehicles.show', $entry['vehicle']) }}"
                                class="small"
                            >{{ $entry['vehicle']->operational_identity }}</a>
                        </div>
                        <span class="flex-shrink-0 small text-secondary">
                            {{ $entry['occurred_at']?->timezone(config('app.display_timezone'))->format('M j, g:i A') }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</section>
