<x-operations.app :title="$organization->name" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="$organization->name"
        :breadcrumbs="[['label' => 'Contacts', 'url' => route('operations.directory.index')]]"
        actions-label="Organization commands"
    >
        <x-slot:actions>
            @unless ($organization->merged_into_id)
                <x-tabler.page-action :href="route('operations.directory.organizations.edit', $organization)" icon="pencil" label="Edit" />
                <x-tabler.page-action :href="route('operations.directory.organizations.correspondence', $organization)" icon="message" label="Correspondence" />
                <x-tabler.page-action :href="route('operations.directory.people.create', ['organization_id' => $organization->id])" icon="plus" label="Add contact" primary />
            @endunless
        </x-slot:actions>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->has('merge'))
            <div class="alert alert-danger" role="alert">{{ $errors->first('merge') }}</div>
        @endif
        @if ($organization->mergedInto)
            <div class="alert alert-info" role="status">
                Merged into <a href="{{ route('operations.directory.organizations.show', $organization->mergedInto) }}">{{ $organization->mergedInto->name }}</a>.
            </div>
        @elseif ($organization->isArchived())
            <div class="alert alert-warning" role="status">This organization is archived.</div>
        @endif

        <div class="row g-3">
            <div class="col-12 col-lg-5 col-xl-4">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Details</h3></div>
                    <div class="card-body">
                        <div class="mb-2"><span class="badge bg-blue-lt">{{ $organization->kind->label() }}</span></div>
                        @if (filled($organization->website))
                            <div class="mb-2"><span class="text-secondary">Website</span><br>{{ $organization->website }}</div>
                        @endif
                        @if (filled($organization->account_reference))
                            <div class="mb-2"><span class="text-secondary">Account</span><br>{{ $organization->account_reference }}</div>
                        @endif
                        @if ($organization->linkedCustomer)
                            <div class="mb-2"><span class="text-secondary">Linked customer</span><br>
                                <a href="{{ route('operations.customers.show', $organization->linkedCustomer) }}">{{ $organization->linkedCustomer->name }}</a>
                            </div>
                        @endif
                        @foreach ($organization->tags ?? [] as $tag)
                            <span class="badge bg-secondary-lt">{{ $tag }}</span>
                        @endforeach
                        @if (filled($organization->internal_notes))
                            <hr>
                            <div class="text-secondary small">Internal notes</div>
                            <div style="white-space: pre-wrap;">{{ $organization->internal_notes }}</div>
                        @endif
                        <div class="text-secondary small mt-3">Used on {{ $participantCount }} {{ \Illuminate\Support\Str::plural('repair order role', $participantCount) }}.</div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Contact info</h3></div>
                    @include('operations.directory.partials.endpoint-list', ['endpoints' => $organization->endpoints])
                </div>

                @include('operations.scoped-notes.partials.scope-notes', ['scope' => 'organization', 'scopeId' => $organization->id])
            </div>

            <div class="col-12 col-lg-7 col-xl-8">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">People</h3></div>
                    @if ($organization->memberships->isEmpty())
                        <div class="card-body text-secondary">No people attached yet.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead><tr><th>Name</th><th>Title</th><th>Phone</th><th>Email</th><th></th></tr></thead>
                                <tbody>
                                    @foreach ($organization->memberships as $membership)
                                        @php($member = $membership->person)
                                        <tr>
                                            <td>
                                                <a href="{{ route('operations.directory.people.show', $member) }}">{{ $member->name() }}</a>
                                                @if ($membership->is_primary_representative)
                                                    <span class="badge bg-blue-lt ms-1">Representative</span>
                                                @endif
                                                @if ($member->isArchived())
                                                    <span class="badge bg-secondary-lt ms-1">Archived</span>
                                                @endif
                                            </td>
                                            <td>{{ $membership->title ?: '—' }}</td>
                                            <td>{{ $member->endpoints->firstWhere('channel', \App\Ark\Operations\Directory\Enums\EndpointChannel::Phone)?->value ?? '—' }}</td>
                                            <td>{{ $member->endpoints->firstWhere('channel', \App\Ark\Operations\Directory\Enums\EndpointChannel::Email)?->value ?? '—' }}</td>
                                            <td class="text-end">
                                                <form method="POST" action="{{ route('operations.directory.memberships.destroy', $membership) }}" onsubmit="return confirm('Remove {{ e($member->name()) }} from this organization?');">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-ghost-danger">Detach</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @unless ($organization->merged_into_id)
                        <div class="card-footer">
                            <form method="POST" action="{{ route('operations.directory.memberships.store') }}" class="row g-2 align-items-end">
                                @csrf
                                <input type="hidden" name="organization_id" value="{{ $organization->id }}">
                                <div class="col-12 col-md">
                                    <label class="form-label" for="attach-person">Attach existing person</label>
                                    <select id="attach-person" name="person_id" class="form-select" required>
                                        <option value="">Choose&hellip;</option>
                                        @foreach ($addablePeople as $candidate)
                                            <option value="{{ $candidate->id }}">{{ $candidate->name() }}</option>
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

                @unless ($organization->merged_into_id)
                    @include('operations.directory.partials.merge-picker', ['subject' => 'organization', 'sourceId' => $organization->id, 'targets' => $mergeTargets])

                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">{{ $organization->isArchived() ? 'Restore' : 'Archive' }}</h3></div>
                        <div class="card-body">
                            @if ($organization->isArchived())
                                <form method="POST" action="{{ route('operations.directory.organizations.restore', $organization) }}">
                                    @csrf
                                    <button type="submit" class="btn">Restore organization</button>
                                </form>
                            @else
                                <p class="text-secondary small">Archived organizations drop out of pickers and search but stay on past repair orders.</p>
                                <form method="POST" action="{{ route('operations.directory.organizations.archive', $organization) }}" onsubmit="return confirm('Archive {{ e($organization->name) }}?');">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger"><x-tabler.icon name="archive" /> Archive organization</button>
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
