@props(['title', 'support' => null, 'backUrl' => null, 'backLabel' => 'Back', 'context' => null, 'level' => 1])

<header {{ $attributes->class(['ark-ui-heading']) }}>
    @if (filled($backUrl) || filled($context) || isset($menu))
        <div class="ark-ui-heading__nav">
            @if (filled($backUrl))
                <a href="{{ $backUrl }}" class="ark-back-link"><x-tabler.icon name="chevron-left" />{{ $backLabel }}</a>
            @endif
            @if (filled($context))
                <span class="ark-ui-heading__context">{{ $context }}</span>
            @endif
            @isset($menu)
                <div class="ark-ui-heading__menu">{{ $menu }}</div>
            @endisset
        </div>
    @endif
    <div class="ark-ui-heading__main">
        <div class="ark-ui-heading__title-row">
            <h{{ $level }} class="ark-ui-heading__title">{{ $title }}</h{{ $level }}>
            {{ $badge ?? '' }}
            @isset($actions)
                <div class="ark-toolbar ark-ui-heading__actions">{{ $actions }}</div>
            @endisset
        </div>
        @if (filled($support))
            <p class="ark-ui-heading__support">{{ $support }}</p>
        @endif
        {{ $slot }}
    </div>
</header>
