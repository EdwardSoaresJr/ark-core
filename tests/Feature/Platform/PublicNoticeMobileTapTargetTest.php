<?php

test('public notice keeps the tap target outside the text paragraph', function (): void {
    config([
        'website.public_notice' => [
            'text' => 'Demonstration shop for testing only.',
            'link_label' => 'Enter demo',
            'link_url' => '/demo',
        ],
    ]);

    $html = view('partials.public-notice')->render();

    expect($html)
        ->toContain('ark-public-notice')
        ->toContain('ark-public-notice__inner')
        ->toContain('ark-public-notice__text')
        ->toContain('ark-public-notice__link')
        ->toContain('href="/demo"')
        ->toContain('Enter demo');

    expect($html)->toMatch(
        '/<p class="ark-public-notice__text">[^<]*<\/p>\s*<a class="ark-public-notice__link" href="\/demo"/',
    );
    expect($html)->not->toMatch(
        '/<p class="ark-public-notice__text">[^<]*<a class="ark-public-notice__link"/',
    );
});

test('public notice omits the link row when url or label is missing', function (): void {
    config([
        'website.public_notice' => [
            'text' => 'Text only notice.',
            'link_label' => 'Enter demo',
        ],
    ]);

    $html = view('partials.public-notice')->render();

    expect($html)
        ->toContain('ark-public-notice__text')
        ->not->toContain('ark-public-notice__link');
});