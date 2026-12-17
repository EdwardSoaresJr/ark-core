@props([
    'layout' => 'stack',
    'indexable' => false,
    'title' => null,
    'showNav' => true,
    'showFooter' => true,
    /** When false, the shell omits the public appearance (light/dark) toggle in the header. */
    'showThemeToggle' => true,
    /** Website default appearance when the visitor has not chosen: light, dark, or system. */
    'defaultAppearance' => 'system',
    /** When false, the shell omits the breadcrumb strip (booking and other focused flows). */
    'showBreadcrumb' => true,
    'publicSurfacePage' => null,
    /** Full-bleed public page sections; inner content keeps customer-page-inset */
    'editorialSections' => false,
    /**
     * Optional published website chrome HTML (scoped by the host). When non-empty, Core omits
     * its own site-header for that region. Operational portal body stays in $slot.
     */
    'headerHtml' => '',
    'footerHtml' => '',
    'vite' => ['resources/css/app.css', 'resources/js/app.js'],
])

@php
    $headerData = \App\Ark\Customer\CustomerSurfaceHeaderData::viewData();
    $theme = \App\Ark\Customer\Theme\CustomerThemes::current();
    $appearance = in_array($defaultAppearance, ['light', 'dark', 'system'], true) ? $defaultAppearance : 'system';
    $designedHeader = is_string($headerHtml) && trim($headerHtml) !== '';
    $designedFooter = is_string($footerHtml) && trim($footerHtml) !== '';
    $useCoreNav = $showNav && ! $designedHeader;
    $useCoreFooter = $showFooter && ! $designedFooter;

    $mainClass = $layout === 'split'
        ? 'customer-shell__main customer-shell__main--split'
        : 'customer-shell__main';
@endphp

<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    data-default-appearance="{{ $appearance }}"
    data-appearance-toggle="{{ $showThemeToggle ? '1' : '0' }}"
>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="color-scheme" content="light dark">
        @if (! $indexable)
            <meta name="robots" content="noindex,nofollow,noarchive">
        @endif
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? $headerData['shop']->displayName() }}</title>

        @isset($head)
            {{ $head }}
        @endisset

        @if (filled($theme->faviconUrl()))
            @if (str_ends_with($theme->faviconUrl(), '.svg'))
                <link rel="icon" href="{{ substr($theme->faviconUrl(), 0, -4) }}.ico" sizes="any">
                <link rel="icon" type="image/svg+xml" href="{{ $theme->faviconUrl() }}">
                <link rel="icon" type="image/png" sizes="32x32" href="{{ substr($theme->faviconUrl(), 0, -4) }}-32.png">
                <link rel="icon" type="image/png" sizes="16x16" href="{{ substr($theme->faviconUrl(), 0, -4) }}-16.png">
                <link rel="apple-touch-icon" href="{{ substr($theme->faviconUrl(), 0, -4) }}-32.png">
            @else
                <link rel="icon" href="{{ $theme->faviconUrl() }}">
                <link rel="apple-touch-icon" href="{{ $theme->faviconUrl() }}">
            @endif
        @else
            <link rel="icon" type="image/svg+xml" href="{{ $theme->monogramIcon($headerData['shop']->displayName()) }}">
        @endif

        @include('partials.customer.theme-init')

        @if ($theme->fontStylesheets() !== [])
            <link rel="preconnect" href="https://fonts.bunny.net">
            @foreach ($theme->fontStylesheets() as $stylesheet)
                <link href="{{ $stylesheet }}" rel="stylesheet">
            @endforeach
        @endif

        @stack('commercial-scripts')
        @include('partials.shop-channel')
        @vite($vite)
        <style data-customer-theme>{!! $theme->css() !!}</style>
    </head>
    <body
        class="flex min-h-screen flex-col font-sans text-slate-950 antialiased public-surface"
        data-customer-header="{{ $theme->header() }}"
        @if (filled($publicSurfacePage)) data-public-surface-page="{{ $publicSurfacePage }}" @endif
    >
        <a class="customer-skip-link" href="#customer-main">Skip to main content</a>
        @include('partials.public-notice')
        <div class="customer-shell flex flex-1 flex-col">
            @if ($designedHeader)
                {!! $headerHtml !!}
            @elseif ($useCoreNav)
                @include('partials.customer.site-header', $headerData + ['showThemeToggle' => $showThemeToggle])
            @endif

            @if ($showBreadcrumb)
                @include('partials.customer.breadcrumb-subheader')
            @endif

            <main
                id="customer-main"
                tabindex="-1"
                @class([
                $mainClass,
                'flex-1',
                'customer-shell__main--editorial' => $editorialSections,
                'customer-page-inset' => ! $editorialSections,
            ])>
                {{ $slot }}
            </main>

            @if ($designedFooter)
                {!! $footerHtml !!}
            @elseif ($useCoreFooter)
                @include('partials.customer.site-footer', $headerData)
            @endif

            @stack('public-surface-footer')
        </div>

        <x-operations.image-lightbox />
    </body>
</html>
