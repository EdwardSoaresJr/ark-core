{{--
    Browsable searchable directory combobox with inline create.
    Writes the chosen id to a hidden input named $field.
    The results menu is floated to document.body (fixed) so modal overflow cannot clip it.
    Params: type (person|organization), field, label?, kind?, organizationId?, placeholder?, required?,
            selected?, allowCreate?, createLabel?, showNewButton? (default true)
--}}
@php
    $pickerType = $type ?? 'person';
    $createRoute = $pickerType === 'organization'
        ? 'operations.directory.inline.organizations.store'
        : 'operations.directory.inline.people.store';
    $allowCreate = $allowCreate ?? true;
    $showNewButton = $showNewButton ?? $allowCreate;
    $selectedPayload = null;
    if (! empty($selected) && is_object($selected)) {
        $selectedPayload = [
            'id' => $selected->id,
            'name' => method_exists($selected, 'displayName') ? $selected->displayName() : (method_exists($selected, 'name') ? $selected->name() : (string) ($selected->name ?? '')),
            'subtitle' => $selectedSubtitle ?? '',
        ];
    } elseif (is_array($selected ?? null)) {
        $selectedPayload = $selected;
    }
@endphp
<div
    class="ark-directory-picker"
    data-directory-picker="{{ $pickerType }}"
    x-data="arkRoDirectoryPicker({
        type: @js($pickerType),
        kind: @js($kind ?? ''),
        field: @js($field),
        organizationId: @js($organizationId ?? null),
        searchUrl: @js(route('operations.directory.search')),
        createUrl: @js(route($createRoute)),
        csrf: @js(csrf_token()),
        selected: @js($selectedPayload),
        allowCreate: @js((bool) $allowCreate),
        createLabel: @js($createLabel ?? null),
        limit: 25,
    })"
    @click.outside="onOutside($event)"
>
    <input type="hidden" name="{{ $field }}" :value="selected ? selected.id : ''" @if(!empty($required)) :required="! selected" @endif>

    @isset($label)
        <div class="d-flex align-items-center justify-content-between gap-2 mb-1" style="min-height: 1.5rem;">
            <label class="form-label mb-0">{{ $label }}</label>
            @if ($showNewButton)
                <button type="button" class="btn btn-sm btn-ghost-primary py-0" data-directory-new @click="startCreate()" x-show="! selected && ! creating" x-cloak>
                    <span x-text="newActionLabel"></span>
                </button>
            @endif
        </div>
    @else
        @if ($showNewButton)
            <div class="d-flex justify-content-end mb-1" style="min-height: 1.5rem;" x-show.important="! selected && ! creating" x-cloak>
                <button type="button" class="btn btn-sm btn-ghost-primary py-0" data-directory-new @click="startCreate()">
                    <span x-text="newActionLabel"></span>
                </button>
            </div>
        @endif
    @endisset

    <template x-if="selected">
        <div class="d-flex align-items-center gap-2 border rounded px-2 py-1 bg-body" data-directory-selected>
            <div class="min-w-0 flex-fill">
                <div class="fw-medium text-truncate" x-text="selected.name"></div>
                <div class="small text-secondary text-truncate" x-show="selected.subtitle" x-text="selected.subtitle"></div>
            </div>
            <button type="button" class="btn btn-sm" @click="clear(); openMenu(); $nextTick(() =>$refs.search?.focus())">Change</button>
        </div>
    </template>

    <template x-if="! selected && ! creating">
        <div class="position-relative" x-ref="anchor">
            <div class="input-group">
                <input
                    type="search"
                    class="form-control"
                    x-ref="search"
                    x-model="q"
                    @input="onInput()"
                    @focus="onFocus()"
                    @keydown="onKeydown($event)"
                    placeholder="{{ $placeholder ?? 'Search or browse the directory' }}"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    :aria-expanded="open ? 'true' : 'false'"
                    aria-label="{{ $label ?? 'Search the directory' }}"
                    data-directory-search
                >
                <button type="button" class="btn" @click="openMenu(); $refs.search?.focus()" title="Browse Directory" aria-label="Browse Directory">
                    <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-tabler" width="18" height="18" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
                        <path d="M6 9l6 6l6 -6"/>
                    </svg>
                </button>
            </div>
        </div>
    </template>

    {{-- Kept as a sibling so x-ref survives; JS moves it to document.body while open. --}}
    <div
        class="list-group shadow bg-body border rounded overflow-auto ark-directory-picker-menu"
        x-ref="menu"
        x-show="open"
        x-cloak
        :style="menuStyle"
        :data-directory-placement="placement"
        role="listbox"
        data-directory-menu
    >
        <template x-for="(row, index) in results" :key="row.type + '-' + row.id">
            <button
                type="button"
                class="list-group-item list-group-item-action text-start bg-body"
                :class="{ 'active': highlight === index }"
                role="option"
                @mousedown.prevent="pick(row)"
                @mouseenter="highlight = index"
            >
                <span class="fw-medium" x-text="row.name"></span>
                <span class="small text-secondary d-block" x-text="row.subtitle"></span>
            </button>
        </template>

        <div class="list-group-item small text-secondary bg-body" x-show="loading && results.length === 0">Loading…</div>
        <div class="list-group-item small text-secondary bg-body" x-show="! loading && results.length === 0">
            No matches.
        </div>
        <button type="button" class="list-group-item list-group-item-action small bg-body" x-show="hasMore && ! loading" @mousedown.prevent="loadMore()">
            Load more…
        </button>
        <div class="list-group-item small text-secondary bg-body" x-show="loading && results.length > 0">Loading more…</div>

        <template x-if="allowCreate">
            <button type="button" class="list-group-item list-group-item-action text-primary bg-body" @mousedown.prevent="startCreate()">
                <span x-text="q.trim() !== '' ? ('Create \"' + q.trim() + '\"') : newActionLabel"></span>
            </button>
        </template>
    </div>

    <div class="border rounded p-2 mt-1 bg-body" x-show="creating" x-cloak data-directory-create>
        <div class="small fw-medium mb-2">New <span x-text="entityLabel"></span></div>
        <div class="mb-2">
            <label class="form-label">Name</label>
            <input type="text" class="form-control" x-model="createName" placeholder="Required" autocomplete="off" data-directory-create-name>
        </div>
        <div class="row g-2">
            <div class="col-sm-6">
                <label class="form-label">Phone</label>
                <input type="text" class="form-control" x-model="extra.phone" placeholder="Optional" autocomplete="off">
            </div>
            <div class="col-sm-6">
                <label class="form-label">Email</label>
                <input type="email" class="form-control" x-model="extra.email" placeholder="Optional" autocomplete="off">
            </div>
        </div>

        <div class="mt-2" x-show="matches.length > 0" x-cloak>
            <div class="small text-secondary mb-1">Existing matches — select one or create anyway:</div>
            <template x-for="row in matches" :key="'match-' + row.id">
                <button type="button" class="btn btn-sm btn-outline-primary me-1 mb-1" @click="pick(row)" x-text="row.name"></button>
            </template>
            <button type="button" class="btn btn-sm btn-ghost-secondary mb-1" :disabled="saving" @click="create({ confirmDuplicate: true })">Create Anyway</button>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-2">
            <button type="button" class="btn btn-primary" :disabled="saving" @click="create()" data-directory-create-submit>Create and Select</button>
            <button type="button" class="btn" @click="cancelCreate()">Cancel</button>
        </div>
    </div>

    <div class="small text-danger mt-1" x-show="error" x-text="error" x-cloak data-directory-error></div>
</div>
