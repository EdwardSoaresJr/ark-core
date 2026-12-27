@props(['pollerOnly' => false, 'ui' => 'tabler'])

@can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
    @php
        $markWorkedUrl = str_replace('0', '__CALL_SESSION__', route('operations.telephony.call-queue.worked', ['callSession' => 0]));
        $claimUrl = str_replace('0', '__CALL_SESSION__', route('operations.telephony.calls.claim', ['callSession' => 0]));
        $markReadUrl = str_replace('0', '__CONVERSATION__', route('operations.conversations.read', ['conversation' => 0]));

        // Poller chrome only - share Attention with ops layout (never includeRecentActivity).
        // Full-panel mode still needs recent activity for SSR bootstrap.
        $previousLastSeen = request()->attributes->get('operations.previous_last_seen_at');
        $previousLastSeenAt = $previousLastSeen instanceof \Illuminate\Support\Carbon
            ? $previousLastSeen
            : (is_string($previousLastSeen) ? \Illuminate\Support\Carbon::parse($previousLastSeen) : null);
        $resolver = app(\App\Ark\Operations\Communications\CommunicationsQueueResolver::class);
        $callQueuePayload = $pollerOnly
            ? $resolver->resolveAttention(request()->user(), $previousLastSeenAt)
            : $resolver->resolve(request()->user(), $previousLastSeenAt);
        $callQueueCount = (int) ($callQueuePayload['count'] ?? 0);
        $callQueueSummary = $callQueuePayload['summary'] ?? [];
        $callQueueTriggerClass = match ($callQueueSummary['urgency'] ?? 'idle') {
            'live' => 'ops-call-queue__trigger--live',
            'attention' => 'ops-call-queue__trigger--attention',
            default => 'ops-call-queue__trigger--idle',
        };
        $callQueueCountClass = match (true) {
            ($callQueueSummary['has_live_calls'] ?? false) => 'ops-call-queue__count--live',
            ($callQueueSummary['since_last_shift_count'] ?? 0) > 0 => 'ops-call-queue__count--shift',
            $callQueueCount > 0 => 'ops-call-queue__count--attention',
            default => '',
        };
        $callQueueTriggerTitle = $callQueueCount === 0
            ? 'Attention - nothing needs attention'
            : 'Attention - '.implode(' · ', array_filter([
                $callQueueSummary['trigger_label'] ?? '',
                $callQueueSummary['breakdown_label'] ?? '',
            ]));
        $callQueueBootstrap = [
            'count' => $callQueueCount,
            'summary' => $callQueueSummary,
            'items' => $callQueuePayload['items'] ?? [],
            'calls' => $callQueuePayload['calls'] ?? [],
            'messages' => $callQueuePayload['messages'] ?? [],
            'queue_url' => $callQueuePayload['queue_url'] ?? '',
        ];
    @endphp
    <script type="application/json" id="ark-call-queue-bootstrap">@json($callQueueBootstrap)</script>
    <div
        data-call-queue-root
        x-data="arkCallQueue()"
        @click.outside="open = false"
        class="d-none"
        aria-hidden="true"
    ></div>
@endcan
