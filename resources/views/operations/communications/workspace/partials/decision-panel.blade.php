@php
    $tone = (string) ($decision['tone'] ?? 'needs');
    $title = (string) ($decision['title'] ?? '');
    $age = trim((string) ($decision['age'] ?? ''));
    $prompt = trim((string) ($decision['prompt'] ?? ''));
    $lane = (string) ($decision['lane'] ?? 'needs');
    $alertTone = match ($tone) {
        'waiting' => 'alert-warning',
        'overdue' => 'alert-orange',
        'resolved' => 'alert-success',
        default => 'alert-danger',
    };
@endphp

{{-- Compact actionable alert only. No message excerpt or generic "what to do" synopsis. --}}
<section class="alert {{ $alertTone }} m-2 mb-0 py-2 small" aria-label="Follow-up" data-comms-decision="{{ $tone }}">
    <div class="fw-bold">
        {{ $title }}
        @if ($age !== '' && $tone === 'overdue')
            <span class="fw-normal text-secondary">{{ $age }}</span>
        @endif
    </div>
    @if ($tone === 'overdue' && $prompt !== '')
        <div class="text-secondary">{{ $prompt }}</div>
    @endif

    @php
        $spamUrl = filled($decision['spam_url'] ?? null) ? (string) $decision['spam_url'] : '';
    @endphp

    @if (filled($decision['check_in_url'] ?? null) || $spamUrl !== '')
        <div class="btn-list mt-2">
            @if (filled($decision['check_in_url'] ?? null))
                <a href="{{ $decision['check_in_url'] }}" class="btn btn-sm btn-primary">Check In</a>
            @endif
            @if ($spamUrl !== '')
                @include('operations.communications.workspace.partials.decision-spam', ['spamUrl' => $spamUrl])
            @endif
        </div>
    @endif
</section>
