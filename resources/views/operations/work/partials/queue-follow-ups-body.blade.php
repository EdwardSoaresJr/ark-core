@include('operations.work.partials.advisor-work-items-section', [
    'groups' => $follow_ups,
    'variant' => 'follow-up',
    'empty' => ($attentionScope ?? 'shop') === 'mine' ? 'No follow-ups assigned to you.' : 'No customer follow-ups scheduled.',
    'attentionScope' => $attentionScope ?? 'shop',
    'attentionSelectedId' => $attentionSelectedId ?? null,
])
