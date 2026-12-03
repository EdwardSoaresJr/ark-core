@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag;
    use App\Ark\Operations\Directory\DirectoryOrganization;
    use App\Ark\Operations\Directory\DirectoryPerson;
    use App\Ark\Operations\ScopedNotes\Queries\ScopedNotesQuery;
    use App\Ark\Operations\ScopedNotes\ScopedNoteAuthorization;
    use App\Ark\Operations\ScopedNotes\ScopedNoteTargets;
    use App\Ark\Runtime\Authorization\ArkCapability;

    /** Staff-only notes about this visit, its vehicle, customer, and participants. */
    $notesUser = auth()->user();
    $notesQuery = app(ScopedNotesQuery::class);
    $notesAuth = app(ScopedNoteAuthorization::class);
    $noteTargets = app(ScopedNoteTargets::class);
    $noteEntries = $notesQuery->forRepairOrder($repairOrder);
    $linkableNotes = $notesQuery->linkableForRepairOrder($repairOrder);
    $canWriteNotes = (bool) $notesUser?->can(ArkCapability::RepairOrdersManage->value);
    $directoryTargets = collect();
    if ($notesUser?->can(ArkCapability::DirectoryManage->value)) {
        $directoryTargets = DirectoryOrganization::query()->whereIn('id', $noteTargets->organizationIds($repairOrder))->get()
            ->map(fn ($org) => ['value' => 'organization:'.$org->id, 'label' => $org->displayName().' (organization)'])
            ->concat(DirectoryPerson::query()->whereIn('id', $noteTargets->personIds($repairOrder))->get()
                ->map(fn ($person) => ['value' => 'person:'.$person->id, 'label' => $person->name().' (contact)']));
    }
@endphp

<section class="card card-sm" data-ro-scoped-notes>
    <div class="card-header">
        <div>
            <h3 class="card-title">Notes</h3>
            <p class="card-subtitle">Internal only. Vehicle and customer notes carry across visits; they are never shown to the customer.</p>
        </div>
    </div>

    @if ($errors->has('note'))
        <div class="card-body py-2"><div class="text-danger small" data-scoped-note-error>{{ $errors->first('note') }}</div></div>
    @endif

    <div class="list-group list-group-flush">
        @forelse ($noteEntries as $entry)
            @php($note = $entry->note)
            @php($canActOnNote = $notesAuth->canWrite($notesUser, $note->scope_type))
            <div class="list-group-item" data-scoped-note="{{ $note->id }}">
                <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                    <span class="badge bg-secondary-lt">{{ $entry->originLabel() }}</span>
                    @if ($note->pinned)<span class="badge bg-blue-lt">Pinned</span>@endif
                    @if ($note->resolved_at)<span class="badge bg-green-lt">Resolved</span>@endif
                    <span class="small text-secondary ms-auto">{{ $note->createdBy?->name ?? 'Staff' }} · {{ $note->created_at?->diffForHumans() }}</span>
                </div>
                <div class="small" style="white-space: pre-line">{{ $entry->body() }}</div>
                @if ($canActOnNote)
                    <div class="btn-list mt-2">
                        <form method="post" action="{{ route($note->pinned ? 'operations.scoped-notes.unpin' : 'operations.scoped-notes.pin', $note) }}">@csrf
                            <button class="btn btn-sm btn-ghost-secondary">{{ $note->pinned ? 'Unpin' : 'Pin' }}</button>
                        </form>
                        <form method="post" action="{{ route($note->resolved_at ? 'operations.scoped-notes.reopen' : 'operations.scoped-notes.resolve', $note) }}">@csrf
                            <button class="btn btn-sm btn-ghost-secondary">{{ $note->resolved_at ? 'Reopen' : 'Resolve' }}</button>
                        </form>
                        <form method="post" action="{{ route('operations.scoped-notes.archive', $note) }}">@csrf
                            <button class="btn btn-sm btn-ghost-secondary">Archive</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="list-group-item small text-secondary">No notes yet for this visit, vehicle, or customer.</div>
        @endforelse
    </div>

    @if ($canWriteNotes)
        <div class="card-body border-top">
            <form method="post" action="{{ route('operations.repair-orders.scoped-notes.store', $repairOrder) }}" data-scoped-note-form>
                @csrf
                <div class="subheader mb-2">Add a note</div>
                <div class="mb-2">
                    <label class="form-label small mb-1" for="scoped-note-target-{{ $repairOrder->id }}">About</label>
                    <select name="target" id="scoped-note-target-{{ $repairOrder->id }}" class="form-select form-select-sm" data-scoped-note-scope>
                        @php($defaultTarget = old('target', $repairOrder->vehicle_id ? 'vehicle' : 'repair_order'))
                        @if ($repairOrder->vehicle_id)<option value="vehicle" @selected($defaultTarget === 'vehicle')>This vehicle (remembered on future visits)</option>@endif
                        <option value="repair_order" @selected($defaultTarget === 'repair_order')>This repair order only</option>
                        @if ($repairOrder->customer_id)<option value="customer" @selected($defaultTarget === 'customer')>The customer</option>@endif
                        @foreach ($directoryTargets as $target)
                            <option value="{{ $target['value'] }}" @selected($defaultTarget === $target['value'])>{{ $target['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <textarea name="body" class="form-control form-control-sm mb-2" rows="3" maxlength="5000" required placeholder="What should the next person know?">{{ old('body') }}</textarea>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="pinned" value="1">
                        <span class="form-check-label small">Pin as an alert</span>
                    </label>
                    <button class="btn btn-sm btn-primary ms-auto">Add note</button>
                </div>
            </form>
        </div>

        @if ($linkableNotes->isNotEmpty())
            <div class="card-body border-top" data-scoped-note-linkable>
                <div class="subheader mb-2">Link an existing note to this repair order</div>
                @foreach ($linkableNotes as $linkable)
                    <form method="post" action="{{ route('operations.repair-orders.scoped-notes.link', [$repairOrder, $linkable]) }}" class="d-flex align-items-start gap-2 mb-2">
                        @csrf
                        <div class="small flex-fill min-w-0">
                            <span class="badge bg-secondary-lt me-1">{{ $linkable->scope_type->label() }}</span>{{ \Illuminate\Support\Str::limit($linkable->body, 120) }}
                        </div>
                        <label class="form-check mb-0 flex-shrink-0">
                            <input class="form-check-input" type="checkbox" name="snapshot" value="1">
                            <span class="form-check-label small">Freeze wording</span>
                        </label>
                        <button class="btn btn-sm flex-shrink-0">Link</button>
                    </form>
                @endforeach
            </div>
        @endif
    @endif
</section>
