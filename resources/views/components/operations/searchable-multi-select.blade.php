@props([
    'name',
    'label',
    'options' => [],
    'selected' => [],
    'emptyLabel' => 'None selected',
    'searchPlaceholder' => 'Search…',
    'controlId' => null,
])

@php
    $controlId = $controlId ?: 'multi-select-'.\Illuminate\Support\Str::slug($name);
    $normalizedOptions = collect($options)
        ->map(fn ($option) => [
            'key' => (string) ($option['key'] ?? ''),
            'name' => (string) ($option['name'] ?? $option['key'] ?? ''),
        ])
        ->filter(fn ($option) => $option['key'] !== '')
        ->values()
        ->all();
    $normalizedSelected = collect($selected)->map(fn ($value) => (string) $value)->values()->all();
@endphp

<div
    class="ops-fin-dropdown ops-searchable-multi-select"
    x-data="arkSearchableMultiSelect({
        options: @js($normalizedOptions),
        selected: @js($normalizedSelected),
        emptyLabel: @js($emptyLabel),
    })"
    :class="{ 'is-open': open }"
    @keydown.escape.window="onEscape($event)"
>
    <span class="form-label" id="{{ $controlId }}-label">{{ $label }}</span>
    <div hidden data-searchable-multi-select-inputs data-name="{{ $name }}">
        @forelse ($normalizedSelected as $key)
            <input type="hidden" name="{{ $name }}[]" value="{{ $key }}">
        @empty
            <input type="hidden" name="{{ $name }}[]" value="" disabled>
        @endforelse
    </div>
    <button
        type="button"
        class="ops-fin-dropdown__trigger"
        id="{{ $controlId }}-trigger"
        aria-haspopup="listbox"
        :aria-expanded="open.toString()"
        aria-labelledby="{{ $controlId }}-label {{ $controlId }}-trigger"
        @click="toggle()"
    >
        <span class="ops-fin-dropdown__value" x-text="summary"></span>
        <span class="ops-fin-dropdown__chevron" aria-hidden="true"></span>
    </button>
    <div
        class="ops-fin-dropdown__menu"
        x-show="open"
        x-cloak
        @click.outside="close()"
        role="listbox"
        aria-multiselectable="true"
        :aria-labelledby="'{{ $controlId }}-label'"
    >
        <div class="ops-fin-dropdown__search">
            <input
                type="search"
                class="form-control form-control-sm"
                placeholder="{{ $searchPlaceholder }}"
                aria-label="{{ $searchPlaceholder }}"
                x-model="query"
                @keydown.arrow-down.prevent="move(1)"
                @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="chooseActive()"
                x-ref="search"
            >
        </div>
        <div class="ops-fin-dropdown__options">
            <template x-if="filtered.length === 0">
                <div class="px-2 py-1 small text-secondary">No matches</div>
            </template>
            <template x-for="(option, index) in filtered" :key="option.key">
                <button
                    type="button"
                    class="ops-fin-dropdown__option"
                    :class="{ 'is-selected': isSelected(option.key), 'is-active': activeIndex === index }"
                    role="option"
                    :aria-selected="isSelected(option.key).toString()"
                    @click="toggleOption(option.key)"
                    @mouseenter="activeIndex = index"
                >
                    <span class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" tabindex="-1" :checked="isSelected(option.key)" @click.prevent>
                        <span class="form-check-label" x-text="option.name"></span>
                    </span>
                </button>
            </template>
        </div>
    </div>
    {{ $slot }}
</div>
