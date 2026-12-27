@php
    /** @var array<string, mixed> $row */
@endphp

<article class="list-group-item">
    <div class="d-flex justify-content-between gap-2">
        <div>
            <span class="badge bg-azure-lt">{{ $row['source_label'] ?? 'Lead' }}</span>
            <span class="small text-secondary">{{ $row['age_label'] ?? '' }}</span>
        </div>
        <span class="small">{{ $row['state_label'] ?? '' }}</span>
    </div>
    <p class="mb-1">{{ $row['contact_name'] ?? 'Unknown' }} · {{ $row['display_phone'] ?? '-' }}</p>
    <p class="text-secondary mb-2">{{ $row['concern'] ?? '' }}</p>
    <div class="btn-list">
        @if (filled($row['reply_url'] ?? null))
            <a href="{{ $row['reply_url'] }}" class="btn btn-sm btn-primary">Reply</a>
        @endif
        <a href="{{ $row['intake_url'] ?? '#' }}" class="btn btn-sm">Check In</a>
        @if (filled($row['lead_id'] ?? null))
            <form method="POST" action="{{ route('operations.leads.state', ['lead' => $row['lead_id']]) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="state" value="contacted">
                <button type="submit" class="btn btn-sm">Contacted</button>
            </form>
            <form method="POST" action="{{ route('operations.leads.state', ['lead' => $row['lead_id']]) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="state" value="waiting_customer">
                <button type="submit" class="btn btn-sm">Waiting</button>
            </form>
            <form method="POST" action="{{ route('operations.leads.state', ['lead' => $row['lead_id']]) }}" onsubmit="return confirm('Mark this lead as lost?');">
                @csrf
                @method('PATCH')
                <input type="hidden" name="state" value="lost">
                <input type="hidden" name="lost_reason" value="Closed without RO">
                <button type="submit" class="btn btn-sm btn-outline-danger">Lost</button>
            </form>
            <form method="POST" action="{{ route('operations.leads.state', ['lead' => $row['lead_id']]) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="state" value="spam">
                <button type="submit" class="btn btn-sm">Spam</button>
            </form>
        @endif
    </div>
</article>
