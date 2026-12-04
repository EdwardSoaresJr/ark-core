@props([
    'seo',
    'website' => null,
    'indexable' => true,
    'page' => 'home',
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
    :indexable="$indexable"
    :title="$seo['title']"
    :public-surface-page="$page"
    :editorial-sections="true"
    :show-nav="$chrome['show_nav'] ?? true"
    :show-footer="$chrome['show_footer'] ?? true"
    :show-theme-toggle="$chrome['show_theme_toggle'] ?? true"
    :default-appearance="$chrome['default_appearance'] ?? 'system'"
    :header-html="$chrome['header_html'] ?? ''"
    :footer-html="$chrome['footer_html'] ?? ''"
>
    <x-slot:head>
        @include('website.seo', ['seo' => $seo, 'website' => $website])
    </x-slot:head>

    {{ $slot }}
</x-customer.shell>
