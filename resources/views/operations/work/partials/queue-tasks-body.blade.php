@include('operations.work.partials.advisor-work-items-section', [
    'groups' => $tasks,
    'variant' => 'task',
    'empty' => ($attentionTab ?? 'open') === 'completed'
        ? 'No completed shop tasks.'
        : (($attentionTab ?? 'open') === 'snoozed'
            ? 'No snoozed shop tasks.'
            : (($attentionScope ?? 'shop') === 'mine' ? 'No tasks assigned to you.' : 'No shop tasks scheduled.')),
    'attentionScope' => $attentionScope ?? 'shop',
    'attentionSelectedId' => $attentionSelectedId ?? null,
])

@if (($appointments_enabled ?? false) && ($attentionTab ?? 'open') === 'open')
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
