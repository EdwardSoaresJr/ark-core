<x-operations.app :title="$person->name()" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="$person->name()"
        :breadcrumbs="[['label' => 'Contacts', 'url' => route('operations.directory.index')]]"
        actions-label="Contact commands"
    >
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.directory.people.correspondence', $person)" icon="message" label="Correspondence" />
            @unless ($person->merged_into_id)
                <x-tabler.page-action :href="route('operations.directory.people.edit', $person)" icon="pencil" label="Edit" primary />
            @endunless
        </x-slot:actions>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->has('merge'))
            <div class="alert alert-danger" role="alert">{{ $errors->first('merge') }}</div>
        @endif
        @if ($person->mergedInto)
            <div class="alert alert-info" role="status">
                Merged into <a href="{{ route('operations.directory.people.show', $person->mergedInto) }}">{{ $person->mergedInto->name() }}</a>.
            </div>
        @elseif ($person->isArchived())
            <div class="alert alert-warning" role="status">This contact is archived.</div>
        @endif

        <div class="row g-3">
            <div class="col-12 col-lg-5 col-xl-4">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Details</h3></div>
                    <div class="card-body">
                        @if ($person->linkedCustomer)
                            <div class="mb-2"><span class="text-secondary">Customer</span><br>
                                <a href="{{ route('operations.customers.show', $person->linkedCustomer) }}">{{ $person->linkedCustomer->name }}</a>
                            </div>
                        @endif
                        @foreach ($person->tags ?? [] as $tag)
                            <span class="badge bg-secondary-lt">{{ $tag }}</span>
                        @endforeach
                        @if (filled($person->internal_notes))
                            <hr>
                            <div class="text-secondary small">Internal notes</div>
                            <div style="white-space: pre-wrap;">{{ $person->internal_notes }}</div>
                        @endif
                        <div class="text-secondary small mt-3">Used on {{ $participantCount }} {{ \Illuminate\Support\Str::plural('repair order role', $participantCount) }}.</div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Contact info</h3></div>
                    @include('operations.directory.partials.endpoint-list', ['endpoints' => $person->endpoints])
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.directory.contact-links.claim-history', ['type' => 'person', 'id' => $person->id]) }}">
                            @csrf
                            <button class="btn btn-sm">Link past threads from this phone/email</button>
                        </form>
                        <div class="text-secondary small mt-1">Links existing threads only; nothing is copied, and shared numbers are skipped for review.</div>
                    </div>
                </div>

                @include('operations.scoped-notes.partials.scope-notes', ['scope' => 'person', 'scopeId' => $person->id])
            </div>

            <div class="col-12 col-lg-7 col-xl-8">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Organizations</h3></div>
                    @if ($person->memberships->isEmpty())
                        <div class="card-body text-secondary">Not attached to an organization.</div>
                    @else
                        <div class="list-group list-group-flush">
                            @foreach ($person->memberships as $membership)
                                <div class="list-group-item">
                                    <div class="row align-items-center">
                                        <div class="col">
                                            <a href="{{ route('operations.directory.organizations.show', $membership->organization) }}">{{ $membership->organization->name }}</a>
                                            @if (filled($membership->title))
                                                <div class="text-secondary small">{{ $membership->title }}</div>
                                            @endif
                                        </div>
                                        <div class="col-auto">
                                            <form method="POST" action="{{ route('operations.directory.memberships.destroy', $membership) }}" onsubmit="return confirm('Detach from {{ e($membership->organization->name) }}?');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-ghost-danger">Detach</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @unless ($person->merged_into_id)
                        <div class="card-footer">
                            <form method="POST" action="{{ route('operations.directory.memberships.store') }}" class="row g-2 align-items-end">
                                @csrf
                                <input type="hidden" name="person_id" value="{{ $person->id }}">
                                <div class="col-12 col-md">
                                    <label class="form-label" for="attach-org">Attach to organization</label>
                                    <select id="attach-org" name="organization_id" class="form-select" required>
                                        <option value="">Choose&hellip;</option>
                                        @foreach ($organizations as $organization)
                                            <option value="{{ $organization->id }}">{{ $organization->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="attach-title">Title</label>
                                    <input id="attach-title" name="title" class="form-control" maxlength="120">
                                </div>
                                <div class="col-auto">
                                    <button type="submit" class="btn">Attach</button>
                                </div>
                            </form>
                        </div>
                    @endunless
                </div>

                @if ($person->customerAssignments->isNotEmpty())
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Customer roles</h3></div>
                        <div class="list-group list-group-flush">
                            @foreach ($person->customerAssignments as $assignment)
                                <div class="list-group-item">
                                    <a href="{{ route('operations.customers.show', $assignment->customer) }}">{{ $assignment->customer->name }}</a>
                                    <span class="badge bg-blue-lt ms-1">{{ $assignment->role->label() }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @unless ($person->merged_into_id)
                    @include('operations.directory.partials.merge-picker', ['subject' => 'person', 'sourceId' => $person->id, 'targets' => $mergeTargets])

                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">{{ $person->isArchived() ? 'Restore' : 'Archive' }}</h3></div>
                        <div class="card-body">
                            @if ($person->isArchived())
                                <form method="POST" action="{{ route('operations.directory.people.restore', $person) }}">
                                    @csrf
                                    <button type="submit" class="btn">Restore contact</button>
                                </form>
                            @else
                                <p class="text-secondary small">Archived contacts drop out of pickers and search but stay on past repair orders.</p>
                                <form method="POST" action="{{ route('operations.directory.people.archive', $person) }}" onsubmit="return confirm('Archive {{ e($person->name()) }}?');">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger"><x-tabler.icon name="archive" /> Archive contact</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endunless

                @if ($mergeEvents->isNotEmpty())
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Merge history</h3></div>
                        <div class="list-group list-group-flush">
                            @foreach ($mergeEvents as $event)
                                <div class="list-group-item">
                                    Merged in &ldquo;{{ $event->payload['source_label'] ?? 'record #'.$event->source_id }}&rdquo;
                                    <span class="text-secondary small">{{ $event->occurred_at?->toDayDateTimeString() }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
