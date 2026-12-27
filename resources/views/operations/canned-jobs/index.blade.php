@php
    $activeFilterCount = collect([
        ($category ?? 'all') !== 'all' ? $category : '',
        ($status ?? 'active') !== 'active' ? $status : '',
    ])->filter()->count();
@endphp

<x-operations.app title="Canned Jobs" ui="tabler">
    <x-tabler.page layout="fluid" title="Canned Jobs" pretitle="Records">
        <x-slot:actions>
            @if ($canManage && $schemaReady)
                <x-tabler.page-action :href="route('operations.canned-jobs.categories.index')" icon="list" label="Categories" />
            @endif
            @if ($canCreate)
                <x-tabler.page-action :href="route('operations.canned-jobs.create')" icon="plus" label="New Canned Job" primary />
            @endif
        </x-slot:actions>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <x-tabler.search-filters
            id="canned-jobs"
            :action="route('operations.canned-jobs.index')"
            :query="$term"
            placeholder="Title, description, note, or line"
            label="Search Canned Jobs"
            :clear-url="$clearUrl"
            :has-filters="$hasFilters"
            :active-filter-count="$activeFilterCount"
        >
            <x-slot:hidden>
                @if ($collectionSort->key !== 'name' || $collectionSort->dir !== 'asc')
                    <input type="hidden" name="sort" value="{{ $collectionSort->key }}">
                    <input type="hidden" name="dir" value="{{ $collectionSort->dir }}">
                @endif
            </x-slot:hidden>
            @if ($schemaReady)
                <div class="col-6 col-md-4 col-xxl-auto">
                    <label for="canned-jobs-category" class="form-label">Category</label>
                    <select id="canned-jobs-category" name="category" class="form-select">
                        <option value="all" @selected($category === 'all')>All</option>
                        <option value="uncategorized" @selected($category === 'uncategorized')>Uncategorized</option>
                        @foreach ($categories as $categoryOption)
                            <option value="{{ $categoryOption->key }}" @selected($category === $categoryOption->key)>
                                {{ $categoryOption->name }}{{ $categoryOption->isArchived() ? ' (Archived)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if ($canManage)
                <div class="col-6 col-md-4 col-xxl-auto">
                    <label for="canned-jobs-status" class="form-label">Status</label>
                    <select id="canned-jobs-status" name="status" class="form-select">
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="retired" @selected($status === 'retired')>Retired</option>
                        <option value="all" @selected($status === 'all')>All</option>
                    </select>
                </div>
            @endif
        </x-tabler.search-filters>

        <x-tabler.collection-summary
            title="Results"
            :paginator="$templates"
            :has-filters="$hasFilters"
            :clear-url="$clearUrl"
        />

        @if ($templates->isEmpty())
            <x-tabler.empty-state icon="list-check" :clear-url="$hasFilters ? $clearUrl : null">
                @if ($hasFilters)
                    No canned jobs match these filters.
                @else
                    No canned jobs yet.
                @endif
            </x-tabler.empty-state>
            @if (! $hasFilters && $canCreate)
                <div class="mt-2">
                    <a href="{{ route('operations.canned-jobs.create') }}" class="btn btn-primary">New Canned Job</a>
                </div>
            @endif
        @else
            <div
                x-data="{
                    selected: [],
                    destination: '',
                    confirming: false,
                    pageIds: @js($templates->pluck('id')->values()),
                    toggle(id) {
                        if (this.selected.includes(id)) {
                            this.selected = this.selected.filter((value) => value !== id);
                        } else {
                            this.selected.push(id);
                        }
                    },
                    selectPage() {
                        this.selected = [...this.pageIds];
                    },
                    clearSelection() {
                        this.selected = [];
                        this.confirming = false;
                    },
                    destinationLabel() {
                        if (this.destination === '') {
                            return 'Uncategorized';
                        }
                        const option = this.$refs.destination?.selectedOptions?.[0];
                        return option ? option.textContent.trim() : 'Uncategorized';
                    },
                }"
                data-canned-jobs-library
            >
                @if ($canManage && $schemaReady)
                    <form method="POST" action="{{ route('operations.canned-jobs.bulk-category') }}">
                    @csrf
                    @foreach ($filterQuery as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    @if ($templates->currentPage() > 1)
                        <input type="hidden" name="page" value="{{ $templates->currentPage() }}">
                    @endif
                    <div class="card mb-3" data-canned-jobs-bulk>
                        <div class="card-body d-flex flex-wrap align-items-end gap-2">
                            <div>
                                <div class="text-secondary small" x-text="selected.length + ' selected'"></div>
                                <div class="btn-list mt-1">
                                    <button type="button" class="btn btn-sm" @click="selectPage()">Select This Page</button>
                                    <button type="button" class="btn btn-sm" @click="clearSelection()">Clear Selection</button>
                                </div>
                            </div>
                            <div class="ms-md-auto" style="min-width: 14rem">
                                <label for="canned-jobs-bulk-destination" class="form-label">Move To</label>
                                <select id="canned-jobs-bulk-destination" name="category_id" class="form-select" x-model="destination" x-ref="destination">
                                    <option value="">Uncategorized</option>
                                    @foreach ($activeCategories as $activeCategory)
                                        <option value="{{ $activeCategory->id }}">{{ $activeCategory->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="button" class="btn" @click="confirming = selected.length > 0" :disabled="selected.length === 0">Assign</button>
                        </div>
                        <div class="card-footer" x-show="confirming" x-cloak>
                            <p class="mb-2">
                                Move <span x-text="selected.length"></span> canned <span x-text="selected.length === 1 ? 'job' : 'jobs'"></span> to <span x-text="destinationLabel()"></span>?
                                Line identities, prices, and notes stay unchanged.
                            </p>
                            <input type="hidden" name="confirmed" value="1">
                            <template x-for="id in selected" :key="id">
                                <span>
                                    <input type="hidden" name="ids[]" :value="id">
                                    <input type="hidden" :name="'lock_versions[' + id + ']'" :value="document.getElementById('canned-job-version-' + id)?.value">
                                </span>
                            </template>
                            <div class="btn-list">
                                <button type="button" class="btn" @click="confirming = false">Cancel</button>
                                <button type="submit" class="btn btn-primary">Move Jobs</button>
                            </div>
                        </div>
                    </div>
                    </form>
                @endif

                @foreach ($templates as $template)
                    <input type="hidden" id="canned-job-version-{{ $template->id }}" value="{{ (int) ($template->lock_version ?? 1) }}">
                @endforeach

                <div class="d-none d-md-block card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                                <tr>
                                    @if ($canManage && $schemaReady)
                                        <th class="w-1">
                                            <input type="checkbox" class="form-check-input" aria-label="Select This Page" @change="$event.target.checked ? selectPage() : clearSelection()" :checked="selected.length === pageIds.length && pageIds.length > 0">
                                        </th>
                                    @endif
                                    <th aria-sort="{{ $collectionSort->ariaSort('name') ?? 'none' }}">
                                        <a href="{{ $collectionSort->url('name', 'operations.canned-jobs.index', $filterQuery) }}">Name</a>
                                    </th>
                                    <th aria-sort="{{ $collectionSort->ariaSort('category') ?? 'none' }}">
                                        <a href="{{ $collectionSort->url('category', 'operations.canned-jobs.index', $filterQuery) }}">Category</a>
                                    </th>
                                    <th>Status</th>
                                    <th aria-sort="{{ $collectionSort->ariaSort('updated') ?? 'none' }}">
                                        <a href="{{ $collectionSort->url('updated', 'operations.canned-jobs.index', $filterQuery) }}">Updated</a>
                                    </th>
                                    <th class="w-1">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($templates as $template)
                                    <tr>
                                        @if ($canManage && $schemaReady)
                                            <td>
                                                <input
                                                    type="checkbox"
                                                    class="form-check-input"
                                                    value="{{ $template->id }}"
                                                    x-model.number="selected"
                                                    aria-label="Select {{ $template->title }}"
                                                >
                                            </td>
                                        @endif
                                        <td>
                                            <a href="{{ route('operations.canned-jobs.show', $template) }}">{{ $template->title }}</a>
                                            @if ($template->description)
                                                <div class="small text-secondary">{{ $template->description }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $template->categoryLabel() }}</td>
                                        <td>
                                            @if ($template->isRetired())
                                                <span class="badge bg-yellow-lt">Retired</span>
                                            @else
                                                Active
                                            @endif
                                        </td>
                                        <td>{{ $template->updated_at?->timezone(config('app.display_timezone'))->format('M j, Y') }}</td>
                                        <td class="text-nowrap">
                                            <a href="{{ route('operations.canned-jobs.show', $template) }}" class="btn btn-sm">Open</a>
                                            @if ($canCreate)
                                                <button type="submit" form="canned-job-duplicate-{{ $template->id }}" class="btn btn-sm">Duplicate</button>
                                            @endif
                                            @if ($canManage && ! $template->isRetired())
                                                <button type="submit" form="canned-job-retire-{{ $template->id }}" class="btn btn-sm">Retire</button>
                                            @endif
                                            @if ($canManage && $template->isRetired())
                                                <button type="submit" form="canned-job-restore-{{ $template->id }}" class="btn btn-sm">Restore</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="d-md-none">
                    <x-tabler.hybrid-records>
                        <x-slot:sort>
                            <x-tabler.hybrid-sort
                                :sort="$collectionSort"
                                route-name="operations.canned-jobs.index"
                                :filter-query="$filterQuery"
                                label="Sort Canned Jobs"
                                :columns="['name' => 'Name', 'category' => 'Category', 'updated' => 'Updated', 'shop_order' => 'Shop order']"
                            />
                        </x-slot:sort>
                        @foreach ($templates as $template)
                            <x-tabler.hybrid-record>
                                <x-slot:identity>
                                    @if ($canManage && $schemaReady)
                                        <label class="form-check mb-1">
                                            <input
                                                type="checkbox"
                                                class="form-check-input"
                                                value="{{ $template->id }}"
                                                x-model.number="selected"
                                                aria-label="Select {{ $template->title }}"
                                            >
                                            <span class="form-check-label">
                                                <a href="{{ route('operations.canned-jobs.show', $template) }}">{{ $template->title }}</a>
                                            </span>
                                        </label>
                                    @else
                                        <a href="{{ route('operations.canned-jobs.show', $template) }}">{{ $template->title }}</a>
                                    @endif
                                </x-slot:identity>
                                <x-slot:middle>
                                    <div class="small text-secondary">{{ $template->categoryLabel() }} · {{ $template->isRetired() ? 'Retired' : 'Active' }}</div>
                                </x-slot:middle>
                                <x-slot:workflow>
                                    <div class="btn-list">
                                        @if ($canCreate)
                                            <button type="submit" form="canned-job-duplicate-{{ $template->id }}" class="btn btn-sm">Duplicate</button>
                                        @endif
                                        @if ($canManage && ! $template->isRetired())
                                            <button type="submit" form="canned-job-retire-{{ $template->id }}" class="btn btn-sm">Retire</button>
                                        @endif
                                        @if ($canManage && $template->isRetired())
                                            <button type="submit" form="canned-job-restore-{{ $template->id }}" class="btn btn-sm">Restore</button>
                                        @endif
                                    </div>
                                </x-slot:workflow>
                                <x-slot:open>
                                    <a href="{{ route('operations.canned-jobs.show', $template) }}" class="btn btn-sm">Open</a>
                                </x-slot:open>
                            </x-tabler.hybrid-record>
                        @endforeach
                    </x-tabler.hybrid-records>
                </div>
            </div>

            @foreach ($templates as $template)
                @if ($canCreate)
                    <form id="canned-job-duplicate-{{ $template->id }}" method="POST" action="{{ route('operations.canned-jobs.duplicate', $template) }}" class="d-none">
                        @csrf
                    </form>
                @endif
                @if ($canManage && ! $template->isRetired())
                    <form id="canned-job-retire-{{ $template->id }}" method="POST" action="{{ route('operations.canned-jobs.retire', $template) }}" class="d-none">
                        @csrf
                        @method('PATCH')
                    </form>
                @endif
                @if ($canManage && $template->isRetired())
                    <form id="canned-job-restore-{{ $template->id }}" method="POST" action="{{ route('operations.canned-jobs.restore', $template) }}" class="d-none">
                        @csrf
                        @method('PATCH')
                    </form>
                @endif
            @endforeach

            @if ($templates->hasPages())
                <div class="mt-3">
                    {{ $templates->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </x-tabler.page>
</x-operations.app>
