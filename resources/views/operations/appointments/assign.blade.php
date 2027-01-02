@php
    use App\Ark\Operations\Settings\ShopDisplayTimezone;
    use Illuminate\Support\Carbon;

    $vehicleTitle = $appointment->vehicle
        ? trim($appointment->vehicle->year.' '.$appointment->vehicle->make.' '.$appointment->vehicle->model)
        : 'Vehicle not set yet';
    $timeLabel = ShopDisplayTimezone::format($appointment->starts_at, 'g:i A').'–'.ShopDisplayTimezone::format($appointment->ends_at, 'g:i A');
    $dayLabel = ShopDisplayTimezone::format($appointment->starts_at, 'D, M j');
    $mode = \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode();
    $scheduleUrl = route('operations.appointments.index', ['day' => $focusDate, 'view' => 'day']);
    $appointmentStart = ShopDisplayTimezone::present($appointment->starts_at)->format('Y-m-d H:i:s');
    $appointmentEnd = ShopDisplayTimezone::present($appointment->ends_at)->format('Y-m-d H:i:s');
    $others = collect($dayCards)->reject(fn (array $card): bool => (int) ($card['id'] ?? 0) === (int) $appointment->id)->sortBy('starts_at');
    $cardOverlaps = fn (array $card): bool => ($card['starts_at'] ?? '') < $appointmentEnd && ($card['ends_at'] ?? '') > $appointmentStart;

    // The current choice always stays selectable, so saving never clears it by accident.
    $withCurrent = function (array $options, $id, ?string $label, string $key = 'label') {
        $options = collect($options);
        if (filled($id) && ! $options->contains('id', (int) $id)) {
            $options->push(['id' => (int) $id, $key => $label ?: 'Current assignment']);
        }

        return $options->values();
    };
    $truckOptions = $withCurrent($assignOptions['trucks'] ?? [], $appointment->service_truck_id, $appointment->serviceTruck?->name);
    $bayOptions = $withCurrent($assignOptions['workstations'] ?? [], $appointment->workstation_id, $appointment->workstation?->name);
    $technicians = $withCurrent($assignOptions['technicians'] ?? [], $appointment->technician_user_id, $appointment->technician?->name, 'name');
    $showBays = $mode->usesBays() || filled($appointment->workstation_id) || ($truckOptions->isEmpty() && $bayOptions->isNotEmpty());

    $minutesOf = fn (string $time): int => ((int) Carbon::parse($time)->format('G') * 60) + (int) Carbon::parse($time)->format('i');
    $startMin = $minutesOf($appointmentStart);
    $endMin = max($startMin + 15, $minutesOf($appointmentEnd));
    $scaleStart = (int) (floor(min($minutesOf($openTime ?? '08:00'), $startMin) / 60) * 60);
    $scaleEnd = (int) (ceil(max($minutesOf($openTime ?? '08:00') + (int) ($gridMinutes ?? 540), $endMin) / 60) * 60);
    $scaleSpan = max(60, $scaleEnd - $scaleStart);
    $scaleTicks = collect([0, 1, 2, 3])->map(fn (int $i): string => Carbon::today()->addMinutes($scaleStart + (int) round($scaleSpan * $i / 3 / 60) * 60)->format('g A'));
    $barStyle = function (int $from, int $to) use ($scaleStart, $scaleSpan): string {
        $left = max(0, min(97, (($from - $scaleStart) / $scaleSpan) * 100));
        $width = max(3, min(100 - $left, (($to - $from) / $scaleSpan) * 100));

        return 'left: '.round($left, 2).'%; width: '.round($width, 2).'%;';
    };

    $describe = fn ($options, string $key) => $options->map(function (array $option) use ($others, $key, $cardOverlaps, $appointmentStart, $appointmentEnd): array {
        $stops = $others->filter(fn (array $card): bool => (int) ($card[$key] ?? 0) === (int) $option['id'])->values();
        $before = $stops->filter(fn (array $card): bool => $card['ends_at'] <= $appointmentStart)->sortBy('ends_at')->last();
        $after = $stops->first(fn (array $card): bool => $card['starts_at'] >= $appointmentEnd);

        return $option + ['stops' => $stops, 'overlap' => $stops->first($cardOverlaps), 'before' => $before, 'after' => $after];
    });
    $groups = collect([
        ['show' => $mode->usesTrucks() || $truckOptions->isNotEmpty(), 'name' => 'service_truck_id', 'title' => 'Service truck', 'icon' => 'truck', 'hook' => 'data-assign-trucks', 'current' => (int) $appointment->service_truck_id, 'options' => $describe($truckOptions, 'service_truck_id'), 'none' => 'No truck', 'empty' => 'No service trucks are set up for scheduling.'],
        ['show' => $showBays, 'name' => 'workstation_id', 'title' => 'Bay', 'icon' => 'building', 'hook' => 'data-assign-bays', 'current' => (int) $appointment->workstation_id, 'options' => $describe($bayOptions, 'workstation_id'), 'none' => 'Unassigned', 'empty' => 'No bays are set up for scheduling.'],
    ])->where('show', true)->sortBy(fn (array $group): bool => $group['options']->isEmpty());
    $allOptions = $groups->flatMap(fn (array $group) => $group['options']->map(fn (array $option): array => $option + ['field' => $group['name'], 'selected' => $group['current'] === (int) $option['id']]));
    $currentConflict = $allOptions->contains(fn (array $option): bool => $option['selected'] && $option['overlap']);
    $overlappingLabels = $allOptions->filter(fn (array $option): bool => (bool) $option['overlap'])->pluck('label')->values();
@endphp
<x-operations.app title="Assign appointment" ui="tabler">
    <x-tabler.page layout="focused" title="Assign appointment" :pretitle="$appointment->displayName()">
        <div class="ark-flow" data-appointment-assign>
            <x-tabler.heading title="Assign appointment" :level="2" :back-url="$scheduleUrl" back-label="Service Schedule" />

            @if ($errors->any())
                <x-tabler.notice tone="danger" role="alert">{{ $errors->first() }}</x-tabler.notice>
            @endif

            <x-tabler.panel>
                <x-tabler.row icon="car" :title="$vehicleTitle" :detail="$appointment->concern">
                    <ul class="ark-facts">
                        <li><x-tabler.icon name="calendar" />{{ $dayLabel }}</li>
                        <li><x-tabler.icon name="clock" />{{ $timeLabel }}</li>
                    </ul>
                    @if ($appointment->service_location_type?->isOnSite())
                        <x-slot:end><x-tabler.badge tone="warning">Mobile</x-tabler.badge></x-slot:end>
                    @endif
                </x-tabler.row>
            </x-tabler.panel>

            <form method="post" action="{{ route('operations.appointments.assign', $appointment) }}" class="ark-panels">
                @csrf
                @method('PATCH')
                <input type="hidden" name="day" value="{{ $focusDate }}">
                <input type="hidden" name="view" value="day">
                <input type="hidden" name="return" value="assign">

                @foreach ($groups as $group)
                    <x-tabler.panel :title="$group['title']" :icon="$group['icon']" data-assign-group="{{ $group['name'] }}">
                        <x-slot:aside><span class="ark-row__detail">{{ $group['options']->whereNull('overlap')->count() }} available</span></x-slot:aside>
                        <div role="radiogroup" aria-label="{{ $group['title'] }}">
                            @forelse ($group['options'] as $option)
                                @php
                                    $isTruck = $group['name'] === 'service_truck_id';
                                    $detail = match (true) {
                                        (bool) $option['overlap'] => 'Booked '.$option['overlap']['time_label'].'–'.$option['overlap']['ends_label'],
                                        (bool) $option['before'] => ($isTruck ? 'Previous stop ends at ' : 'Free from ').$option['before']['ends_label'],
                                        (bool) $option['after'] => 'Free until '.$option['after']['time_label'],
                                        default => $isTruck ? 'No other stops on this day' : 'Open all day',
                                    };
                                @endphp
                                <x-tabler.choice :name="$group['name']" :value="$option['id']" :title="$option['label']" :detail="$detail" :checked="$group['current'] === (int) $option['id']">
                                    <x-slot:end><x-tabler.badge :tone="$option['overlap'] ? 'warning' : 'success'">{{ $option['overlap'] ? 'Overlap' : 'Available' }}</x-tabler.badge></x-slot:end>
                                </x-tabler.choice>
                            @empty
                                <p class="ark-panel__empty">{{ $group['empty'] }}</p>
                            @endforelse
                            @if ($group['options']->isNotEmpty())
                                <x-tabler.choice :name="$group['name']" value="" :title="$group['none']" :checked="! $group['current']" />
                            @endif
                        </div>
                    </x-tabler.panel>
                @endforeach

                <x-tabler.panel title="Technician" icon="user">
                    <div class="ark-panel__body ark-form">
                        <select name="technician_user_id" class="form-select" aria-label="Technician">
                            <option value="">Unassigned</option>
                            @foreach ($technicians as $technician)
                                @php $busy = $others->contains(fn (array $card): bool => (int) ($card['technician_user_id'] ?? 0) === (int) $technician['id'] && $cardOverlaps($card)); @endphp
                                <option value="{{ $technician['id'] }}" @selected((int) $appointment->technician_user_id === (int) $technician['id'])>{{ $technician['name'] }}{{ $busy ? ' · booked at this time' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                </x-tabler.panel>

                @foreach ($allOptions as $option)
                    <x-tabler.panel :title="$option['label'].' · '.$dayLabel" icon="calendar-time" data-assign-preview="{{ $option['field'] }}:{{ $option['id'] }}" :hidden="! $option['selected']">
                        <div class="ark-panel__body">
                            <div class="ark-sched-phone__scale" aria-hidden="true">@foreach ($scaleTicks as $tick)<span>{{ $tick }}</span>@endforeach</div>
                            <div class="ark-timeline ark-timeline--tall" aria-hidden="true">
                                @foreach ($option['stops'] as $stop)<span style="{{ $barStyle($minutesOf($stop['starts_at']), $minutesOf($stop['ends_at'])) }}"></span>@endforeach
                                <span class="is-preview" style="{{ $barStyle($startMin, $endMin) }}"></span>
                            </div>
                            <p class="ark-form__hint">This appointment: {{ $timeLabel }}@if ($option['stops']->isNotEmpty()) · Also booked {{ $option['stops']->map(fn ($stop) => $stop['time_label'].'–'.$stop['ends_label'])->implode(', ') }}@endif</p>
                        </div>
                    </x-tabler.panel>
                @endforeach

                <x-tabler.notice :tone="$currentConflict || $overlappingLabels->isNotEmpty() ? 'warning' : 'success'" data-assign-conflicts>
                    @if ($currentConflict)
                        The current assignment overlaps another booking.
                    @elseif ($overlappingLabels->isNotEmpty())
                        {{ $overlappingLabels->join(', ') }} {{ $overlappingLabels->count() === 1 ? 'overlaps' : 'overlap' }} another appointment on the current day board.
                    @else
                        No scheduling conflicts on the current day board.
                    @endif
                </x-tabler.notice>
                <p class="ark-flow__hint">Saving rechecks the technician, bay, and truck. A conflict leaves the booking unchanged. Assignment does not authorize repairs.</p>

                <div class="ark-flow__bar">
                    <a href="{{ $scheduleUrl }}" class="btn ark-flow__bar-alt">Cancel</a>
                    <button type="submit" class="btn btn-primary">Assign appointment</button>
                </div>
            </form>
        </div>
        <script>
            document.querySelector('[data-appointment-assign] form')?.addEventListener('change', (event) => {
                const name = event.target.name;
                document.querySelectorAll('[data-assign-preview^="' + name + ':"]').forEach((preview) => {
                    preview.hidden = preview.getAttribute('data-assign-preview') !== name + ':' + event.target.value;
                });
            });
        </script>
    </x-tabler.page>
</x-operations.app>
