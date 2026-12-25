@php
    /** @var array<string, mixed> $row */
@endphp

<article class="list-group-item">
    <div class="d-flex justify-content-between gap-2">
        <div>
            <span class="badge bg-secondary-lt">{{ $row['channel_label'] ?? 'Unknown' }}</span>
            <span class="small text-secondary">{{ $row['age_label'] ?? '' }}</span>
        </div>
        <span class="small">Unmatched</span>
    </div>
    <p class="mb-1">{{ $row['headline'] ?? 'Unknown' }} · {{ $row['display_phone'] ?? '' }}</p>
    <p class="text-secondary mb-2">{{ $row['snippet'] ?? '' }}</p>
    <div class="btn-list">
        @if (filled($row['reply_url'] ?? null))
            <a href="{{ $row['reply_url'] }}" class="btn btn-sm btn-primary">Reply</a>
        @endif
        @if (filled($row['create_lead_url'] ?? null))
            <a href="{{ $row['create_lead_url'] }}" class="btn btn-sm">Check In</a>
        @endif
        @if (($row['show_mark_read_action'] ?? false) && filled($row['conversation_id'] ?? null))
            <form method="POST" action="{{ route('operations.conversations.read', ['conversation' => $row['conversation_id']]) }}">
                @csrf
                <button type="submit" class="btn btn-sm">Mark Read</button>
            </form>
        @endif
    </div>
</article>
