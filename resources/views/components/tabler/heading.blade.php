@props(['title', 'support' => null, 'backUrl' => null, 'backLabel' => 'Back'])

<header {{ $attributes->class(['ark-ui-heading']) }}>
    <div class="min-w-0">
        @if (filled($backUrl))
            <a href="{{ $backUrl }}" class="ark-back-link"><x-tabler.icon name="arrow-left" />{{ $backLabel }}</a>
        @endif
        <h1 class="ark-ui-heading__title">{{ $title }}</h1>
        @if (filled($support))
            <p class="ark-ui-heading__support">{{ $support }}</p>
        @endif
        {{ $slot }}
    </div>
    @isset($actions)
        <div class="ark-toolbar">{{ $actions }}</div>
    @endisset
</header>
