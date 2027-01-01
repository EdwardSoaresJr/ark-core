@php
    $vehicleTitle = $appointment->vehicle
        ? trim($appointment->vehicle->year.' '.$appointment->vehicle->make.' '.$appointment->vehicle->model)
        : 'Vehicle not set yet';
    $timeLabel = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'g:i A').'–'.\App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->ends_at, 'g:i A');
    $dayLabel = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'D, M j');
    $usesTrucks = \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode()->usesTrucks();
    $usesBays = \App\Ark\Operations\Settings\ShopSettings::current()->serviceOperationMode()->usesBays();
    $cards = collect($dayCards);
    $appointmentStart = \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->starts_at)->format('Y-m-d H:i:s');
    $appointmentEnd = \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->ends_at)->format('Y-m-d H:i:s');
    $cardOverlaps = function (array $card) use ($appointment, $appointmentStart, $appointmentEnd): bool {
        return (int) ($card['id'] ?? 0) !== (int) $appointment->id
            && ($card['starts_at'] ?? '') < $appointmentEnd
            && ($card['ends_at'] ?? '') > $appointmentStart;
    };
    $currentBayConflict = filled($appointment->workstation_id) && $cards->contains(
        fn (array $card): bool => (int) ($card['workstation_id'] ?? 0) === (int) $appointment->workstation_id && $cardOverlaps($card)
    );
    $currentTruckConflict = filled($appointment->service_truck_id) && $cards->contains(
        fn (array $card): bool => (int) ($card['service_truck_id'] ?? 0) === (int) $appointment->service_truck_id && $cardOverlaps($card)
    );
@endphp
<x-operations.app title="Assign appointment" ui="tabler">
    <x-tabler.page layout="focused" title="Assign appointment" :pretitle="$appointment->displayName()">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.appointments.index', ['day' => $focusDate, 'view' => 'day'])" icon="arrow-left" label="Cancel" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-appointment-assign>
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <section class="card mb-3">
                <div class="card-body">
                    <div class="fw-semibold">{{ $vehicleTitle }}</div>
                    <div class="text-secondary">{{ $appointment->concern }}</div>
                    <div>{{ $dayLabel }} · {{ $timeLabel }}</div>
                    @if ($appointment->service_location_type?->isOnSite())
                        <span class="badge bg-yellow-lt">Mobile</span>
                    @endif
                </div>
            </section>

            <form method="post" action="{{ route('operations.appointments.assign', $appointment) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="day" value="{{ $focusDate }}">
                <input type="hidden" name="view" value="day">
                <input type="hidden" name="return" value="assign">

                @if ($usesTrucks)
                    <section class="card mb-3">
                        <div class="card-header">
                            <h2 class="card-title">Service truck</h2>
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach (($assignOptions['trucks'] ?? []) as $truck)
                                @php
                                    $truckStops = $cards->filter(fn (array $card): bool => (int) ($card['service_truck_id'] ?? 0) === (int) $truck['id'] && (int) ($card['id'] ?? 0) !== (int) $appointment->id);
                                    $lastStop = $truckStops->sortBy('ends_at')->last();
                                @endphp
                                <label class="list-group-item">
                                    <input class="form-check-input me-2" type="radio" name="service_truck_id" value="{{ $truck['id'] }}" @checked((int) $appointment->service_truck_id === (int) $truck['id'])>
                                    <span class="fw-medium">{{ $truck['label'] }}</span>
                                    <span class="d-block small text-secondary">
                                        {{ $lastStop ? 'Previous stop ends at '.$lastStop['ends_label'] : 'No earlier stop on this day' }}
                                    </span>
                                    @php
                                        $appointmentStart = \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->starts_at)->format('Y-m-d H:i:s');
                                        $appointmentEnd = \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->ends_at)->format('Y-m-d H:i:s');
                                        $overlap = $truckStops->contains(function (array $card) use ($appointmentStart, $appointmentEnd): bool {
                                            return ($card['starts_at'] ?? '') < $appointmentEnd
                                                && ($card['ends_at'] ?? '') > $appointmentStart;
                                        });
                                    @endphp
                                    @if ($overlap)
                                        <span class="d-block small text-warning">Overlaps another stop on this truck</span>
                                    @else
                                        <span class="d-block small text-secondary">No overlap on the current day board. Saving rechecks the booking.</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($usesBays)
                    @php
                        $bayOptions = collect($assignOptions['workstations'] ?? []);
                        $availableBayCount = $bayOptions->filter(function (array $bay) use ($cards, $cardOverlaps): bool {
                            return ! $cards->contains(fn (array $card): bool => (int) ($card['workstation_id'] ?? 0) === (int) $bay['id'] && $cardOverlaps($card));
                        })->count();
                    @endphp
                    <section class="card mb-3" data-assign-bays>
                        <div class="card-header">
                            <h2 class="card-title">Bay</h2>
                            <div class="card-actions">{{ $availableBayCount }} available</div>
                        </div>
                        <div class="list-group list-group-flush">
                            <label class="list-group-item">
                                <input class="form-check-input me-2" type="radio" name="workstation_id" value="" @checked(empty($appointment->workstation_id))>
                                <span class="fw-medium">Unassigned</span>
                            </label>
                            @foreach ($bayOptions as $bay)
                                @php
                                    $bayStops = $cards->filter(fn (array $card): bool => (int) ($card['workstation_id'] ?? 0) === (int) $bay['id'] && (int) ($card['id'] ?? 0) !== (int) $appointment->id);
                                    $overlap = $bayStops->contains(fn (array $card): bool => $cardOverlaps($card));
                                @endphp
                                <label class="list-group-item">
                                    <input class="form-check-input me-2" type="radio" name="workstation_id" value="{{ $bay['id'] }}" @checked((int) $appointment->workstation_id === (int) $bay['id'])>
                                    <span class="fw-medium">{{ $bay['label'] }}</span>
                                    @if ($overlap)
                                        <span class="badge bg-yellow-lt ms-2">Overlap</span>
                                        <span class="d-block small text-warning">Overlaps another appointment in this bay</span>
                                    @else
                                        <span class="badge bg-green-lt ms-2">Available</span>
                                        <span class="d-block small text-secondary" data-assign-bay-clear>No overlap on the current day board. Saving rechecks the booking.</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="card mb-3">
                    <div class="card-header">
                        <h2 class="card-title">Technician</h2>
                    </div>
                    <div class="card-body">
                        <select name="technician_user_id" class="form-select">
                            <option value="">Unassigned</option>
                            @foreach (($assignOptions['technicians'] ?? []) as $technician)
                                <option value="{{ $technician['id'] }}" @selected((int) $appointment->technician_user_id === (int) $technician['id'])>{{ $technician['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>

                <p class="text-secondary">Saving rechecks the technician, bay, and truck. A conflict leaves the booking unchanged. Assignment does not authorize repairs.</p>
                @php
                    $overlappingBayLabels = $usesBays
                        ? collect($assignOptions['workstations'] ?? [])->filter(function (array $bay) use ($cards, $cardOverlaps): bool {
                            return $cards->contains(fn (array $card): bool => (int) ($card['workstation_id'] ?? 0) === (int) $bay['id'] && $cardOverlaps($card));
                        })->pluck('label')->values()
                        : collect();
                @endphp
                <p class="mb-3" data-assign-conflicts>
                    @if ($currentBayConflict || $currentTruckConflict)
                        The current assignment overlaps another booking. Saving rechecks the booking.
                    @elseif ($overlappingBayLabels->isNotEmpty())
                        {{ $overlappingBayLabels->join(', ') }} {{ $overlappingBayLabels->count() === 1 ? 'overlaps' : 'overlap' }} another appointment on the current day board. Saving rechecks the booking.
                    @else
                        No scheduling conflicts on the current day board. Saving rechecks the booking.
                    @endif
                </p>
                <div class="ark-assign-appointment__actions">
                    <button type="submit" class="btn btn-primary">Assign appointment</button>
                    <a href="{{ route('operations.appointments.index', ['day' => $focusDate, 'view' => 'day']) }}" class="btn">Cancel</a>
                </div>
            </form>
        </div>
    </x-tabler.page>
</x-operations.app>
