@php
    /** @var array<string, mixed> $insight */
    $suggestedReply = trim((string) ($insight['suggested_reply'] ?? ''));
    $followUpNotes = trim((string) ($insight['follow_up_notes'] ?? ''));
    $summary = trim((string) ($insight['summary'] ?? ''));
    $entityKey = (string) ($entityKey ?? $insight['entity_key'] ?? '');
    $nudgeKey = (string) ($insight['nudge_key'] ?? 'conversation.sms_analysis_follow_up');
    $composerTarget = (string) ($composerTarget ?? 'sms');
    $isCallNote = $composerTarget === 'call-note';
@endphp

<section class="card mb-3" aria-label="Analysis Insight">
    <div class="card-header">
        <div>
            <div class="subheader">{{ $insight['channel'] ?? 'Analysis' }} insight</div>
            @if (($insight['follow_up_needed'] ?? false) === true)
                <span class="badge bg-yellow-lt">Follow-Up Suggested</span>
            @endif
        </div>
    </div>
    <div class="card-body">
        @if ($summary !== '')
            <p class="mb-2">{{ $summary }}</p>
        @endif

        @if ($followUpNotes !== '' && $followUpNotes !== $summary)
            <p class="text-secondary mb-2">{{ $followUpNotes }}</p>
        @endif

        @if ($suggestedReply !== '')
            <div class="border rounded p-2">
                <p class="subheader mb-1">{{ $isCallNote ? 'Suggested Note' : 'Suggested Reply' }}</p>
                <p class="mb-2">{{ $suggestedReply }}</p>
                <a
                    href="{{ $isCallNote ? '#comms-call-note-composer' : '#comms-thread-composer' }}"
                    class="btn btn-sm btn-primary"
                    x-data
                    @if ($isCallNote)
                        @click.prevent="
                            const form = document.getElementById('comms-call-note-composer');
                            const input = form?.querySelector('textarea[name=body]');
                            if (input) { input.value = @js($suggestedReply); input.focus(); }
                            const nudgeKey = form?.querySelector('input[name=nudge_key]');
                            if (nudgeKey) { nudgeKey.value = @js($nudgeKey); }
                            form?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        "
                    @else
                        @click.prevent="
                            window.dispatchEvent(new CustomEvent('ark:prefill-comms-composer', { detail: { body: @js($suggestedReply), nudgeKey: @js($nudgeKey), entityKey: @js($entityKey) } }));
                            document.getElementById('comms-thread-composer')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        "
                    @endif
                >{{ $isCallNote ? 'Use in call note' : 'Use in composer' }}</a>
            </div>
        @endif
    </div>
</section>
