{{-- Portal application shell. Optional published website chrome via CustomerSurfacePublishedChrome. --}}
@props([
    'layout' => 'stack',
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
@endphp

<x-customer.shell
    :layout="$layout"
    :show-nav="$chrome['show_nav'] ?? true"
    :show-footer="$chrome['show_footer'] ?? true"
    :show-theme-toggle="$chrome['show_theme_toggle'] ?? true"
    :default-appearance="$chrome['default_appearance'] ?? 'system'"
    :header-html="$chrome['header_html'] ?? ''"
    :footer-html="$chrome['footer_html'] ?? ''"
    public-surface-page="portal"
>
    {{ $slot }}
</x-customer.shell>
