@props([
    'id' => null,
    'label',
    'description' => null,
    'count' => null,
    'variant' => 'lane',
    'href' => null,
    'linkTitle' => null,
])

<div class="d-flex align-items-start justify-content-between gap-2 mb-2">
    <div class="min-w-0 flex-fill">
        @if (filled($href))
            <a
                href="{{ $href }}"
                class="d-inline-flex align-items-center gap-2 text-reset text-decoration-none"
                @if (filled($linkTitle)) title="{{ $linkTitle }}" @endif
            >
                @if ($variant === 'lane')
                    <h2
                        @if ($id) id="{{ $id }}" @endif
                        class="subheader mb-0 text-truncate"
                    >
                        {{ $label }}
                    </h2>
                @else
                    <h3
                        @if ($id) id="{{ $id }}" @endif
                        class="card-title mb-0 text-truncate"
                    >
                        {{ $label }}
                        @if ($variant === 'home' && $count !== null && (int) $count > 0)
                            <x-operations.pressure-count :count="$count" inline />
                        @endif
                    </h3>
                @endif
                <span class="badge bg-secondary-lt" aria-hidden="true">Open</span>
            </a>
        @else
            @if ($variant === 'lane')
                <h2
                    @if ($id) id="{{ $id }}" @endif
                    class="subheader mb-0 text-truncate"
                >
                    {{ $label }}
                </h2>
            @else
                <h3
                    @if ($id) id="{{ $id }}" @endif
                    class="card-title mb-0"
                >
                    {{ $label }}
                    @if ($count !== null && (int) $count > 0 && ($variant === 'home' || $variant === 'section'))
                        <x-operations.pressure-count :count="$count" inline />
                    @endif
                </h3>
            @endif
        @endif

        @if (filled($description))
            <p class="text-secondary small mb-0">{{ $description }}</p>
        @endif
    </div>

    @if ($variant === 'lane' && $count !== null)
        <x-operations.pressure-count :count="$count" />
    @endif

    @isset($actions)
        <div class="d-flex flex-wrap align-items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
