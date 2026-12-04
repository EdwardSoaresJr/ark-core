@foreach ($navItems as $item)
    @php
        $children = is_array($item['children'] ?? null) ? $item['children'] : [];
        $linkClass = [
            'customer-header__nav-link',
            'customer-header__nav-link--active' => $item['active'],
            'customer-header__nav-link--book' => $item['appointment'] ?? false,
            'customer-header__nav-link--utility' => $item['utility'] ?? false,
            'customer-header__nav-link--parent' => $children !== [],
        ];
    @endphp
    @if ($children !== [])
        <div class="customer-header__nav-group">
            <a
                href="{{ $item['href'] === '#' ? ($children[0]['href'] ?? '#') : $item['href'] }}"
                @class($linkClass)
                @if ($item['href'] === '#') aria-haspopup="true" @endif
            >
                {{ $item['label'] }}
            </a>
            <div class="customer-header__nav-children" role="group" aria-label="{{ $item['label'] }}">
                @foreach ($children as $child)
                    <a
                        href="{{ $child['href'] }}"
                        @class([
                            'customer-header__nav-link',
                            'customer-header__nav-link--child',
                            'customer-header__nav-link--active' => $child['active'],
                        ])
                    >
                        {{ $child['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    @else
        <a
            href="{{ $item['href'] }}"
            @class($linkClass)
        >
            {{ $item['label'] }}
        </a>
    @endif
@endforeach

@if (auth('portal')->check())
    <form method="POST" action="{{ route('portal.logout') }}" class="customer-header__sign-out">
        @csrf
        <button type="submit" class="customer-header__sign-out-btn">
            Sign out
        </button>
    </form>
@endif
