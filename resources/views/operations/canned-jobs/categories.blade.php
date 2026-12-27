<x-operations.app title="Canned Job Categories" ui="tabler">
    <x-tabler.page layout="fluid" title="Categories" pretitle="Canned Jobs">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.canned-jobs.index')" icon="arrow-left" label="Back to Library" />
        </x-slot:actions>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('operations.canned-jobs.categories.store') }}" class="card mb-3">
            @csrf
            <div class="card-body row g-2 align-items-end">
                <div class="col-md-6">
                    <label for="canned-job-category-name" class="form-label">New Category</label>
                    <input id="canned-job-category-name" type="text" name="name" maxlength="80" required class="form-control">
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary">Save Category</button>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Jobs</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr>
                                <td>
                                    <form method="POST" action="{{ route('operations.canned-jobs.categories.update', $category) }}" class="d-flex gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <label class="visually-hidden" for="category-name-{{ $category->id }}">Category Name</label>
                                        <input id="category-name-{{ $category->id }}" type="text" name="name" value="{{ $category->name }}" maxlength="80" required class="form-control form-control-sm">
                                        <button type="submit" class="btn btn-sm">Rename</button>
                                    </form>
                                </td>
                                <td>{{ $category->templates_count }}</td>
                                <td>{{ $category->isArchived() ? 'Archived' : 'Active' }}</td>
                                <td class="text-nowrap">
                                    <form method="POST" action="{{ route('operations.canned-jobs.categories.reorder') }}" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="category_id" value="{{ $category->id }}">
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" class="btn btn-sm">Move Up</button>
                                    </form>
                                    <form method="POST" action="{{ route('operations.canned-jobs.categories.reorder') }}" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="category_id" value="{{ $category->id }}">
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" class="btn btn-sm">Move Down</button>
                                    </form>
                                    @if ($category->isArchived())
                                        <form method="POST" action="{{ route('operations.canned-jobs.categories.restore', $category) }}" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm">Restore</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('operations.canned-jobs.categories.archive', $category) }}" class="d-inline" onsubmit="return confirm('Archive {{ $category->name }}? Assigned canned jobs stay in this category and remain usable.')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm">Archive</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
