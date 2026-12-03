<?php

use App\Ark\Customer\CustomerSurfacePublishedChrome;

function bindPublishedPortalChrome(string $headerHtml): void
{
    app()->instance(CustomerSurfacePublishedChrome::class, new class($headerHtml) implements CustomerSurfacePublishedChrome
    {
        public function __construct(private readonly string $headerHtml) {}

        public function published(): ?array
        {
            return [
                'header_html' => $this->headerHtml,
                'footer_html' => '',
                'show_nav' => true,
                'show_footer' => true,
                'show_theme_toggle' => true,
                'default_appearance' => 'light',
            ];
        }
    });
}

test('guest portal sign in keeps the breadcrumb when Core renders its own header', function () {
    $this->get(route('portal.access'))
        ->assertOk()
        ->assertSee('customer-subheader', false);
});

test('guest portal sign in omits the duplicate breadcrumb under published website chrome', function () {
    bindPublishedPortalChrome('<header data-test-chrome>Shop header</header>');

    $this->get(route('portal.access'))
        ->assertOk()
        ->assertSee('data-test-chrome', false)
        ->assertDontSee('customer-subheader', false);
});

test('empty published header keeps the standalone breadcrumb', function () {
    bindPublishedPortalChrome('   ');

    $this->get(route('portal.access'))
        ->assertOk()
        ->assertSee('customer-subheader', false);
});
