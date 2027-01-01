@php
    $unassignedStops = $serviceSchedule['unassigned'] ?? [];
    $canAssign = ! empty($serviceSchedule['can_assign']);
    $assignOptions = $serviceSchedule['assign_options'] ?? ['technicians' => [], 'workstations' => [], 'trucks' => []];
@endphp
@if ($unassignedStops !== [])
    <div class="ark-shop-dashboard__unassigned" data-schedule-unassigned>
        <strong>Unassigned</strong>
        @foreach ($unassignedStops as $stop)
            <div class="ark-shop-dashboard__route-stop">
                <strong>{{ $stop['time'] }}</strong>
                <div>
                    <div>{{ $stop['customer'] }} · {{ $stop['vehicle'] }}</div>
                    <div>{{ $stop['service'] !== '' ? $stop['service'] : 'Appointment' }}@if (($stop['technician'] ?? '') !== '') · {{ $stop['technician'] }}@endif @if (($stop['ends'] ?? '') !== '') · {{ $stop['time'] }}–{{ $stop['ends'] }}@endif</div>
                    @if (($stop['type_label'] ?? '') !== '')
                        <div class="ark-shop-dashboard__unassigned-type">{{ $stop['type_label'] }}</div>
                    @endif
                    @if ($canAssign && ($stop['id'] ?? 0) > 0)
                        <form method="POST" action="{{ route('operations.appointments.assign', $stop['id']) }}" class="ark-shop-dashboard__assign">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="return" value="today">
                            <label class="visually-hidden" for="dashboard-assign-tech-{{ $stop['id'] }}">Technician</label>
                            <select id="dashboard-assign-tech-{{ $stop['id'] }}" name="technician_user_id" class="form-select form-select-sm">
                                <option value="">Technician</option>
                                @foreach ($assignOptions['technicians'] as $technician)
                                    <option value="{{ $technician['id'] }}">{{ $technician['name'] }}</option>
                                @endforeach
                            </select>
                            @if (! empty($serviceSchedule['uses_bays']))
                                <label class="visually-hidden" for="dashboard-assign-bay-{{ $stop['id'] }}">Bay</label>
                                <select id="dashboard-assign-bay-{{ $stop['id'] }}" name="workstation_id" class="form-select form-select-sm">
                                    <option value="">Bay</option>
                                    @foreach ($assignOptions['workstations'] as $bay)
                                        <option value="{{ $bay['id'] }}">{{ $bay['label'] }}</option>
                                    @endforeach
                                </select>
                            @endif
                            @if (! empty($serviceSchedule['uses_trucks']))
                                <label class="visually-hidden" for="dashboard-assign-truck-{{ $stop['id'] }}">Truck</label>
                                <select id="dashboard-assign-truck-{{ $stop['id'] }}" name="service_truck_id" class="form-select form-select-sm">
                                    <option value="">Truck</option>
                                    @foreach ($assignOptions['trucks'] as $truck)
                                        <option value="{{ $truck['id'] }}">{{ $truck['label'] }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <button type="submit" class="btn btn-sm btn-primary">Assign</button>
                        </form>
                    @elseif (($stop['url'] ?? '') !== '')
                        <a href="{{ $stop['url'] }}">Open appointment</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
