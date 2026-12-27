@php
    /** @var array<string, mixed> $row */
@endphp

<div
    x-data="arkMessengerLinkCustomer(@js([
        'linkUrl' => $row['link_customer_url'] ?? '',
        'searchUrl' => route('operations.intake.customers.search'),
    ]))"
    class="d-inline-flex flex-wrap align-items-center gap-1"
>
    <button
        type="button"
        class="btn btn-sm"
        @click="toggle()"
        x-text="open ? 'Cancel Link' : 'Link Customer'"
    >Link Customer</button>

    <div x-show="open" x-cloak class="mt-2 w-100 border rounded p-2">
        <label class="form-label">
            Search Customer
            <input
                x-ref="searchInput"
                x-model="query"
                type="search"
                autocomplete="off"
                placeholder="Name, phone, email, plate, or VIN"
                class="form-control form-control-sm mt-1"
            >
        </label>

        <p x-show="searchLoading" x-cloak class="small text-secondary mb-0">Searching…</p>

        <div x-ref="results" class="overflow-auto" style="max-height: 12rem"></div>

        <div x-show.important="selectedCustomerId" x-cloak class="d-flex flex-wrap align-items-center gap-2 border-top pt-2">
            <p class="small fw-semibold mb-0">
                Link to <span x-text="selectedCustomerName"></span>
            </p>
            <button
                type="button"
                class="btn btn-sm btn-primary"
                @click="submitLink()"
                :disabled="linking"
            >
                <span x-show="! linking">Confirm Link</span>
                <span x-show="linking" x-cloak>Linking…</span>
            </button>
            <button type="button" class="btn btn-sm" @click="clearSelection()">
                Clear
            </button>
        </div>

        <p x-show="error" x-cloak class="small text-danger fw-semibold mb-0" x-text="error"></p>
    </div>
</div>
