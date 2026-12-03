@php
    $editing = $person->exists;
    $title = $editing ? 'Edit '.$person->name() : 'New contact';
    $action = $editing ? route('operations.directory.people.update', $person) : route('operations.directory.people.store');
    $tagsValue = old('tags', implode(', ', $person->tags ?? []));
@endphp

<x-operations.app :title="$title" ui="tabler">
    <x-tabler.page
        layout="focused"
        :title="$title"
        :breadcrumbs="[
            ['label' => 'Contacts', 'url' => route('operations.directory.index')],
            ...($editing ? [['label' => $person->name(), 'url' => route('operations.directory.people.show', $person)]] : []),
        ]"
    >
        <form method="POST" action="{{ $action }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label required" for="person-first">First name</label>
                            <input id="person-first" name="first_name" value="{{ old('first_name', $person->first_name) }}" class="form-control @error('first_name') is-invalid @enderror" required maxlength="255">
                            @error('first_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="person-last">Last name</label>
                            <input id="person-last" name="last_name" value="{{ old('last_name', $person->last_name) }}" class="form-control" maxlength="255">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="person-display">Display name</label>
                            <input id="person-display" name="display_name" value="{{ old('display_name', $person->display_name) }}" class="form-control" maxlength="255" placeholder="Optional; shown instead of first + last">
                        </div>
                        @unless ($editing)
                            <div class="col-12 col-md-7">
                                <label class="form-label" for="person-org">Organization</label>
                                <select id="person-org" name="organization_id" class="form-select">
                                    <option value="">None</option>
                                    @foreach ($organizations as $organization)
                                        <option value="{{ $organization->id }}" @selected((int) old('organization_id', $selectedOrganizationId) === $organization->id)>{{ $organization->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-5">
                                <label class="form-label" for="person-title">Title</label>
                                <input id="person-title" name="title" value="{{ old('title') }}" class="form-control" maxlength="120" placeholder="Adjuster, parts manager&hellip;">
                            </div>
                        @endunless
                        <div class="col-12">
                            <label class="form-label" for="person-tags">Tags</label>
                            <input id="person-tags" name="tags" value="{{ is_array($tagsValue) ? implode(', ', $tagsValue) : $tagsValue }}" class="form-control" placeholder="Comma separated">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="person-notes">Internal notes</label>
                            <textarea id="person-notes" name="internal_notes" rows="3" class="form-control" maxlength="5000">{{ old('internal_notes', $person->internal_notes) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            @include('operations.directory.partials.endpoint-fields', ['existing' => $editing ? $person->endpoints : collect()])

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create contact' }}</button>
                <a href="{{ $editing ? route('operations.directory.people.show', $person) : route('operations.directory.index') }}" class="btn">Cancel</a>
            </div>
        </form>
    </x-tabler.page>
</x-operations.app>
