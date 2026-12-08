<?php

declare(strict_types=1);

use App\Ark\Operations\Settings\ShopSettings;

beforeEach(function () {
    ShopSettings::current()->update([
        'shop_name' => 'Test Shop',
    ]);
});

it('portal access sign-in contact field uses a valid autocomplete token', function () {
    $html = (string) $this->get(route('portal.access'))->assertOk()->getContent();

    expect($html)->toContain('data-ark-a11y-screen="portal-access"');
    expect($html)->toContain('id="contact"');
    expect($html)->toContain('autocomplete="username"');
    expect($html)->not->toContain('autocomplete="email tel"');
    expect($html)->toContain('class="customer-skip-link"');
    expect($html)->toContain('id="customer-main"');
});