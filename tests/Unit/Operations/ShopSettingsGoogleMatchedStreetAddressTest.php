<?php

use App\Ark\Operations\Settings\ShopSettings;

it('formats street address to match google business profile prominence', function (): void {
    $shop = new ShopSettings([
        'address_line_1' => '100 Main Street',
        'address_line_2' => 'Unit D',
    ]);

    expect($shop->googleMatchedStreetAddress())->toBe('100 Main Street D');
});

it('appends bare suite tokens without a unit prefix', function (): void {
    $shop = new ShopSettings([
        'address_line_1' => '100 Main Street',
        'address_line_2' => 'D',
    ]);

    expect($shop->googleMatchedStreetAddress())->toBe('100 Main Street D');
});

it('returns line one when suite is empty', function (): void {
    $shop = new ShopSettings([
        'address_line_1' => '100 Main Street',
        'address_line_2' => null,
    ]);

    expect($shop->googleMatchedStreetAddress())->toBe('100 Main Street');
});

it('falls back to the google-matched publication street when settings have no street', function (): void {
    $shop = new ShopSettings([
        'address_line_1' => '',
        'address_line_2' => null,
    ]);

    expect($shop->publicationStreetAddress())->toBe('100 Main Street Suite A');
});

it('builds maps destination and embed urls from listing refs without a paid places api key', function (): void {
    $shop = new ShopSettings([
        'shop_name' => 'LugsNPlugs Automotive',
        'address_line_1' => '3445 Chelton Loop N',
        'address_line_2' => 'D',
        'city' => 'Colorado Springs',
        'state' => 'CO',
        'postal_code' => '80909',
        'google_place_id' => 'ChIJexampleplaceid000000000',
    ]);

    expect($shop->googleMatchedPostalAddress())->toBe('3445 Chelton Loop N D, Colorado Springs, CO 80909')
        ->and($shop->googleMapsDestinationUrl())->toContain('https://www.google.com/maps/dir/')
        ->and($shop->googleMapsDestinationUrl())->toContain('destination_place_id=ChIJexampleplaceid000000000')
        ->and($shop->googleMapsDestinationUrl())->toContain('LugsNPlugs')
        ->and($shop->googleMapsEmbedUrl())->toContain('output=embed')
        ->and($shop->googleMapsEmbedUrl())->toContain('LugsNPlugs');

    $shop->google_place_id = null;
    expect($shop->googleMapsDestinationUrl())->toStartWith('https://www.google.com/maps/dir/?api=1&destination=')
        ->and($shop->googleMapsDestinationUrl())->toContain(rawurlencode('LugsNPlugs Automotive'));

    $shop->google_maps_url = 'https://maps.google.com/?cid=12345';
    expect($shop->googleMapsDestinationUrl())->toBe('https://maps.google.com/?cid=12345');

    $shop->google_maps_url = 'https://evil.example/embed';
    expect($shop->googleMapsDestinationUrl())->not->toContain('evil.example')
        ->and(ShopSettings::isAllowedGoogleMapsUrl('https://evil.example/embed'))->toBeFalse()
        ->and(ShopSettings::isAllowedGoogleMapsUrl('https://www.google.com/maps/place/LugsNPlugs'))->toBeTrue();
});
