@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag;
    use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
    use App\Ark\Operations\ScopedNotes\Queries\ScopedNotesQuery;
    use App\Ark\Operations\ScopedNotes\ScopedNoteAuthorization;

    /** Staff-only notes for one directory person or organization (or customer/vehicle). Expects $scope and $scopeId. */
    $noteScope = $scope instanceof ScopedNoteScope ? $scope : ScopedNoteScope::from((string) $scope);
    $scopeNotes = app(ScopedNotesQuery::class)->forScope($noteScope, (int) $scopeId);
    $scopeAuth = app(ScopedNoteAuthorization::class);
    $canWriteScopeNotes = $scopeAuth->canWrite(auth()->user(), $noteScope);
@endphp
<div class="card mb-3" data-scope-notes="{{ $noteScope->value }}:{{ $scopeId }}">
    <div class="card-header"><h3 class="card-title">Notes</h3></div>
    @if ($errors->has('note'))
        <div class="card-body py-2 text-danger small">{{ $errors->first('note') }}</div>
    @endif
    <div class="list-group list-group-flush">
        @forelse ($scopeNotes as $note)
            <div class="list-group-item" data-scoped-note="{{ $note->id }}">
                <div class="d-flex flex-wrap gap-1 mb-1">
                    @if ($note->pinned)<span class="badge bg-blue-lt">Pinned</span>@endif
                    @if ($note->resolved_at)<span class="badge bg-green-lt">Resolved</span>@endif
                    <span class="small text-secondary ms-auto">{{ $note->createdBy?->name ?? 'Staff' }} · {{ $note->created_at?->diffForHumans() }}</span>
                </div>
                <div class="small" style="white-space: pre-line">{{ $note->body }}</div>
                @if ($canWriteScopeNotes)
                    <div class="btn-list mt-2">
                        <form method="post" action="{{ route($note->pinned ? 'operations.scoped-notes.unpin' : 'operations.scoped-notes.pin', $note) }}">@csrf
                            <button class="btn btn-sm btn-ghost-secondary">{{ $note->pinned ? 'Unpin' : 'Pin' }}</button></form>
                        <form method="post" action="{{ route($note->resolved_at ? 'operations.scoped-notes.reopen' : 'operations.scoped-notes.resolve', $note) }}">@csrf
                            <button class="btn btn-sm btn-ghost-secondary">{{ $note->resolved_at ? 'Reopen' : 'Resolve' }}</button></form>
                        <form method="post" action="{{ route('operations.scoped-notes.archive', $note) }}">@csrf
                            <button class="btn btn-sm btn-ghost-secondary">Archive</button></form>
                    </div>
                @endif
            </div>
        @empty
            <div class="list-group-item small text-secondary">No notes yet. Notes here are internal only.</div>
        @endforelse
    </div>
    @if ($canWriteScopeNotes)
        <form method="post" action="{{ route('operations.scoped-notes.store') }}" class="card-body border-top">
            @csrf
            <input type="hidden" name="scope" value="{{ $noteScope->value }}">
            <input type="hidden" name="scope_id" value="{{ $scopeId }}">
            <textarea name="body" class="form-control form-control-sm mb-2" rows="2" maxlength="5000" required placeholder="Add an internal note"></textarea>
            <div class="d-flex align-items-center gap-3">
                <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="pinned" value="1"><span class="form-check-label small">Pin</span></label>
                <button class="btn btn-sm btn-primary ms-auto">Add note</button>
            </div>
        </form>
    @endif
</div>
