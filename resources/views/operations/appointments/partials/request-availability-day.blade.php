@php
    /** @var array{requestable: bool, weekly_enabled: bool, exception: \App\Ark\Operations\Appointments\AppointmentRequestException|null} $requestDayStatus */
    $exception = $requestDayStatus['exception'] ?? null;
    $requestable = (bool) ($requestDayStatus['requestable'] ?? false);
    $weeklyEnabled = (bool) ($requestDayStatus['weekly_enabled'] ?? false);
    $focusDate = $w['focus_date'] ?? null;
    $lens = ($w['lens'] ?? 'agenda') !== 'agenda' ? ($w['lens'] ?? null) : null;
    $boardView = filled($w['view'] ?? null) ? ($w['view'] ?? null) : null;
@endphp

@if (filled($focusDate))
    <x-tabler.panel title="Appointment Requests" icon="calendar-stats" collapsible :open="(bool) $exception" data-schedule-request-availability>
        <x-slot:aside><x-tabler.badge :tone="$requestable ? 'success' : 'neutral'">{{ $requestable ? 'On' : 'Off' }}</x-tabler.badge></x-slot:aside>
        <div class="ark-panel__body ark-sched-requests">
            <div>
                <div class="fw-bold">{{ $requestable ? 'Accepting public requests this day' : 'Not accepting public requests this day' }}</div>
                <p class="ark-flow__hint">
                    Controls appointment request availability. Does not change Business Hours or staff scheduling.
                    @if ($exception)
                        · Override: {{ $exception->mode }}@if (filled($exception->reason)) ({{ $exception->reason }})@endif
                    @elseif (! $weeklyEnabled)
                        · Weekly default: off
                    @else
                        · Weekly default: on
                    @endif
                </p>
            </div>
            <form method="POST" action="{{ route('operations.appointments.request-availability') }}" class="ark-sched-requests">
                @csrf
                <input type="hidden" name="date" value="{{ $focusDate }}">
                @if ($lens)
                    <input type="hidden" name="lens" value="{{ $lens }}">
                @endif
                @if ($boardView)
                    <input type="hidden" name="view" value="{{ $boardView }}">
                @endif
                <input type="hidden" name="mode" value="{{ $requestable ? 'disable' : 'enable' }}">
                @if ($requestable)
                    <div>
                        <label class="form-label" for="schedule-request-reason">Reason (Optional)</label>
                        <input id="schedule-request-reason" type="text" name="reason" maxlength="255" placeholder="Fully booked, short staffed…" class="form-control">
                    </div>
                    <button type="submit" class="btn btn-outline-warning">Disable Appointment Requests</button>
                @else
                    <button type="submit" class="btn btn-success">Accept Appointment Requests This Day</button>
                @endif
            </form>
            @if ($exception)
                <form method="POST" action="{{ route('operations.appointments.request-availability') }}" class="ark-sched-requests">
                @csrf
                <input type="hidden" name="date" value="{{ $focusDate }}">
                @if ($lens)
                    <input type="hidden" name="lens" value="{{ $lens }}">
                @endif
                @if ($boardView)
                    <input type="hidden" name="view" value="{{ $boardView }}">
                @endif
                <input type="hidden" name="mode" value="clear">
                    <button type="submit" class="btn">Clear Override</button>
                </form>
            @endif
        </div>
    </x-tabler.panel>
@endif
