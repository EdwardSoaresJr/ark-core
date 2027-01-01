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

