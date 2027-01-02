<x-operations.app title="{{ $vendor->exists ? 'Edit vendor' : 'Add vendor' }}" ui="tabler">
    <x-tabler.page
        layout="fluid"
        title="{{ $vendor->exists ? 'Edit vendor' : 'Add vendor' }}"
        pretitle="Settings"
    >
        <x-slot:actions>
            <a href="{{ route('operations.settings.vendors.index') }}" class="btn btn-ghost-secondary">Back to Vendors</a>
        </x-slot:actions>

        <p class="text-secondary mb-3" data-vendor-form-guidance>Only the name is required. Add account and contact details when they help the shop.</p>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <div class="fw-bold">Could not save. Check the fields below.</div>
                <ul class="mb-0 mt-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-3">
            @include('operations.settings.partials.section-nav', ['current' => 'vendors'])

            <div class="col-12 col-lg-9 col-xxl-10">
                <form
                    method="POST"
                    action="{{ $vendor->exists ? route('operations.settings.vendors.update', $vendor) : route('operations.settings.vendors.store') }}"
                    class="card"
                >
                    @csrf
                    @if ($vendor->exists)
                        @method('PATCH')
                    @endif
                    <div class="card-body row g-3">
                        <div class="col-md-8">
                            <label class="form-label required" for="vendor-name">Vendor Name</label>
                            <input id="vendor-name" name="name" value="{{ old('name', $vendor->name) }}" required maxlength="255" class="form-control" placeholder="Worldpac, NAPA, dealer…">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-category">Category</label>
                            <select id="vendor-category" name="category" class="form-select">
                                <option value="">Optional</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->value }}" @selected(old('category', $vendor->category?->value) === $category->value)>{{ $category->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-account">Account Number</label>
                            <input id="vendor-account" name="account_number" value="{{ old('account_number', $vendor->account_number) }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-contact">Contact Person</label>
                            <input id="vendor-contact" name="contact_name" value="{{ old('contact_name', $vendor->contact_name) }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-phone">Phone</label>
                            <input id="vendor-phone" name="phone" value="{{ old('phone', $vendor->phone) }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-email">Email</label>
                            <input id="vendor-email" type="email" name="email" value="{{ old('email', $vendor->email) }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-website">Website</label>
                            <input id="vendor-website" name="website" value="{{ old('website', $vendor->website) }}" class="form-control" placeholder="https://">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="vendor-portal">Online Ordering Portal</label>
                            <input id="vendor-portal" name="ordering_portal_url" value="{{ old('ordering_portal_url', $vendor->ordering_portal_url) }}" class="form-control" placeholder="https://">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="vendor-address">Address</label>
                            <textarea id="vendor-address" name="address" rows="2" class="form-control">{{ old('address', $vendor->address) }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="vendor-notes">Notes</label>
                            <textarea id="vendor-notes" name="notes" rows="3" class="form-control">{{ old('notes', $vendor->notes) }}</textarea>
                            <div class="form-hint">Do not store portal passwords or payment credentials here.</div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end gap-2">
                        <a href="{{ route('operations.settings.vendors.index') }}" class="btn btn-ghost-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Save Vendor</button>
                    </div>
                </form>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
