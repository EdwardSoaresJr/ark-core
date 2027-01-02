@php
    $slotHeight = (int) round($w['slot_minutes'] * $pxPerMinute);
    $shopNow = \App\Ark\Operations\Settings\ShopDisplayTimezone::now();
    $focusDate = (string) ($w['focus_date'] ?? '');
    $openAt = \Illuminate\Support\Carbon::parse($focusDate.' '.($w['open_time'] ?? '08:00'), $shopNow->timezone);
    $isToday = $focusDate === $shopNow->toDateString();
    $nowMinutes = $isToday ? $openAt->diffInMinutes($shopNow, false) : -1;
    $showNowLine = $nowMinutes >= 0 && $nowMinutes <= (int) ($w['grid_minutes'] ?? 540);
    $nowTop = (int) round(max(0, $nowMinutes) * $pxPerMinute);
    $nowLabel = $shopNow->format('g:i A');
@endphp

<div
    class="card"
    x-data="arkScheduleAppointmentPopover"
    :style="{ '--ark-cal-pop-top': popTop + 'px', '--ark-cal-pop-left': popLeft + 'px' }"
    @click="close()"
    @click.outside="close()"
    @keydown.escape.window="close()"
    @scroll.window="reposition()"
    @scroll.capture="reposition()"
    @resize.window="reposition()"
    data-schedule-board="day"
>
    @if (($w['total_count'] ?? 0) === 0)
        <div class="card-body border-bottom py-2">
            <div class="fw-medium">No appointments yet.</div>
            <div class="small text-secondary">{{ ! empty($w['day_closed']) ? 'The shop is closed on this day. Appointments can still be scheduled.' : 'Click a time slot below, or use Schedule to book the next drop-off.' }}</div>
        </div>
    @endif
    @if ($isToday)
        <div class="card-body border-bottom py-2 small text-secondary" data-schedule-day-now>Current shop time · {{ $nowLabel }}</div>
    @endif
    <div class="ark-cal-day" style="--ark-cal-grid-height: {{ $gridHeight }}px;">
        <div class="ark-cal-day__times" aria-hidden="true">
            <div class="ark-cal-day__head"></div>
            @foreach ($w['slots'] as $slot)
                <div class="ark-cal-day__tick" style="height: {{ $slotHeight }}px;">{{ $slot['label'] }}</div>
            @endforeach
        </div>

        @foreach ($w['lane_rows'] as $lane)
            @php
                $laneTechnician = collect($lane['cards'])->pluck('technician_label')->filter()->unique()->implode(', ');
            @endphp
            <div class="ark-cal-day__lane" style="--ark-cal-lane-columns: {{ max(1, (int) collect($lane['cards'])->max('column_count')) }};" data-schedule-lane>
                <div class="ark-cal-day__head">
                    <x-tabler.icon :name="filled($lane['resource_id'] ?? null) && str_starts_with((string) $lane['key'], 'ws-') ? 'building' : 'calendar'" />
                    <strong>{{ $lane['label'] }}</strong>
                    @if ($laneTechnician !== '')
                        <span class="ark-cal-day__tech">{{ $laneTechnician }}</span>
                    @endif
                </div>
                <div class="ark-cal-day__body">
                    @if ($showNowLine)
                        <div class="ark-cal-now" style="top: {{ $nowTop }}px;" data-schedule-now>
                            <span class="ark-cal-now__label">{{ $nowLabel }}</span>
                        </div>
                    @endif
                    @foreach ($w['slots'] as $slot)
                        <a
                            href="{{ route('operations.schedule', [
                                'starts_at' => $slot['starts_at'],
                                'ends_at' => $slot['ends_at'],
                            ]) }}"
                            class="ark-cal-slot"
                            style="height: {{ $slotHeight }}px;"
                            title="Schedule {{ $slot['label'] }}"
                            data-schedule-slot
                        ><span class="visually-hidden">Schedule {{ $slot['label'] }}</span></a>
                    @endforeach

                    @foreach ($lane['cards'] as $card)
                        @include('operations.appointments.partials.calendar-card', [
                            'card' => $card,
                            'pxPerMinute' => $pxPerMinute,
                        ])
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>
