{{-- Soft-delete / tombstone / restore / purge-request controls (Communications Release 3B). --}}
@php
    /** @var \App\Ark\Operations\Conversations\ConversationMessage|null $message */
    /** @var array<string, mixed> $tombstone */
    /** @var bool $canSoftDelete */
@endphp

@if (($tombstone['is_deleted'] ?? false) && $message !== null)
    <p class="mb-0 text-secondary fst-italic" data-comms-tombstone>{{ $tombstone['label'] }}</p>
    @if ($tombstone['show_reason'] ?? false)
        <div class="mt-1 small text-secondary" data-comms-tombstone-reason>Reason: {{ $tombstone['reason'] }}</div>
    @endif
    @if (($tombstone['can_restore'] ?? false) || ($tombstone['can_request_purge'] ?? false))
        <div class="btn-list mt-2" data-comms-tombstone-actions>
            @if ($tombstone['can_restore'] ?? false)
                <form method="POST" action="{{ route('operations.conversations.messages.restore', ['conversation' => $message->conversation_id, 'message' => $message->id]) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm">Restore</button>
                </form>
            @endif
            @if ($tombstone['can_request_purge'] ?? false)
                <form method="POST" action="{{ route('operations.conversations.messages.purge-request', ['conversation' => $message->conversation_id, 'message' => $message->id]) }}" class="d-flex flex-wrap gap-1 align-items-center">
                    @csrf
                    <input type="text" name="reason" class="form-control form-control-sm" style="min-width: 12rem" placeholder="Permanent deletion reason" required maxlength="2000">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Request permanent deletion</button>
                </form>
            @endif
        </div>
    @endif
@elseif ($canSoftDelete && $message !== null)
    <div class="dropdown mt-1 px-1" data-comms-message-actions>
        <button type="button" class="btn btn-sm btn-ghost-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Message actions">
            Actions
        </button>
        <div class="dropdown-menu">
            <form method="POST" action="{{ route('operations.conversations.messages.delete', ['conversation' => $message->conversation_id, 'message' => $message->id]) }}">
                @csrf
                <input type="hidden" name="reason" value="">
                <button type="submit" class="dropdown-item text-danger" onclick="return confirm('Remove this message from ordinary view? Authorized staff can restore it.');">
                    Delete message
                </button>
            </form>
        </div>
    </div>
@endif
