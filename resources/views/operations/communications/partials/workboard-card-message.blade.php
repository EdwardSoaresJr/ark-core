@php
    /** @var array<string, mixed> $row */
@endphp

<article class="list-group-item">
    <div class="d-flex justify-content-between gap-2">
        <div>
            <span class="badge bg-azure-lt">{{ $row['channel_label'] ?? 'Message' }}</span>
            <span class="small text-secondary">{{ $row['age_label'] ?? '' }}</span>
        </div>
        <span class="small">{{ $row['state_label'] ?? 'Unread' }}</span>
    </div>
    <p class="mb-1">{{ $row['headline'] ?? 'Customer' }} · {{ $row['display_phone'] ?? '' }}</p>
    <p class="text-secondary mb-2">{{ $row['snippet'] ?? '' }}</p>
    @if (filled($row['context_summary'] ?? null))
        <p class="small text-secondary mb-2">{{ $row['context_summary'] }}</p>
    @endif
    <div class="btn-list">
        @if (filled($row['reply_url'] ?? null))
            <a href="{{ $row['reply_url'] }}" class="btn btn-sm btn-primary">Reply</a>
        @endif
        @if (filled($row['customer_url'] ?? null))
            <a href="{{ $row['customer_url'] }}" class="btn btn-sm">Customer</a>
        @endif
        @if (filled($row['primary_ro_url'] ?? null))
            <a href="{{ $row['primary_ro_url'] }}" class="btn btn-sm">RO</a>
        @endif
        @if (($row['show_mark_read_action'] ?? false) && filled($row['conversation_id'] ?? null))
            <form method="POST" action="{{ route('operations.conversations.read', ['conversation' => $row['conversation_id']]) }}">
                @csrf
                <button type="submit" class="btn btn-sm">Mark Read</button>
            </form>
        @endif
    </div>
</article>
