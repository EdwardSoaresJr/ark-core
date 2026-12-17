{{-- Portal application shell. Optional published website chrome via CustomerSurfacePublishedChrome. --}}
@props([
    'layout' => 'stack',
    /** Stable axe/Playwright screen marker (data-ark-a11y-screen). Required on customer portal surfaces. */
    'a11yScreen' => null,
])

@php
    $chrome = null;
    if (app()->bound(\App\Ark\Customer\CustomerSurfacePublishedChrome::class)) {
        try {
            $chrome = app(\App\Ark\Customer\CustomerSurfacePublishedChrome::class)->published();
        } catch (\Throwable) {
            $chrome = null;
        }
    }
    $chrome = is_array($chrome) ? $chrome : null;
    // Published website header already links home; guest sign-in needs no second "Home / Sign In" trail.
    $guestEntry = request()->routeIs('portal.index', 'portal.access', 'portal.access.verify');
    $showBreadcrumb = ! ($guestEntry && trim((string) ($chrome['header_html'] ?? '')) !== '');
@endphp

<x-customer.shell
    :layout="$layout"
    :show-breadcrumb="$showBreadcrumb"
    :show-nav="$chrome['show_nav'] ?? true"
    :show-footer="$chrome['show_footer'] ?? true"
    :show-theme-toggle="$chrome['show_theme_toggle'] ?? true"
    :default-appearance="$chrome['default_appearance'] ?? 'system'"
    :header-html="$chrome['header_html'] ?? ''"
    :footer-html="$chrome['footer_html'] ?? ''"
    public-surface-page="portal"
>
    @if (filled($a11yScreen))
        <div data-ark-a11y-screen="{{ $a11yScreen }}">
            {{ $slot }}
        </div>
    @else
        {{ $slot }}
    @endif
</x-customer.shell>
