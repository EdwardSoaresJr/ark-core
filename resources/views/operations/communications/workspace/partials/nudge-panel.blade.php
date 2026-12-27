@php
    /** @var array<string, mixed> $nudge */
    /** @var string $section */
    use Illuminate\Support\Str;

    $action = $nudge['primary_action'] ?? null;
    $draftReply = trim((string) ($nudge['draft_reply'] ?? ''));
@endphp

<section class="card mb-3" aria-label="Suggested Next Step">
    <div class="card-header">
        <div>
            <div class="subheader">Suggested Next Step</div>
            <h4 class="card-title mb-0">{{ $nudge['headline'] ?? 'Follow up' }}</h4>
        </div>
    </div>
    <div class="card-body">
        <p class="mb-2">{{ $nudge['message'] ?? '' }}</p>

        @if (filled($nudge['rationale'] ?? null))
            <p class="text-secondary mb-2">{{ $nudge['rationale'] }}</p>
        @endif

        @if ($draftReply !== '')
            <p class="mb-2">{{ Str::limit($draftReply, 180) }}</p>
        @endif

        <div class="btn-list">
            @if (is_array($action))
                @if (($action['type'] ?? '') === 'link')
                    <a href="{{ $action['url'] }}" class="btn btn-primary">{{ $action['label'] ?? 'Open' }}</a>
                @elseif (($action['type'] ?? '') === 'anchor')
                    <a
                        href="{{ $action['url'] ?? '#' }}"
                        class="btn btn-primary"
                        @if ($draftReply !== '' && str_contains((string) ($action['url'] ?? ''), 'comms-call-note-composer'))
                            x-data
                            @click.prevent="
                                const form = document.getElementById('comms-call-note-composer');
                                const input = form?.querySelector('textarea[name=body]');
                                if (input) { input.value = @js($draftReply); input.focus(); }
                                const nudgeKey = form?.querySelector('input[name=nudge_key]');
                                if (nudgeKey) { nudgeKey.value = @js($nudge['key'] ?? 'call.log_note'); }
                                form?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            "
                        @endif
                    >{{ $action['label'] ?? 'Go' }}</a>
                @elseif (($action['type'] ?? '') === 'composer')
                    <a
                        href="{{ $action['url'] ?? '#comms-thread-composer' }}"
                        class="btn btn-primary"
                        @if ($draftReply !== '')
                            x-data
                            @click.prevent="
                                window.dispatchEvent(new CustomEvent('ark:prefill-comms-composer', { detail: { body: @js($draftReply), nudgeKey: @js($nudge['key'] ?? ''), entityKey: @js($nudge['entity_key'] ?? '') } }));
                                document.getElementById('comms-thread-composer')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            "
                        @endif
                    >{{ $action['label'] ?? 'Reply' }}</a>
                @elseif (in_array($action['type'] ?? '', ['form', 'redirect_form'], true))
                    <form
                        method="{{ $action['method'] ?? 'POST' }}"
                        action="{{ $action['url'] }}"
                        class="d-inline"
                    >
                        @csrf
                        @foreach ($action['fields'] ?? [] as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <input type="hidden" name="section" value="{{ $section }}">
                        <button type="submit" class="btn btn-primary">{{ $action['label'] ?? 'Continue' }}</button>
                    </form>
                @endif
            @endif

            <form
                method="POST"
                action="{{ route('operations.communications.nudge.dismiss') }}"
                class="d-inline"
            >
                @csrf
                <input type="hidden" name="entity_key" value="{{ $nudge['entity_key'] ?? '' }}">
                <input type="hidden" name="nudge_key" value="{{ $nudge['key'] ?? '' }}">
                <input type="hidden" name="section" value="{{ $section }}">
                <button type="submit" class="btn">Not Now</button>
            </form>
        </div>
    </div>
</section>
