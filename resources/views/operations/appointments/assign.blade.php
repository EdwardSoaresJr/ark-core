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
    // A window of a few hours around this appointment.
    $scaleStart = max(0, (int) (floor($startMin / 60) * 60) - 60);
    $scaleEnd = min(1440, max($scaleStart + 240, (int) (ceil($endMin / 60) * 60) + 60));
    $scaleSpan = max(60, $scaleEnd - $scaleStart);
    $tickStep = max(60, (int) (ceil($scaleSpan / 4 / 60) * 60));
    $scaleTicks = collect(range($scaleStart, $scaleEnd, $tickStep));
    $dayPart = $startMin < 720 ? 'Morning' : ($startMin < 1020 ? 'Afternoon' : 'Evening');
    $inScale = fn (array $card): bool => $minutesOf($card['ends_at']) > $scaleStart && $minutesOf($card['starts_at']) < $scaleEnd;
    $barStyle = function (int $from, int $to) use ($scaleStart, $scaleEnd, $scaleSpan): string {
        $from = max($scaleStart, $from);
        $to = min($scaleEnd, $to);
        $left = max(0, min(97, (($from - $scaleStart) / $scaleSpan) * 100));
        $width = max(3, min(100 - $left, (($to - $from) / $scaleSpan) * 100));

        return 'left: '.round($left, 2).'%; width: '.round($width, 2).'%;';
    };
    $initials = fn (string $name): string => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

    $describe = fn ($options, string $key) => $options->map(function (array $option) use ($others, $key, $cardOverlaps, $appointmentStart, $appointmentEnd): array {
        $stops = $others->filter(fn (array $card): bool => (int) ($card[$key] ?? 0) === (int) $option['id'])->values();
        $before = $stops->filter(fn (array $card): bool => $card['ends_at'] <= $appointmentStart)->sortBy('ends_at')->last();
        $after = $stops->first(fn (array $card): bool => $card['starts_at'] >= $appointmentEnd);

        return $option + ['stops' => $stops, 'overlap' => $stops->first($cardOverlaps), 'before' => $before, 'after' => $after];
    });
    $groups = collect([
        ['show' => $mode->usesTrucks() || $truckOptions->isNotEmpty(), 'name' => 'service_truck_id', 'title' => 'Service truck', 'icon' => 'truck', 'hook' => 'data-assign-trucks', 'current' => (int) $appointment->service_truck_id, 'options' => $describe($truckOptions, 'service_truck_id'), 'none' => 'No truck', 'empty' => 'No service trucks are set up for scheduling.'],
        ['show' => $showBays, 'name' => 'workstation_id', 'title' => 'Bay', 'icon' => 'building', 'hook' => 'data-assign-bays', 'current' => (int) $appointment->workstation_id, 'options' => $describe($bayOptions, 'workstation_id'), 'none' => 'Unassigned', 'empty' => 'No bays are set up for scheduling.'],
    ])->where('show', true)->values();
    if ($groups->contains(fn (array $group): bool => $group['options']->isNotEmpty())) {
        $groups = $groups->filter(fn (array $group): bool => $group['options']->isNotEmpty())->values();
    }
    $allOptions = $groups->flatMap(fn (array $group) => $group['options']->map(fn (array $option): array => $option + ['field' => $group['name'], 'selected' => $group['current'] === (int) $option['id']]));
    $currentConflict = $allOptions->contains(fn (array $option): bool => $option['selected'] && $option['overlap']);
    $overlappingLabels = $allOptions->filter(fn (array $option): bool => (bool) $option['overlap'])->pluck('label')->values();
    $hasChoice = $allOptions->contains('selected', true);
    $technicianOptions = $describe($technicians, 'technician_user_id');
    $currentTechnician = $technicianOptions->firstWhere('id', (int) $appointment->technician_user_id);
    $backdrop = collect($dayCards)->sortBy('starts_at')->take(4);
@endphp
<x-operations.app title="Assign appointment" ui="tabler">
    <x-tabler.page layout="focused" title="Assign appointment" :pretitle="$appointment->displayName()">
        <div class="ark-sheet-stage">
            <div class="ark-sheet-backdrop" aria-hidden="true" inert>
                <span class="ark-sheet-backdrop__title">Service Schedule</span>
                <span class="ark-sheet-backdrop__day"><x-tabler.icon name="calendar" />{{ $dayLabel }}</span>
                @foreach ($backdrop as $card)
                    <span class="ark-sheet-backdrop__row"><strong>{{ $card['time_label'] }}</strong>{{ $card['vehicle_label'] ?? $card['customer_name'] }}</span>
                @endforeach
            </div>
            <a href="{{ $scheduleUrl }}" class="ark-sheet-scrim" tabindex="-1" aria-hidden="true"></a>

        <div class="ark-flow ark-sheet" data-appointment-assign>
            <header class="ark-sheet__head">
                <h2 class="ark-sheet__title">Assign appointment</h2>
                <a href="{{ $scheduleUrl }}" class="ark-sheet__close" aria-label="Close and return to Service Schedule" title="Close"><x-tabler.icon name="x" /></a>
            </header>

            @if ($errors->any())
                <x-tabler.notice tone="danger" role="alert">{{ $errors->first() }}</x-tabler.notice>
            @endif

            <x-tabler.panel class="ark-assign-summary">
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
                    <section class="ark-assign-group" data-assign-group="{{ $group['name'] }}">
                        <div class="ark-assign-group__head">
                            <h3>{{ $group['title'] }}</h3>
                            @if ($group['options']->isNotEmpty())
                                <span>{{ $group['options']->whereNull('overlap')->count() }} available</span>
                            @endif
                        </div>
                        @if ($group['options']->isEmpty())
                            <p class="ark-flow__hint">{{ $group['empty'] }}</p>
                        @else
                            <div class="ark-choices" role="radiogroup" aria-label="{{ $group['title'] }}">
                                @foreach ($group['options'] as $option)
                                    @php
                                        $isTruck = $group['name'] === 'service_truck_id';
                                        $detail = match (true) {
                                            (bool) $option['overlap'] => 'Booked '.$option['overlap']['time_label'].'–'.$option['overlap']['ends_label'],
                                            (bool) $option['before'] => ($isTruck ? 'Previous stop ends at ' : 'Free from ').$option['before']['ends_label'],
                                            (bool) $option['after'] => 'Free until '.$option['after']['time_label'],
                                            default => $isTruck ? 'No other stops on this day' : 'Open all day',
                                        };
                                    @endphp
                                    <x-tabler.choice :name="$group['name']" :value="$option['id']" :icon="$group['icon']" :title="$option['label']" :detail="$detail" :checked="$group['current'] === (int) $option['id']">
                                        <x-slot:end><x-tabler.badge :tone="$option['overlap'] ? 'warning' : 'success'">{{ $option['overlap'] ? 'Overlap' : 'Available' }}</x-tabler.badge></x-slot:end>
                                    </x-tabler.choice>
                                @endforeach
                                <x-tabler.choice class="ark-choice--quiet" :name="$group['name']" value="" icon="circle-dashed" :title="$group['none']" :checked="! $group['current']" />
                            </div>
                        @endif
                    </section>
                @endforeach

                <section class="ark-assign-group" data-assign-technician>
                    <div class="ark-assign-group__head"><label for="assign-technician">Technician</label></div>
                    <div class="ark-person-select">
                        <span class="ark-person-select__avatar" aria-hidden="true" data-assign-avatar>
                            <span data-assign-initials @if (! $currentTechnician) hidden @endif>{{ $currentTechnician ? $initials($currentTechnician['name']) : '' }}</span>
                            <span data-assign-nobody @if ($currentTechnician) hidden @endif><x-tabler.icon name="user" /></span>
                        </span>
                        <select id="assign-technician" name="technician_user_id" class="form-select">
                            <option value="" data-initials="">Unassigned</option>
                            @foreach ($technicianOptions as $technician)
                                <option value="{{ $technician['id'] }}" data-initials="{{ $initials($technician['name']) }}" @selected((int) $appointment->technician_user_id === (int) $technician['id'])>{{ $technician['name'] }}{{ $technician['overlap'] ? ' · booked at this time' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach ($technicianOptions->whereNotNull('overlap') as $technician)
                        <x-tabler.notice tone="warning" data-assign-tech-conflict="{{ $technician['id'] }}" :hidden="(int) $appointment->technician_user_id !== (int) $technician['id']">{{ $technician['name'] }} is booked {{ $technician['overlap']['time_label'] }}–{{ $technician['overlap']['ends_label'] }}.</x-tabler.notice>
                    @endforeach
                </section>

                @foreach ($allOptions as $option)
                    <section class="ark-assign-preview" data-assign-preview="{{ $option['field'] }}:{{ $option['id'] }}" @if (! $option['selected']) hidden @endif>
                        <h3><x-tabler.icon name="calendar-time" />{{ $option['label'] }} · {{ $dayPart }}</h3>
                        <div class="ark-assign-preview__scale" aria-hidden="true">
                            @foreach ($scaleTicks as $tick)<span style="left: {{ round((($tick - $scaleStart) / $scaleSpan) * 100, 2) }}%;">{{ Carbon::today()->addMinutes($tick)->format('g A') }}</span>@endforeach
                        </div>
                        <div class="ark-timeline ark-timeline--tall" aria-hidden="true">
                            @foreach ($option['stops']->filter($inScale) as $stop)<span style="{{ $barStyle($minutesOf($stop['starts_at']), $minutesOf($stop['ends_at'])) }}"></span>@endforeach
                            <span class="is-preview" style="{{ $barStyle($startMin, $endMin) }}"></span>
                        </div>
                        <p class="ark-form__hint">This appointment: {{ $timeLabel }}@if ($option['stops']->isNotEmpty()) · Also booked {{ $option['stops']->map(fn ($stop) => $stop['time_label'].'–'.$stop['ends_label'])->implode(', ') }}@endif</p>
                        <x-tabler.notice :tone="$option['overlap'] ? 'warning' : 'success'" data-assign-check>
                            @if ($option['overlap'])
                                {{ $option['label'] }} is already booked {{ $option['overlap']['time_label'] }}–{{ $option['overlap']['ends_label'] }}.
                            @else
                                No conflicts for {{ $option['label'] }} at this time.
                            @endif
                        </x-tabler.notice>
                    </section>
                @endforeach

                <x-tabler.notice :tone="$currentConflict || $overlappingLabels->isNotEmpty() ? 'warning' : 'success'" data-assign-conflicts :hidden="$hasChoice">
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
        </div>
        <script>
            (() => {
                const form = document.querySelector('[data-appointment-assign] form');
                if (! form) return;
                const sync = () => {
                    let chosen = false;
                    form.querySelectorAll('[data-assign-preview]').forEach((preview) => {
                        const [name, id] = preview.getAttribute('data-assign-preview').split(':');
                        const picked = form.querySelector('input[name="' + name + '"]:checked');
                        preview.hidden = ! picked || picked.value !== id;
                        chosen = chosen || ! preview.hidden;
                    });
                    form.querySelector('[data-assign-conflicts]').hidden = chosen;
                    const select = form.querySelector('#assign-technician');
                    const initials = select.selectedOptions[0]?.dataset.initials || '';
                    const letters = form.querySelector('[data-assign-initials]');
                    letters.textContent = initials;
                    letters.hidden = initials === '';
                    form.querySelector('[data-assign-nobody]').hidden = initials !== '';
                    form.querySelectorAll('[data-assign-tech-conflict]').forEach((row) => {
                        row.hidden = row.getAttribute('data-assign-tech-conflict') !== select.value;
                    });
                };
                form.addEventListener('change', sync);
                sync();
            })();
        </script>
    </x-tabler.page>
</x-operations.app>
