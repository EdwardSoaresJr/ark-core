@include('operations.work.partials.advisor-scheduled-decisions-section', [
    'groups' => $scheduled_decisions,
    'empty' => 'No customer decisions waiting on a scheduled day.',
])

@if ($appointments_enabled ?? false)
    <div class="card-body border-top d-flex flex-wrap align-items-center gap-2" data-work-schedule>
        <div class="me-auto">
            <div class="subheader">Schedule</div>
            <div class="small text-secondary">Next seven days of appointments. Opening a task does not contact the customer.</div>
        </div>
        <div class="btn-list">
            <a href="{{ route('operations.appointments.index') }}" class="btn btn-sm">Full Schedule</a>
            <a href="{{ route('operations.appointments.create') }}" class="btn btn-sm">Schedule</a>
        </div>
    </div>
    @include('operations.appointments.partials.schedule-list', [
        'groups' => $schedule,
    ])
@endif
