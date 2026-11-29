<?php

test('staff topbar hamburger meets the 44px mobile tap target', function (): void {
    $css = file_get_contents(resource_path('css/tabler.css'));

    expect($css)
        ->toContain('.ark-topbar-hamburger.navbar-toggler')
        ->toContain('min-width: 2.75rem')
        ->toContain('min-height: 2.75rem');
});

test('narrow page-context actions scroll instead of widening the document', function (): void {
    $css = file_get_contents(resource_path('css/tabler.css'));

    expect($css)
        ->toContain('.ark-page-context__actions')
        ->toContain('overflow-x: auto')
        ->toContain('overscroll-behavior-x: contain');
});
