<x-operations.app title="Canned Jobs" ui="tabler">
    <x-tabler.page
        layout="fluid"
        title="Canned Jobs"
        pretitle="Records"
        subtitle="Reusable shop jobs. Applying a canned job still requires repair-order manage."
    >
        <x-slot:actions>
            @if ($canCreate)
                <x-tabler.page-action :href="route('operations.canned-jobs.create')" icon="plus" label="New canned job" primary />
            @endif
        </x-slot:actions>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <form method="GET" action="{{ route('operations.canned-jobs.index') }}" class="card mb-3">
            <div class="card-body row g-2 align-items-end">
                <div class="col-md-8">
                    <label for="canned-jobs-search" class="form-label">Search</label>
                    <input id="canned-jobs-search" type="search" name="q" value="{{ $term }}" class="form-control" placeholder="Title or description">
                </div>
                @if ($canManage)
                    <div class="col-md-4">
                        <label class="form-check mt-4">
                            <input type="checkbox" class="form-check-input" name="retired" value="1" @checked($includeRetired)>
                            <span class="form-check-label">Show retired</span>
                        </label>
                    </div>
                @endif
                <div class="col-12">
                    <button type="submit" class="btn">Search</button>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="list-group list-group-flush">
                @forelse ($templates as $template)
                    <a href="{{ route('operations.canned-jobs.show', $template) }}" class="list-group-item list-group-item-action">
                        <div class="d-flex justify-content-between gap-2">
                            <div>
                                <div class="fw-medium">{{ $template->title }}</div>
                                @if ($template->description)
                                    <div class="small text-secondary">{{ $template->description }}</div>
                                @endif
                            </div>
                            @if ($template->isRetired())
                                <span class="badge bg-yellow-lt">Retired</span>
                            @endif
                        </div>
                    </a>
                @empty
                    <div class="list-group-item text-secondary">No canned jobs match this search.</div>
                @endforelse
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
