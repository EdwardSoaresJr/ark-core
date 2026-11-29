@php
    /** @var array<string, mixed>|null $panel */
@endphp

@if (is_array($panel ?? null))
    <section class="p-3 border-bottom" data-comms-follow-ups>
        <h4 class="card-title mb-2">Follow-ups</h4>

        @forelse ($panel['pending'] as $row)
            <div class="border rounded p-2 mb-2" data-comms-follow-up="{{ $row['id'] }}">
                <div class="small fw-medium">{{ $row['notes'] }}</div>
                <div class="small text-secondary">
                    {{ $row['assignee'] ?? 'Unassigned' }}
                    @if (filled($row['due_label'])) · <span @class(['text-danger' => $row['overdue']])>due {{ $row['due_label'] }}</span> @endif
                </div>
                @if ($row['can_act'])
                    <div class="d-flex flex-wrap gap-1 mt-1">
                        <form method="POST" action="{{ $row['complete_url'] }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="redirect" value="{{ $panel['redirect'] }}">
                            <button type="submit" class="btn btn-sm btn-outline-secondary" data-comms-follow-up-complete>Complete</button>
                        </form>
                        <form method="POST" action="{{ $row['cancel_url'] }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="redirect" value="{{ $panel['redirect'] }}">
                            <button type="submit" class="btn btn-sm btn-ghost-secondary" data-comms-follow-up-cancel>Cancel</button>
                        </form>
                    </div>
                    <details class="mt-1">
                        <summary class="small text-secondary" data-comms-follow-up-edit>Edit</summary>
                        <form method="POST" action="{{ $row['update_url'] }}" class="d-flex flex-column gap-1 mt-1">
                            @csrf @method('PATCH')
                            <input type="hidden" name="redirect" value="{{ $panel['redirect'] }}">
                            <textarea name="notes" rows="2" maxlength="1000" required class="form-control form-control-sm">{{ $row['notes'] }}</textarea>
                            <input type="datetime-local" name="due_at" value="{{ $row['due_input'] }}" required class="form-control form-control-sm">
                            @if ($panel['can_assign'])
                                <select name="assigned_to_user_id" class="form-select form-select-sm">
                                    <option value="" @selected($row['assignee_id'] === null)>Unassigned</option>
                                    @foreach ($panel['staff'] as $person)
                                        <option value="{{ $person['id'] }}" @selected((int) $row['assignee_id'] === $person['id'])>{{ $person['name'] }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <button type="submit" class="btn btn-sm btn-primary align-self-start">Save</button>
                        </form>
                    </details>
                @endif
            </div>
        @empty
            <div class="small text-secondary mb-2">No pending follow-ups.</div>
        @endforelse

        @if ($panel['history'] !== [])
            <div class="small text-secondary mb-2" data-comms-follow-up-history>
                @foreach ($panel['history'] as $row)
                    <div class="text-truncate" title="{{ $row['notes'] }}">
                        {{ ucfirst($row['status']) }}@if (filled($row['actor'])) by {{ $row['actor'] }}@endif · {{ $row['when'] }} · {{ $row['notes'] }}
                    </div>
                @endforeach
            </div>
        @endif

        @if ($panel['can_create'])
            <details>
                <summary class="small" data-comms-follow-up-new>New follow-up</summary>
                <form method="POST" action="{{ $panel['create_url'] }}" class="d-flex flex-column gap-1 mt-1">
                    @csrf
                    <input type="hidden" name="conversation_id" value="{{ $panel['conversation_id'] }}">
                    <input type="hidden" name="redirect" value="{{ $panel['redirect'] }}">
                    <textarea name="notes" rows="2" maxlength="1000" required placeholder="What needs to happen?" class="form-control form-control-sm"></textarea>
                    <input type="datetime-local" name="due_at" value="{{ $panel['default_due_at'] }}" required class="form-control form-control-sm">
                    @if ($panel['can_assign'])
                        <select name="assigned_to_user_id" class="form-select form-select-sm">
                            <option value="">Unassigned</option>
                            @foreach ($panel['staff'] as $person)
                                <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
                            @endforeach
                        </select>
                    @endif
                    <button type="submit" class="btn btn-sm btn-primary align-self-start">Add follow-up</button>
                </form>
            </details>
        @endif
    </section>

    <section class="p-3" data-comms-collaborators>
        <h4 class="card-title mb-2">Included staff</h4>
        @forelse ($panel['collaborators'] as $row)
            <div class="d-flex align-items-center gap-2 small mb-1" data-comms-collaborator="{{ $row['user_id'] }}">
                <span class="flex-fill">{{ $row['name'] }}</span>
                @if ($panel['can_manage_collaborators'])
                    <form method="POST" action="{{ $row['remove_url'] }}">
                        @csrf @method('DELETE')
                        <input type="hidden" name="redirect" value="{{ $panel['redirect'] }}">
                        <button type="submit" class="btn btn-sm btn-ghost-secondary" data-comms-collaborator-remove>Remove</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="small text-secondary mb-1">No one else included.</div>
        @endforelse

        @if ($panel['can_manage_collaborators'] && $panel['addable_staff'] !== [])
            <form method="POST" action="{{ $panel['add_collaborator_url'] }}" class="d-flex gap-1 mt-1" data-comms-collaborator-add>
                @csrf
                <input type="hidden" name="redirect" value="{{ $panel['redirect'] }}">
                <select name="user_id" required class="form-select form-select-sm" aria-label="Add staff">
                    <option value="">Add staff…</option>
                    @foreach ($panel['addable_staff'] as $person)
                        <option value="{{ $person['id'] }}">{{ $person['name'] }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-outline-secondary">Add</button>
            </form>
        @endif
    </section>
@endif
