@php
    $railFocus = \Illuminate\Support\Carbon::parse($w['focus_date']);
    $monthLabel = $railFocus->format('F Y');
    $waiting = array_values(array_filter(
        $w['cards'] ?? [],
        fn (array $card): bool => empty($card['workstation_id']) && empty($card['technician_user_id']) && empty($card['service_truck_id']),
    ));
@endphp
<aside class="ark-schedule-rail" data-schedule-rail>
    <x-tabler.panel :title="$monthLabel" class="ark-schedule-rail__desktop" data-schedule-mini-month>
        <x-slot:aside>
            <a href="{{ route('operations.appointments.index', array_merge($queryBase, ['day' => $railFocus->copy()->subMonthNoOverflow()->toDateString()])) }}" class="btn btn-icon ark-btn-compact" aria-label="Previous month"><x-tabler.icon name="chevron-left" /></a>
            <a href="{{ route('operations.appointments.index', array_merge($queryBase, ['day' => $railFocus->copy()->addMonthNoOverflow()->toDateString()])) }}" class="btn btn-icon ark-btn-compact" aria-label="Next month"><x-tabler.icon name="chevron-right" /></a>
        </x-slot:aside>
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
                            'is-today' => ($day['date'] ?? '') === ($w['today_date'] ?? ''),
                            'has-work' => (int) ($day['count'] ?? 0) > 0,
                        ])
                    >{{ $day['day_label'] ?? '' }}</a>
                @endforeach
            @endforeach
        </div>
    </x-tabler.panel>

    <x-tabler.panel title="Waiting list" icon="clock" class="ark-schedule-rail__desktop" data-schedule-waiting>
        <x-slot:aside><x-tabler.badge :tone="count($waiting) ? 'warning' : 'neutral'">{{ count($waiting) }}</x-tabler.badge></x-slot:aside>
        @forelse ($waiting as $card)
            <x-tabler.row :href="$card['show_url'] ?? null" :chevron="false" :title="$card['customer_name'] ?? 'Customer'" data-schedule-waiting-row="{{ $card['id'] ?? '' }}">
                <span class="ark-row__detail">@if (filled($card['repair_order_number'] ?? null))RO #{{ $card['repair_order_number'] }} · @endif{{ $card['vehicle_label'] ?? 'Vehicle not recorded' }}</span>
                @if (filled($card['concern'] ?? null))
                    <span class="ark-row__detail">{{ $card['concern'] }}</span>
                @endif
                <x-slot:actions>
                        <a href="{{ route('operations.appointments.assign.show', $card['id']) }}" class="btn ark-btn-outline ark-btn-compact">Assign</a>
                </x-slot:actions>
            </x-tabler.row>
        @empty
            <p class="ark-panel__empty">No unassigned appointments on this day.</p>
        @endforelse
    </x-tabler.panel>

    @include('operations.appointments.partials.booking-requests', [
        'bookingRequests' => $bookingRequests ?? ['count' => 0, 'for_day' => 0, 'rows' => []],
        'focusDate' => $w['focus_date'] ?? null,
    ])

    @include('operations.appointments.partials.capacity-rail', ['rail' => $w['capacity_rail']])

    @include('operations.appointments.partials.request-availability-day', [
        'w' => $w,
        'requestDayStatus' => $requestDayStatus ?? ['requestable' => false, 'weekly_enabled' => false, 'exception' => null],
    ])
</aside>
