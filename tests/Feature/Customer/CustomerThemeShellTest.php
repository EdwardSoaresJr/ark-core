<?php

use App\Ark\Customer\CustomerSiteNavigation;
use App\Ark\Customer\CustomerSurfaceNavigation;
use App\Ark\Customer\Theme\CustomerThemeSource;
use App\Ark\Customer\Theme\CustomerThemes;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Support\Facades\Blade;

function customerShellHtml(): string
{
    return Blade::render('<x-customer.shell>body</x-customer.shell>');
}

beforeEach(function () {
    ShopSettings::current()->update(['shop_name' => 'Fir Auto', 'phone' => '5550100199']);
    ShopSettings::forgetCurrent();
});

test('without a host theme source the customer shell uses Core defaults and the shop name', function () {
    if (! file_exists(public_path('build/manifest.json'))) {
        $this->markTestSkipped('Vite build assets are not present.');
    }

    $html = customerShellHtml();

    expect($html)
        ->toContain('<style data-customer-theme>.public-surface{--public-brand:#0b5ed7;')
        ->toContain('data-customer-header="light"')
        ->toContain('data-public-surface-theme-toggle')
        ->toContain('Host and parent-domain cookies disagree')
        ->toContain('max-age=0')
        ->toContain('<title>Fir Auto</title>')
        ->toContain('<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,')
        ->not->toContain('ark-32x32.png')
        ->not->toContain('ARK_SMS_FINAL_DROP_IN_PACK/manifest.json');
});

test('the customer shell can omit the public appearance toggle for Sites Website Layout', function () {
    if (! file_exists(public_path('build/manifest.json'))) {
        $this->markTestSkipped('Vite build assets are not present.');
    }

    $html = Blade::render('<x-customer.shell :show-theme-toggle="false">body</x-customer.shell>');

    expect($html)
        ->not->toContain('data-public-surface-theme-toggle')
        ->toContain('customer-shell__main')
        ->toContain('body');
});

test('a host theme source sets the brand, header, fonts, and favicon of every customer page', function () {
    if (! file_exists(public_path('build/manifest.json'))) {
        $this->markTestSkipped('Vite build assets are not present.');
    }

    app()->instance(CustomerThemeSource::class, new class implements CustomerThemeSource
    {
        public function theme(): ?array
        {
            return ['brand' => '#e37b24', 'header' => 'dark', 'font_body' => 'roboto', 'favicon' => '/_sites/assets/0123456789abcdef0123456789abcdef01234567.png'];
        }
    });

    $html = customerShellHtml();

    expect($html)
        ->toContain('--public-brand:#e37b24;')
        ->toContain('data-customer-header="dark"')
        ->toContain('family=roboto:400,500,700,900')
        ->toContain('<link rel="icon" href="/_sites/assets/0123456789abcdef0123456789abcdef01234567.png">')
        ->not->toContain('ark-32x32.png')
        ->not->toContain('sizes="32x32"');
});

test('an svg shop favicon also links the ico and png fallbacks', function () {
    if (! file_exists(public_path('build/manifest.json'))) {
        $this->markTestSkipped('Vite build assets are not present.');
    }

    app()->instance(CustomerThemeSource::class, new class implements CustomerThemeSource
    {
        public function theme(): ?array
        {
            return ['favicon' => '/shop-files/brand-icons/favicon-abc123def456.svg'];
        }
    });

    $html = customerShellHtml();

    expect($html)
        ->toContain('<link rel="icon" href="/shop-files/brand-icons/favicon-abc123def456.ico" sizes="any">')
        ->toContain('<link rel="icon" type="image/svg+xml" href="/shop-files/brand-icons/favicon-abc123def456.svg">')
        ->toContain('<link rel="icon" type="image/png" sizes="32x32" href="/shop-files/brand-icons/favicon-abc123def456-32.png">')
        ->toContain('<link rel="icon" type="image/png" sizes="16x16" href="/shop-files/brand-icons/favicon-abc123def456-16.png">')
        ->not->toContain('data:image/svg+xml,');
});

test('a failing theme source never breaks a customer page', function () {
    app()->instance(CustomerThemeSource::class, new class implements CustomerThemeSource
    {
        public function theme(): ?array
        {
            throw new RuntimeException('website unavailable');
        }
    });

    expect(CustomerThemes::current()->toArray()['brand'])->toBe('#0b5ed7');
});

test('a host site navigation replaces the website links, keeps booking and sign-in, and drops links off this host', function () {
    app()->instance(CustomerSiteNavigation::class, new class implements CustomerSiteNavigation
    {
        public function links(): ?array
        {
            return [
                ['label' => 'Home', 'href' => '/', 'active' => true],
                ['label' => 'Services', 'href' => '/services', 'active' => false],
                ['label' => 'Elsewhere', 'href' => 'https://evil.test/', 'active' => false],
                ['label' => 'Protocol relative', 'href' => '//evil.test/', 'active' => false],
                ['label' => '', 'href' => '/blank', 'active' => false],
            ];
        }
    });

    $items = app(CustomerSurfaceNavigation::class)->items();
    $labels = array_column($items, 'label');

    expect($labels)->toBe(['Home', 'Services', 'Request an appointment', 'Sign In'])
        ->and(array_column($items, 'href'))->not->toContain('https://evil.test/')->not->toContain('//evil.test/');
});

test('a host site navigation keeps one level of nested children under the parent', function () {
    app()->instance(CustomerSiteNavigation::class, new class implements CustomerSiteNavigation
    {
        public function links(): ?array
        {
            return [
                [
                    'label' => 'Services',
                    'href' => '/services',
                    'active' => true,
                    'children' => [
                        ['label' => 'Brakes', 'href' => '/services/brakes', 'active' => true],
                        ['label' => 'Evil', 'href' => 'https://evil.test/', 'active' => false],
                    ],
                ],
                [
                    'label' => 'Label only',
                    'href' => '#',
                    'active' => false,
                    'children' => [
                        ['label' => 'About', 'href' => '/about', 'active' => false],
                    ],
                ],
            ];
        }
    });

    $items = app(CustomerSurfaceNavigation::class)->shopLinks();

    expect($items[0]['label'])->toBe('Services')
        ->and($items[0]['children'])->toHaveCount(1)
        ->and($items[0]['children'][0]['label'])->toBe('Brakes')
        ->and($items[1]['label'])->toBe('Label only')
        ->and($items[1]['href'])->toBe('#')
        ->and($items[1]['children'][0]['href'])->toBe('/about');
});

test('a host site navigation that returns null keeps Core links', function () {
    app()->instance(CustomerSiteNavigation::class, new class implements CustomerSiteNavigation
    {
        public function links(): ?array
        {
            return null;
        }
    });

    expect(array_column(app(CustomerSurfaceNavigation::class)->shopLinks(), 'label'))->toContain('Problems', 'Warranty', 'Financing');
});
