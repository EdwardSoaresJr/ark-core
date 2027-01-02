@php
    $clearUrl = route('operations.directory.index');
    $activeFilterCount = collect([$filters['kind'] ?? '', $filters['tag'] ?? '', ($filters['type'] ?? 'all') !== 'all' ? $filters['type'] : '', $filters['include_archived'] ? '1' : ''])->filter(fn ($v) => filled($v))->count();
@endphp

<x-operations.app title="Contacts" ui="tabler">
    <x-tabler.page
        layout="fluid"
        title="Contacts"
        pretitle="Records"
    >
        <p class="text-secondary mb-3" data-directory-guidance>People and organizations: warranty companies, suppliers, adjusters, and the contacts behind customers.</p>
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.directory.organizations.create')" icon="building" label="New Organization" />
            <x-tabler.page-action :href="route('operations.directory.people.create')" icon="plus" label="New Contact" primary />
        </x-slot:actions>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <x-tabler.search-filters
            id="directory"
            :action="route('operations.directory.index')"
            :query="$filters['q']"
            placeholder="Name, organization, phone, or email"
            label="Search Contacts"
            :clear-url="$clearUrl"
            :has-filters="$hasFilters"
            :active-filter-count="$activeFilterCount"
        >
            <div class="col-6 col-md-3 col-xxl-auto">
                <label for="directory-type" class="form-label">Show</label>
                <select id="directory-type" name="type" class="form-select">
                    <option value="all" @selected($filters['type'] === 'all')>People and Organizations</option>
                    <option value="person" @selected($filters['type'] === 'person')>People</option>
                    <option value="organization" @selected($filters['type'] === 'organization')>Organizations</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xxl-auto">
                <label for="directory-kind" class="form-label">Organization Kind</label>
                <select id="directory-kind" name="kind" class="form-select">
                    <option value="">Any Kind</option>
                    @foreach ($kinds as $kind)
                        <option value="{{ $kind->value }}" @selected(($filters['kind'] ?? '') === $kind->value)>{{ $kind->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xxl-auto">
                <label for="directory-tag" class="form-label">Tag</label>
                <input id="directory-tag" name="tag" value="{{ $filters['tag'] }}" class="form-control" placeholder="e.g. preferred">
            </div>
            <div class="col-6 col-md-3 col-xxl-auto">
                <label class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" name="archived" value="1" @checked($filters['include_archived'])>
                    <span class="form-check-label">Include Archived</span>
                </label>
            </div>
        </x-tabler.search-filters>

        @if ($results->isEmpty())
            <x-tabler.empty-state icon="address-book" :clear-url="$hasFilters ? $clearUrl : null">
                @if ($filters['q'] === '')
                    No contacts yet.
                @else
                    No contacts match &ldquo;{{ $filters['q'] }}&rdquo;.
                @endif
            </x-tabler.empty-state>
        @else
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Tags</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($results as $row)
                                <tr>
                                    <td>
                                        <a href="{{ $row['url'] }}" class="fw-medium">{{ $row['name'] }}</a>
                                        @if ($row['archived'])
                                            <span class="badge bg-secondary-lt ms-1">Archived</span>
                                        @endif
                                        @if (filled($row['subtitle']) && $row['type'] === 'person')
                                            <div class="text-secondary small">{{ $row['subtitle'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($row['type'] === 'organization')
                                            <span class="badge bg-blue-lt">{{ $row['subtitle'] }}</span>
                                            <span class="text-secondary small">{{ $row['people_count'] }} {{ \Illuminate\Support\Str::plural('contact', $row['people_count']) }}</span>
                                        @else
                                            <span class="badge bg-green-lt">Person</span>
                                        @endif
                                    </td>
                                    <td>{{ collect($row['phones'])->map(fn ($p) => \App\Ark\Operations\PhoneNumber::display($p) ?? $p)->implode(', ') ?: '—' }}</td>
                                    <td>{{ implode(', ', $row['emails']) ?: '—' }}</td>
                                    <td>
                                        @foreach ($row['tags'] as $tag)
                                            <span class="badge bg-secondary-lt">{{ $tag }}</span>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </x-tabler.page>
</x-operations.app>
