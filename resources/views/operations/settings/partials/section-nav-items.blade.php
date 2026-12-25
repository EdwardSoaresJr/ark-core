@foreach ($settingsNav as $group => $items)
    <div class="card-header py-2">
        <div class="subheader text-uppercase fw-semibold ops-settings-nav__group">{{ $group }}</div>
    </div>
    <div class="list-group list-group-flush">
        @foreach ($items as $item)
            @if (! empty($item['children']))
                @if ($current !== null)
                    <a href="{{ $financialHref('labor') }}" @class(['list-group-item', 'list-group-item-action', 'ops-settings-nav__parent', 'active' => $item['key'] === $current]) @if ($item['key'] === $current) aria-current="page" @endif>
                        <span>{{ $item['label'] }}</span>
                    </a>
                    @foreach ($item['children'] as $child)
                        <a href="{{ $financialHref($child['tab']) }}" class="list-group-item list-group-item-action ops-settings-nav__child">{{ $child['label'] }}</a>
                    @endforeach
                @else
                    <button
                        type="button"
                        class="list-group-item list-group-item-action ops-settings-nav__parent"
                        :class="{ 'active': active === 'financial' }"
                        :aria-expanded="financialNavOpen.toString()"
                        @click="toggleFinancialNav()"
                    >
                        <span>{{ $item['label'] }}</span>
                        <span aria-hidden="true" x-text="financialNavOpen ? '▾' : '▸'"></span>
                    </button>
                    <div x-show="financialNavOpen" x-cloak>
                        @foreach ($item['children'] as $child)
                            <button
                                type="button"
                                class="list-group-item list-group-item-action ops-settings-nav__child"
                                :class="{ 'active': active === 'financial' && financialTab === @js($child['tab']) }"
                                :aria-current="active === 'financial' && financialTab === @js($child['tab']) ? 'page' : null"
                                @click="setFinancialSection(@js($child['tab']))"
                            >{{ $child['label'] }}</button>
                        @endforeach
                    </div>
                @endif
            @elseif ($current !== null)
                <a
                    href="{{ $linkTo($item) }}"
                    @class(['list-group-item', 'list-group-item-action', 'active' => $item['key'] === $current])
                    @if ($item['key'] === $current) aria-current="page" @endif
                >{{ $item['label'] }}</a>
            @elseif (isset($item['href']))
                <a href="{{ $item['href'] }}" class="list-group-item list-group-item-action">{{ $item['label'] }}</a>
            @else
                <button
                    type="button"
                    class="list-group-item list-group-item-action"
                    :class="{ 'active': active === @js($item['key']) }"
                    :aria-current="active === @js($item['key']) ? 'page' : null"
                    @click="setActive(@js($item['key']))"
                >{{ $item['label'] }}</button>
            @endif
        @endforeach
    </div>
@endforeach
