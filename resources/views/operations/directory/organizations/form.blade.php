@php
    $editing = $organization->exists;
    $title = $editing ? 'Edit '.$organization->name : 'New organization';
    $action = $editing ? route('operations.directory.organizations.update', $organization) : route('operations.directory.organizations.store');
    $tagsValue = old('tags', implode(', ', $organization->tags ?? []));
@endphp

<x-operations.app :title="$title" ui="tabler">
    <x-tabler.page
        layout="focused"
        :title="$title"
        :breadcrumbs="[
            ['label' => 'Contacts', 'url' => route('operations.directory.index')],
            ...($editing ? [['label' => $organization->name, 'url' => route('operations.directory.organizations.show', $organization)]] : []),
        ]"
    >
        <form method="POST" action="{{ $action }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-8">
                            <label class="form-label required" for="org-name">Name</label>
                            <input id="org-name" name="name" value="{{ old('name', $organization->name) }}" class="form-control @error('name') is-invalid @enderror" required maxlength="255">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="org-kind">Kind</label>
                            <select id="org-kind" name="kind" class="form-select">
                                @foreach ($kinds as $kind)
                                    <option value="{{ $kind->value }}" @selected(old('kind', $organization->kind?->value) === $kind->value)>{{ $kind->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="org-website">Website</label>
                            <input id="org-website" name="website" value="{{ old('website', $organization->website) }}" class="form-control" maxlength="255">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="org-account">Account reference</label>
                            <input id="org-account" name="account_reference" value="{{ old('account_reference', $organization->account_reference) }}" class="form-control" maxlength="120" placeholder="Our account number with them">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="org-tags">Tags</label>
                            <input id="org-tags" name="tags" value="{{ is_array($tagsValue) ? implode(', ', $tagsValue) : $tagsValue }}" class="form-control" placeholder="Comma separated">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="org-notes">Internal notes</label>
                            <textarea id="org-notes" name="internal_notes" rows="3" class="form-control" maxlength="5000">{{ old('internal_notes', $organization->internal_notes) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            @include('operations.directory.partials.endpoint-fields', ['existing' => $editing ? $organization->endpoints : collect()])

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create organization' }}</button>
                <a href="{{ $editing ? route('operations.directory.organizations.show', $organization) : route('operations.directory.index') }}" class="btn">Cancel</a>
            </div>
        </form>
    </x-tabler.page>
</x-operations.app>
