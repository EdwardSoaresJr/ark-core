<x-operations.app title="Vendors" ui="tabler">
    <x-tabler.page layout="fluid" title="Vendors" pretitle="Settings">
        <x-slot:actions>
            <a href="{{ route('operations.settings.vendors.create') }}" class="btn btn-primary">
                <x-tabler.icon name="plus" /> Add Vendor
            </a>
        </x-slot:actions>

        <p class="text-secondary mb-3" data-vendors-guidance>Shop vendors for parts and sublet work. Permanent records for repair orders and future purchasing.</p>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <div class="row g-3">
            @include('operations.settings.partials.section-nav', ['current' => 'vendors'])

            <div class="col-12 col-lg-9 col-xxl-10">
                <form method="GET" action="{{ route('operations.settings.vendors.index') }}" class="card mb-3">
                    <div class="card-body row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label" for="vendor-search">Search</label>
                            <input id="vendor-search" type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Name, account #, contact…">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="vendor-status">Status</label>
                            <select id="vendor-status" name="status" class="form-select">
                                <option value="active" @selected($status === 'active')>Active</option>
                                <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                                <option value="all" @selected($status === 'all')>All</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-outline-primary w-100">Filter</button>
                        </div>
                    </div>
                </form>

                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table mb-0">
                            <thead>
                                <tr>
                                    <th>Vendor</th>
                                    <th>Category</th>
                                    <th>Contact</th>
                                    <th>Status</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($vendors as $vendor)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $vendor->displayName() }}</div>
                                            @if ($vendor->account_number)
                                                <div class="text-secondary small">Acct {{ $vendor->account_number }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $vendor->category?->label() ?? '—' }}</td>
                                        <td>
                                            <div class="small">{{ $vendor->contact_name ?: '—' }}</div>
                                            <div class="text-secondary small">{{ $vendor->phone ?: $vendor->email ?: '' }}</div>
                                        </td>
                                        <td>
                                            @if ($vendor->isActive())
                                                <span class="badge bg-green-lt">Active</span>
                                            @else
                                                <span class="badge bg-secondary-lt">Inactive</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('operations.settings.vendors.edit', $vendor) }}" class="btn btn-sm btn-ghost-secondary">Edit</a>
                                            @if ($vendor->isActive())
                                                <form method="POST" action="{{ route('operations.settings.vendors.deactivate', $vendor) }}" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-ghost-secondary">Deactivate</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('operations.settings.vendors.reactivate', $vendor) }}" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-ghost-primary">Reactivate</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-5">
                                            <div class="fw-semibold mb-1">No vendors yet</div>
                                            <p class="text-secondary mb-3">Add the shops you buy parts from or send sublet work to. Advisors can also create a vendor while writing a repair order.</p>
                                            <a href="{{ route('operations.settings.vendors.create') }}" class="btn btn-primary">Add Vendor</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($vendors->hasPages())
                        <div class="card-footer">{{ $vendors->links() }}</div>
                    @endif
                </div>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
