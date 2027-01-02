@php
    $phoneCards = collect($w['cards'] ?? []);
    $bayCards = $phoneCards->filter(fn (array $card): bool => filled($card['workstation_id'] ?? null))->groupBy(fn (array $card): string => (string) ($card['workstation_label'] ?? 'Bay'));
    $bayLanes = collect($w['lane_rows'] ?? [])
        ->filter(fn (array $lane): bool => str_starts_with((string) ($lane['key'] ?? ''), 'ws-') && ($lane['key'] ?? '') !== 'ws-none' && ($lane['key'] ?? '') !== 'ws-legacy')
        ->values();
    $truckCards = $phoneCards->filter(fn (array $card): bool => filled($card['service_truck_id'] ?? null))->groupBy(fn (array $card): string => (string) ($card['service_truck_name'] ?? 'Truck'));
    $unassignedCards = $phoneCards->filter(fn (array $card): bool => empty($card['workstation_id']) && empty($card['service_truck_id']));
    $openLabel = filled($w['open_time'] ?? null)
        ? \Illuminate\Support\Carbon::createFromFormat('H:i', (string) $w['open_time'])->format('g:i A')
        : '9:00 AM';
    $firstBayLabel = $bayLanes->first()['label'] ?? 'Bay 1';
    $openBayLane = $bayLanes->first(fn (array $lane): bool => collect($lane['cards'] ?? [])->isEmpty());
    $nextOpeningLabel = ! empty($w['day_closed'])
        ? 'The shop is closed on this day. Appointments can still be scheduled.'
        : ($openBayLane
            ? 'Next opening · '.($openBayLane['label'] ?? $firstBayLabel).' at '.$openLabel
            : null);
    $usesBays = \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode()->usesBays();
    $usesTrucks = \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode()->usesTrucks();
    $shopNow = \App\Ark\Operations\Settings\ShopDisplayTimezone::now();
    $showPhoneNow = (string) ($w['focus_date'] ?? '') === $shopNow->toDateString();
    $phoneNowLabel = $shopNow->format('g:i A');
    $scaleStart = 9 * 60;
    $scaleEnd = 18 * 60;
    $barStyle = function (array $card) use ($scaleStart, $scaleEnd): string {
        $start = \Illuminate\Support\Carbon::parse((string) ($card['starts_at'] ?? 'now'));
        $end = \Illuminate\Support\Carbon::parse((string) ($card['ends_at'] ?? $card['starts_at'] ?? 'now'));
        $startMin = ((int) $start->format('G') * 60) + (int) $start->format('i');
        $endMin = ((int) $end->format('G') * 60) + (int) $end->format('i');
        $span = max(1, $scaleEnd - $scaleStart);
        $left = max(0, min(100, (($startMin - $scaleStart) / $span) * 100));
        $width = max(4, min(100 - $left, (($endMin - $startMin) / $span) * 100));

        return 'left: '.$left.'%; width: '.$width.'%;';
    };
@endphp
<div class="ark-schedule-phone" data-schedule-phone>
    <div class="ark-schedule-phone__heading d-flex justify-content-between align-items-center mb-2">
        <h2 class="h3 mb-0">Service Schedule</h2>
        <a href="{{ route('operations.schedule') }}" class="btn btn-sm btn-primary">Book</a>
    </div>
    <div class="ark-schedule-phone__day" data-schedule-phone-day>
        <a href="{{ route('operations.appointments.index', ['day' => $w['nav_prev_date'] ?? null, 'view' => 'day']) }}" class="btn btn-sm btn-icon" aria-label="Previous day">‹</a>
        <span>{{ $w['focus_label'] ?? '' }}</span>
        <a href="{{ route('operations.appointments.index', ['day' => $w['nav_next_date'] ?? null, 'view' => 'day']) }}" class="btn btn-sm btn-icon" aria-label="Next day">›</a>
    </div>
    @if ($showPhoneNow)
        <div class="small text-secondary mb-2" data-schedule-phone-now>Current shop time · {{ $phoneNowLabel }}</div>
    @endif

    <div class="ark-schedule-phone__filters mb-2" data-schedule-phone-filters>
        <button type="button" class="btn btn-sm btn-primary" data-phone-filter="all">All</button>
        @if ($usesBays)
            <button type="button" class="btn btn-sm" data-phone-filter="bays">Bays</button>
        @endif
        @if ($usesTrucks)
            <button type="button" class="btn btn-sm" data-phone-filter="trucks">Trucks</button>
        @endif
        <button type="button" class="btn btn-sm" data-phone-filter="appointments">Appointments</button>
    </div>

    @if ($usesBays)
        <section class="card mb-3" data-schedule-phone-bays data-phone-section="bays">
            <div class="card-header">
                <h3 class="card-title">Shop bays</h3>
                <div class="card-actions">{{ $bayLanes->count() }}</div>
            </div>
            <div class="ark-schedule-phone__scale px-3 pt-2 text-secondary small">
                <span>9 AM</span><span>12 PM</span><span>3 PM</span><span>6 PM</span>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($bayLanes as $lane)
                    @php
                        $cards = collect($lane['cards'] ?? []);
                    @endphp
                    <div class="list-group-item{{ $cards->contains(fn (array $card): bool => filled($card['workstation_id'] ?? null)) ? ' ark-schedule-phone__assigned' : '' }}">
                        <div class="d-flex justify-content-between gap-2">
                            <div class="fw-medium">{{ $lane['label'] }}</div>
                            <div class="small text-secondary">
                                @if ($cards->isNotEmpty())
                                    {{ $cards->first()['time_label'] ?? '' }}–{{ $cards->sortBy('ends_at')->last()['ends_label'] ?? '' }}
                                @else
                                    Open
                                @endif
                            </div>
                        </div>
                        @forelse ($cards as $card)
                            <a href="{{ $card['show_url'] }}" class="d-block mt-1">
                                {{ $card['vehicle_label'] ?? 'Vehicle' }} · {{ $card['concern'] }}
                            </a>
                            <div class="d-flex justify-content-between gap-2 mt-1">
                                <span class="small text-secondary">{{ filled($card['technician_label'] ?? null) ? $card['technician_label'] : 'Unassigned' }}</span>
                                @if (filled($card['workstation_id'] ?? null))
                                    <span class="badge bg-green-lt">Assigned</span>
                                @endif
                            </div>
                            <div class="ark-schedule-phone__bar" aria-hidden="true"><span style="{{ $barStyle($card) }}"></span></div>
                        @empty
                            <div class="small text-secondary mt-1">No appointment</div>
                        @endforelse
                    </div>
                @empty
                    <div class="list-group-item text-secondary">No bay appointments on this day.</div>
                @endforelse
            </div>
            @if (filled($nextOpeningLabel))
                <div class="card-body py-2 small" data-schedule-phone-next-opening>{{ $nextOpeningLabel }}</div>
            @endif
        </section>
    @endif

    @if ($usesTrucks)
        <section class="card mb-3" data-schedule-phone-trucks data-phone-section="trucks">
            <div class="card-header">
                <h3 class="card-title">Service trucks</h3>
                <div class="card-actions">{{ $truckCards->count() }}</div>
            </div>
            <div class="ark-schedule-phone__scale px-3 pt-2 text-secondary small">
                <span>9 AM</span><span>12 PM</span><span>3 PM</span><span>6 PM</span>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($truckCards as $truckLabel => $cards)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between gap-2">
                            <div class="fw-medium">{{ $truckLabel }} · {{ $cards->count() }} {{ $cards->count() === 1 ? 'stop' : 'stops' }}</div>
                            <div class="small text-secondary">{{ $cards->sortBy('starts_at')->first()['time_label'] ?? '' }}–{{ $cards->sortBy('ends_at')->last()['ends_label'] ?? '' }}</div>
                        </div>
                        @foreach ($cards->sortBy('starts_at') as $card)
                            <a href="{{ $card['show_url'] }}" class="d-block mt-2">
                                <span class="fw-medium">{{ $card['vehicle_label'] ?? $card['customer_name'] }}</span>
                                <span class="d-block small">{{ $card['concern'] }}</span>
                                <span class="d-block small text-secondary">{{ $card['time_label'] }}–{{ $card['ends_label'] }}@if (filled($card['technician_label'] ?? null)) · {{ $card['technician_label'] }}@endif</span>
                            </a>
                            <div class="ark-schedule-phone__bar" aria-hidden="true"><span style="{{ $barStyle($card) }}"></span></div>
                        @endforeach
                    </div>
                @empty
                    <div class="list-group-item text-secondary">No truck appointments on this day.</div>
                @endforelse
            </div>
        </section>
    @endif

    <section class="card mb-3" data-schedule-phone-unassigned data-phone-section="appointments">
        <div class="card-header">
            <h3 class="card-title">Unassigned</h3>
            <div class="card-actions">{{ $unassignedCards->count() }}</div>
        </div>
        <div class="list-group list-group-flush">
            @forelse ($unassignedCards as $card)
                <div class="list-group-item">
                    <div class="fw-medium">{{ $card['time_label'] }} · {{ $card['vehicle_label'] ?? $card['customer_name'] }}</div>
                    <div class="small text-secondary">{{ $card['concern'] }}</div>
                    @if (in_array(($card['service_location_type'] ?? null), ['customer_site', 'fleet_site'], true))
                        <span class="badge bg-yellow-lt">Mobile</span>
                    @endif
                    <div class="btn-list mt-2">
                        <a href="{{ $card['show_url'] }}" class="btn btn-sm">Open</a>
                        <a href="{{ route('operations.appointments.assign.show', $card['id']) }}" class="btn btn-sm btn-primary">Assign</a>
                    </div>
                </div>
            @empty
                <div class="list-group-item text-secondary" data-schedule-phone-all-assigned>
                    @if ($phoneCards->isEmpty())
                        No appointments on this day
                    @else
                        All appointments assigned
                    @endif
                </div>
            @endforelse
        </div>
    </section>
</div>
<script>
    document.querySelectorAll('[data-phone-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            const filter = button.getAttribute('data-phone-filter');
            document.querySelectorAll('[data-phone-filter]').forEach((item) => item.classList.toggle('btn-primary', item === button));
            document.querySelectorAll('[data-phone-section]').forEach((section) => {
                section.hidden = filter !== 'all' && section.getAttribute('data-phone-section') !== filter;
            });
        });
    });
</script>
