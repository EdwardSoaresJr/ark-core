@php
    $vendorId = old('vendor_id', $vendorId ?? null);
    $vendorName = old('vendor_name', $vendorName ?? '');
    $controlId = $controlId ?? 'vendor-select';
@endphp

<div
    class="ops-fin-dropdown"
    data-ark-vendor-selector
    x-data="arkVendorSelector({
        selectedId: @js($vendorId ? (int) $vendorId : null),
        selectedName: @js($vendorName ?: ''),
        searchUrl: @js(route('operations.vendors.search')),
        createUrl: @js(route('operations.vendors.store')),
        csrf: @js(csrf_token()),
    })"
    :class="{ 'is-open': open }"
    @keydown.escape.window="onEscape($event)"
>
    <input type="hidden" name="vendor_id" :value="selectedId || ''" data-ark-vendor-id>
    <input type="hidden" name="vendor_name" :value="selectedName || ''" data-ark-vendor-name>

    <span class="form-label" id="{{ $controlId }}-label">Vendor</span>
    <button
        type="button"
        class="ops-fin-dropdown__trigger"
        id="{{ $controlId }}-trigger"
        aria-haspopup="listbox"
        :aria-expanded="open.toString()"
        aria-labelledby="{{ $controlId }}-label {{ $controlId }}-trigger"
        @click="toggle()"
    >
        <span class="ops-fin-dropdown__value" x-text="selectedName || 'Optional — search vendors'"></span>
        <span class="ops-fin-dropdown__chevron" aria-hidden="true"></span>
    </button>

    <div
        class="ops-fin-dropdown__menu"
        x-show="open"
        x-cloak
        @click.outside="close()"
        role="listbox"
    >
        <div class="ops-fin-dropdown__search">
            <input
                type="search"
                class="form-control form-control-sm"
                placeholder="Search vendors…"
                x-model="query"
                @input="onQuery()"
                @keydown.arrow-down.prevent="move(1)"
                @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="chooseActive()"
                x-ref="search"
            >
        </div>
        <div class="ops-fin-dropdown__options">
            <button
                type="button"
                class="ops-fin-dropdown__option"
                :class="{ 'is-selected': !selectedId, 'is-active': activeIndex === -1 }"
                role="option"
                @click="clearSelection()"
                @mouseenter="activeIndex = -1"
            >
                <span class="ops-fin-dropdown__option-label">No vendor</span>
            </button>
            <template x-for="(vendor, index) in vendors" :key="vendor.id">
                <button
                    type="button"
                    class="ops-fin-dropdown__option"
                    :class="{ 'is-selected': selectedId === vendor.id, 'is-active': activeIndex === index }"
                    role="option"
                    @click="select(vendor)"
                    @mouseenter="activeIndex = index"
                >
                    <span class="ops-fin-dropdown__option-label" x-text="vendor.name"></span>
                    <span class="text-secondary small ms-1" x-show="vendor.category_label" x-text="vendor.category_label"></span>
                </button>
            </template>
            <div class="ops-fin-dropdown__empty" x-show="!loading && vendors.length === 0 && query.trim() === ''">
                No vendors yet.
            </div>
            <div class="ops-fin-dropdown__empty" x-show="!loading && vendors.length === 0 && query.trim() !== ''">
                No matches.
            </div>
        </div>
        <div class="border-top p-2">
            <template x-if="!creating">
                <button
                    type="button"
                    class="btn btn-sm btn-ghost-primary w-100"
                    @click="startInlineCreate()"
                >
                    Add New Vendor<span x-show="query.trim()" x-text="'&quot;' + query.trim() + '&quot;'"></span>
                </button>
            </template>
            {{-- x-if (not x-show+d-flex): Bootstrap .d-flex uses !important and defeats Alpine display:none --}}
            <template x-if="creating">
                <div class="d-flex flex-column gap-2">
                    <input
                        type="text"
                        class="form-control form-control-sm"
                        placeholder="Vendor name"
                        x-model="createName"
                        @keydown.enter.prevent="submitInlineCreate()"
                        x-ref="createInput"
                    >
                    <div class="text-danger small" x-show="createError" x-text="createError"></div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-primary" :disabled="createBusy" @click="submitInlineCreate()">
                            Save vendor
                        </button>
                        <button type="button" class="btn btn-sm btn-ghost-secondary" @click="cancelInlineCreate()">Cancel</button>
                    </div>
                    <div class="form-hint mb-0">Saved to the shop vendor directory even if you cancel this part.</div>
                </div>
            </template>
        </div>
    </div>
</div>
