@php
    $monthLabel = \Illuminate\Support\Carbon::parse($w['focus_date'])->format('F Y');
    $waiting = array_values(array_filter(
        $w['cards'] ?? [],
        fn (array $card): bool => empty($card['workstation_id']) && empty($card['technician_user_id']) && empty($card['service_truck_id']),
    ));
@endphp
<aside class="ark-schedule-rail" data-schedule-rail>
    <section class="card" data-schedule-mini-month>
        <div class="card-header">
            <h2 class="card-title">{{ $monthLabel }}</h2>
        </div>
        <div class="card-body">
            <div class="ark-schedule-mini-month" role="grid" aria-label="{{ $monthLabel }}">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                    <div class="ark-schedule-mini-month__dow">{{ $weekday }}</div>
                @endforeach
                @foreach ($w['month_weeks'] ?? [] as $week)
                    @foreach ($week['days'] as $day)
                        <a
                            href="{{ route('operations.appointments.index', array_merge($queryBase, ['day' => $day['date'], 'view' => 'day'])) }}"
                            @class([
                                'ark-schedule-mini-month__day',
                                'is-outside' => empty($day['in_month']),
                                'is-focus' => ($day['date'] ?? '') === ($w['focus_date'] ?? ''),
                                'has-work' => (int) ($day['count'] ?? 0) > 0,
                            ])
                        >{{ $day['day_label'] ?? '' }}</a>
                    @endforeach
                @endforeach
            </div>
        </div>
    </section>

    <section class="card" data-schedule-waiting>
        <div class="card-header">
            <h2 class="card-title">Waiting list</h2>
            <span class="badge bg-orange-lt">{{ count($waiting) }}</span>
        </div>
        @if ($waiting === [])
            <div class="card-body text-secondary">No unassigned appointments on this day.</div>
        @else
            <div class="list-group list-group-flush">
                @foreach ($waiting as $card)
                    <div class="list-group-item" data-schedule-waiting-row="{{ $card['id'] ?? '' }}">
                        <div class="fw-bold">{{ $card['customer_name'] ?? 'Customer' }}</div>
                        <div class="small text-secondary">
                            @if (filled($card['repair_order_number'] ?? null))
                                RO #{{ $card['repair_order_number'] }}
                                ·
                            @endif
                            {{ $card['vehicle_label'] ?? 'Vehicle not recorded' }}
                        </div>
                        @if (filled($card['concern'] ?? null))
                            <div class="small">{{ $card['concern'] }}</div>
                        @endif
                        <div class="btn-list mt-2">
                            @if (filled($card['show_url'] ?? null))
                                <a href="{{ $card['show_url'] }}" class="btn btn-sm">Open</a>
                            @endif
                            @if (filled($card['show_url'] ?? null))
                                <a href="{{ $card['show_url'] }}?edit=1" class="btn btn-sm btn-outline-secondary">Assign</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</aside>
