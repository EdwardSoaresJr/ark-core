{{--
    Searchable directory field with inline create. Writes the chosen id to a hidden input named $field.
    Params: type (person|organization), field, label, kind?, organizationId?, placeholder?, required?
--}}
@php
    $pickerType = $type ?? 'person';
    $createRoute = $pickerType === 'organization'
        ? 'operations.directory.inline.organizations.store'
        : 'operations.directory.inline.people.store';
@endphp
<div
    class="position-relative"
    data-directory-picker="{{ $pickerType }}"
    x-data="arkRoDirectoryPicker({
        type: @js($pickerType),
        kind: @js($kind ?? ''),
        field: @js($field),
        organizationId: @js($organizationId ?? null),
        searchUrl: @js(route('operations.directory.search')),
        createUrl: @js(route($createRoute)),
        csrf: @js(csrf_token()),
    })"
    @click.outside="open = false"
>
    <input type="hidden" name="{{ $field }}" :value="selected ? selected.id : ''">
    @isset($label)
        <label class="form-label">{{ $label }}</label>
    @endisset

    <template x-if="selected">
        <div class="d-flex align-items-center gap-2 border rounded px-2 py-1">
            <span class="fw-medium text-truncate" x-text="selected.name"></span>
            <span class="small text-secondary text-truncate" x-text="selected.subtitle"></span>
            <button type="button" class="btn btn-sm btn-ghost-secondary ms-auto" @click="clear()">Change</button>
        </div>
    </template>

    <template x-if="! selected">
        <div>
            <input
                type="text"
                class="form-control"
                x-model="q"
                @input="search()"
                @focus="if (q.trim() !== '') { open = true }"
                @keydown.enter.prevent="search()"
                placeholder="{{ $placeholder ?? 'Search the directory' }}"
                autocomplete="off"
                aria-label="{{ $label ?? 'Search the directory' }}"
            >
            {{-- Opaque theme-aware menu: Tabler list-group + bg-body so results never show through to claim # / participants. --}}
            <div
                class="list-group position-absolute start-0 end-0 shadow mt-1 bg-body border rounded overflow-auto ark-directory-picker-menu"
                style="z-index: 1080; max-height: 16rem;"
                x-show="open && (results.length > 0 || q.trim() !== '')"
                x-cloak
                role="listbox"
            >
                <template x-for="row in results" :key="row.type + '-' + row.id">
                    <button type="button" class="list-group-item list-group-item-action text-start bg-body" role="option" @click="pick(row)">
                        <span class="fw-medium" x-text="row.name"></span>
                        <span class="small text-secondary d-block" x-text="row.subtitle"></span>
                    </button>
                </template>
                <div class="list-group-item small text-secondary bg-body" x-show="loading">Searching…</div>
                <div class="list-group-item small text-secondary bg-body" x-show="! loading && results.length === 0 && q.trim() !== ''">No matches.</div>
                <button type="button" class="list-group-item list-group-item-action text-primary bg-body" x-show="q.trim() !== ''" @click="startCreate()">
                    Create new "<span x-text="q.trim()"></span>"
                </button>
            </div>
            <div class="border rounded p-2 mt-2" x-show="creating" x-cloak>
                <div class="small fw-medium mb-2">New <span x-text="type === 'organization' ? '{{ ($kind ?? '') !== '' ? ($kind.' company') : 'organization' }}' : 'contact'"></span>: <span x-text="q.trim()"></span></div>
                <div class="row g-2">
                    <div class="col-6"><input type="text" class="form-control form-control-sm" x-model="extra.phone" placeholder="Phone (optional)" autocomplete="off"></div>
                    <div class="col-6"><input type="email" class="form-control form-control-sm" x-model="extra.email" placeholder="Email (optional)" autocomplete="off"></div>
                </div>
                <div class="d-flex gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-primary" :disabled="saving" @click="create()">Create and select</button>
                    <button type="button" class="btn btn-sm" @click="creating = false">Cancel</button>
                </div>
            </div>
            <div class="small text-danger mt-1" x-show="error" x-text="error" x-cloak></div>
        </div>
    </template>
</div>
