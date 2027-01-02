@php
    use Illuminate\Support\Carbon;

    $phoneCards = collect($w['cards'] ?? [])->sortBy('starts_at')->values();
    $operationMode = \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode();
    $minutesOf = fn (string $time): int => ((int) Carbon::parse($time)->format('G') * 60) + (int) Carbon::parse($time)->format('i');
    $spanLabel = fn ($cards): string => $cards->isEmpty() ? 'Open' : $cards->first()['time_label'].'–'.$cards->sortBy('ends_at')->last()['ends_label'];

    // Every booked appointment lands in exactly one section, whatever the shop's operating mode.
    $truckBooked = $phoneCards->filter(fn (array $card): bool => filled($card['service_truck_id'] ?? null));
    $bayBooked = $phoneCards->filter(fn (array $card): bool => empty($card['service_truck_id']) && filled($card['workstation_id'] ?? null));
    $unassignedCards = $phoneCards->filter(fn (array $card): bool => empty($card['workstation_id']) && empty($card['service_truck_id']));

    $lanesFor = function (array $options, $booked, string $key, string $labelKey, string $fallback) {
        $lanes = collect($options)->mapWithKeys(fn (array $option): array => [(int) $option['id'] => ['label' => $option['label'], 'cards' => collect()]]);
        foreach ($booked->groupBy(fn (array $card): int => (int) $card[$key]) as $id => $cards) {
            $lanes->put($id, ['label' => $lanes[$id]['label'] ?? ($cards->first()[$labelKey] ?? $fallback), 'cards' => $cards->values()]);
        }

        return $lanes->values();
    };
    $offersBays = $operationMode->usesBays() || $bayBooked->isNotEmpty() || empty($w['assign_options']['trucks']);
    $bayLanes = $lanesFor($offersBays ? ($w['assign_options']['workstations'] ?? []) : [], $bayBooked, 'workstation_id', 'workstation_label', 'Bay');
    $truckLanes = $lanesFor($w['assign_options']['trucks'] ?? [], $truckBooked, 'service_truck_id', 'service_truck_name', 'Truck');
    $showBays = $operationMode->usesBays() || $bayLanes->isNotEmpty();
    $showTrucks = $operationMode->usesTrucks() || $truckLanes->isNotEmpty();

    $shopNow = \App\Ark\Operations\Settings\ShopDisplayTimezone::now();
    $showPhoneNow = (string) ($w['focus_date'] ?? '') === $shopNow->toDateString();
    $phoneNowLabel = $shopNow->format('g:i A');
    $openMin = $minutesOf((string) ($w['open_time'] ?? '08:00'));
    $closeMin = $openMin + (int) ($w['grid_minutes'] ?? 540);
    $fromMin = $showPhoneNow ? max($openMin, (int) (ceil($minutesOf($shopNow->format('H:i')) / 15) * 15)) : $openMin;
    $clock = fn (int $minutes, string $format = 'g:i A'): string => Carbon::today()->addMinutes($minutes)->format($format);

    $isPastDay = (string) ($w['focus_date'] ?? '') < $shopNow->toDateString();
    $nextOpening = function ($lanes) use ($w, $minutesOf, $fromMin, $closeMin, $clock, $isPastDay): ?string {
        if ($isPastDay || ! empty($w['day_closed'])) {
            return null;
        }
        $best = null;
        foreach ($lanes as $lane) {
            $at = $fromMin;
            foreach ($lane['cards'] as $card) {
                if ($minutesOf($card['starts_at']) >= $at + 60) {
                    break;
                }
                $at = max($at, $minutesOf($card['ends_at']));
            }
            if ($at + 60 <= $closeMin && ($best === null || $at < $best[0])) {
                $best = [$at, $lane['label']];
            }
        }

        return $best ? 'Next opening · '.$best[1].' at '.$clock($best[0]) : null;
    };

    $scaleStart = (int) (floor(min($openMin, $phoneCards->map(fn ($card) => $minutesOf($card['starts_at']))->min() ?? $openMin) / 60) * 60);
    $scaleEnd = (int) (ceil(max($closeMin, $phoneCards->map(fn ($card) => $minutesOf($card['ends_at']))->max() ?? $closeMin) / 60) * 60);
    $scaleSpan = max(60, $scaleEnd - $scaleStart);
    $scaleTicks = collect([0, 1, 2, 3])->map(fn (int $i): string => $clock($scaleStart + (int) round($scaleSpan * $i / 3 / 60) * 60, 'g A'));
    $barStyle = function (array $card) use ($minutesOf, $scaleStart, $scaleSpan): string {
        $start = $minutesOf($card['starts_at']);
        $left = max(0, min(96, (($start - $scaleStart) / $scaleSpan) * 100));
        $width = max(4, min(100 - $left, (($minutesOf($card['ends_at']) - $start) / $scaleSpan) * 100));

        return 'left: '.round($left, 2).'%; width: '.round($width, 2).'%;';
    };
    $justAssigned = (int) session('assigned_appointment_id');
    $sections = array_filter([
        'bays' => $showBays ? ['title' => 'Shop bays', 'filter' => 'Bays', 'icon' => 'building', 'lanes' => $bayLanes, 'empty' => 'No bays are set up for scheduling.', 'unit' => 'appointment'] : null,
        'trucks' => $showTrucks ? ['title' => 'Service trucks', 'filter' => 'Trucks', 'icon' => 'truck', 'lanes' => $truckLanes, 'empty' => 'No service trucks are set up for scheduling.', 'unit' => 'stop'] : null,
    ]);
@endphp
<div class="ark-sched-phone" data-schedule-phone>
    @include('operations.appointments.partials.schedule-phone-nav', ['w' => $w, 'queryBase' => $queryBase ?? null])
    @if ($showPhoneNow)
        <p class="ark-flow__hint" data-schedule-phone-now>Current shop time · {{ $phoneNowLabel }}</p>
    @endif

    <div class="ark-filters ark-sched-phone__filters" data-schedule-phone-filters>
        <button type="button" class="btn btn-primary" data-phone-filter="all" aria-pressed="true">All</button>
        @foreach ($sections as $key => $section)
            <button type="button" class="btn" data-phone-filter="{{ $key }}" aria-pressed="false">{{ $section['filter'] }}</button>
        @endforeach
        <button type="button" class="btn" data-phone-filter="appointments" aria-pressed="false">Appointments</button>
    </div>

    @if (session('status'))
        <x-tabler.notice tone="success" :title="session('status')" role="status" dismissible data-schedule-phone-assigned>{{ session('assignment_summary') }}</x-tabler.notice>
    @endif
    @if (! empty($w['day_closed']))
        <x-tabler.notice tone="neutral" icon="calendar">The shop is closed on this day. Appointments can still be scheduled.</x-tabler.notice>
    @endif

    @foreach ($sections as $key => $section)
        @php $opening = $nextOpening($section['lanes']); @endphp
        <x-tabler.panel :title="$section['title']" :icon="$section['icon']" :level="3" collapsible class="ark-panel--count" data-schedule-phone-group="{{ $key }}" data-phone-section="{{ $key }}">
            <x-slot:aside><x-tabler.badge tone="action">{{ $section['lanes']->count() }}</x-tabler.badge></x-slot:aside>
            @if ($section['lanes']->isEmpty())
                <p class="ark-panel__empty">{{ $section['empty'] }}</p>
            @else
                <div class="ark-sched-phone__scale" aria-hidden="true">
                    @foreach ($scaleTicks as $tick)<span>{{ $tick }}</span>@endforeach
                </div>
                @foreach ($section['lanes'] as $lane)
                    <div class="ark-sched-lane">
                        <div class="ark-sched-lane__head">
                            <strong>{{ $lane['label'] }}</strong>
                            @if ($lane['cards']->count() > 1)
                                <span class="ark-row__detail">{{ $lane['cards']->count() }} {{ $section['unit'] }}s</span>
                            @endif
                            <span class="ark-sched-lane__time">{{ $spanLabel($lane['cards']) }}</span>
                        </div>
                        <div class="ark-timeline" aria-hidden="true">
                            @foreach ($lane['cards'] as $card)<span style="{{ $barStyle($card) }}"></span>@endforeach
                        </div>
                        @foreach ($lane['cards'] as $card)
                            <a href="{{ $card['show_url'] }}" @class(['ark-sched-lane__stop', 'is-new' => $justAssigned === (int) $card['id']])>
                                <span class="ark-row__body">
                                    <span class="ark-sched-lane__what"><strong>{{ $card['vehicle_label'] ?? $card['customer_name'] }}</strong>@if (filled($card['concern'])) · {{ $card['concern'] }}@endif</span>
                                    <span class="ark-row__detail">@if ($lane['cards']->count() > 1){{ $card['time_label'] }}–{{ $card['ends_label'] }} · @endif{{ filled($card['technician_label'] ?? null) ? $card['technician_label'] : 'No technician' }}</span>
                                </span>
                                @if ($justAssigned === (int) $card['id'])
                                    <x-tabler.badge tone="success" icon="check">Assigned</x-tabler.badge>
                                @elseif (! in_array($card['status'] ?? '', ['scheduled', 'confirmed'], true))
                                    <x-tabler.badge :tone="($card['status'] ?? '') === 'no_show' ? 'danger' : 'info'">{{ $card['status_label'] }}</x-tabler.badge>
                                @endif
                                <x-tabler.icon name="chevron-right" class="ark-row__chevron" />
                            </a>
                        @endforeach
                    </div>
                @endforeach
                @if ($opening)
                    <div class="ark-strip ark-sched-phone__opening" data-schedule-phone-next-opening><x-tabler.icon name="clock" />{{ $opening }}</div>
                @endif
            @endif
        </x-tabler.panel>
    @endforeach

    @if ($unassignedCards->isNotEmpty())
        <x-tabler.panel title="Unassigned" icon="calendar-time" :level="3" class="ark-panel--count" data-schedule-phone-unassigned data-phone-section="appointments">
            <x-slot:aside><x-tabler.badge tone="warning">{{ $unassignedCards->count() }}</x-tabler.badge></x-slot:aside>
            @foreach ($unassignedCards as $card)
                <x-tabler.row :href="$card['show_url']" :chevron="false" :title="$card['time_label'].' · '.($card['vehicle_label'] ?? $card['customer_name'])">
                    <span class="ark-row__detail">{{ $card['concern'] }}@php $placeType = \App\Ark\Operations\Booking\ServiceLocationType::tryFrom((string) ($card['service_location_type'] ?? '')); @endphp
                        @if ($placeType?->isOnSite()) <x-tabler.badge tone="warning">Mobile</x-tabler.badge>
                        @elseif ($placeType) <x-tabler.badge tone="info">In shop</x-tabler.badge>
                        @elseif ($showTrucks) <x-tabler.badge tone="neutral">Location not set</x-tabler.badge>
                        @endif</span>
                    <x-slot:actions>
                        <a href="{{ route('operations.appointments.assign.show', $card['id']) }}" class="btn btn-primary ark-btn-compact">Assign</a>
                    </x-slot:actions>
                </x-tabler.row>
            @endforeach
        </x-tabler.panel>
    @else
        <x-tabler.notice :tone="$phoneCards->isEmpty() ? 'neutral' : 'success'" :icon="$phoneCards->isEmpty() ? 'calendar' : null" data-schedule-phone-all-assigned data-phone-section="appointments">{{ $phoneCards->isEmpty() ? 'No appointments on this day' : 'All appointments assigned' }}</x-tabler.notice>
    @endif

    @if ($phoneCards->count() > $unassignedCards->count())
        <x-tabler.panel title="All appointments" icon="list" :level="3" class="ark-panel--count" data-phone-section="list" hidden>
            <x-slot:aside><x-tabler.badge tone="action">{{ $phoneCards->count() }}</x-tabler.badge></x-slot:aside>
            @foreach ($phoneCards as $card)
                <x-tabler.row :href="$card['show_url']" :title="$card['time_label'].' · '.($card['vehicle_label'] ?? $card['customer_name'])" :detail="collect([$card['concern'], $card['service_truck_name'] ?? $card['workstation_label'] ?? 'Unassigned'])->filter()->implode(' · ')" />
            @endforeach
        </x-tabler.panel>
    @endif
</div>
<script>
    (() => {
        // Returning from an assignment keeps the place the advisor left.
        const key = 'ark-schedule-scroll:' + @js((string) ($w['focus_date'] ?? ''));
        const root = document.querySelector('[data-schedule-phone]');
        try {
            root.addEventListener('click', (event) => {
                if (event.target.closest('a[href]')) sessionStorage.setItem(key, String(window.scrollY));
            });
            const saved = sessionStorage.getItem(key);
            sessionStorage.removeItem(key);
            const placed = root.querySelector('.ark-sched-lane__stop.is-new');
            if (saved !== null && placed && root.getClientRects().length) {
                requestAnimationFrame(() => window.scrollTo({ top: Number(saved) || 0, behavior: 'instant' }));
            }
        } catch (error) {}
    })();
    document.querySelectorAll('[data-phone-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            const filter = button.getAttribute('data-phone-filter');
            document.querySelectorAll('[data-phone-filter]').forEach((item) => {
                item.classList.toggle('btn-primary', item === button);
                item.setAttribute('aria-pressed', item === button ? 'true' : 'false');
            });
            document.querySelectorAll('[data-phone-section]').forEach((section) => {
                const name = section.getAttribute('data-phone-section');
                section.hidden = name === 'list' ? filter !== 'appointments' : (filter !== 'all' && name !== filter);
            });
        });
    });
</script>
