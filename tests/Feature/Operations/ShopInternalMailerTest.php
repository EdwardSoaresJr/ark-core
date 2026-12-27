<?php

use App\Ark\Operations\Settings\ShopIntegrationRuntimeConfig;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Support\Facades\Schema;

test('shop runtime config does not switch a broken postmark mailer', function () {
    config()->set('mail.default', 'postmark');
    config()->set('services.postmark.token', null);

    ShopSettings::current()->persistTrusted([
        'postmark_token' => null,
    ]);

    ShopIntegrationRuntimeConfig::apply();

    expect(config('mail.default'))->toBe('postmark')
        ->and(config('services.postmark.token'))->toBeNull();
});

test('disconnected shop does not copy a stored postmark token into laravel mail', function () {
    config()->set('mail.default', 'smtp');
    config()->set('services.postmark.token', null);

    ShopSettings::current()->persistTrusted([
        'platform_status' => null,
        'platform_credential' => null,
        'postmark_token' => 'shop-postmark-token',
    ]);

    ShopIntegrationRuntimeConfig::apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('services.postmark.token'))->toBeNull();

    if (Schema::hasColumn('shop_settings', 'postmark_token')) {
        expect(ShopSettings::current()->fresh()->postmark_token)->toBe('shop-postmark-token');
    }
});

test('connected shop does not apply leftover postmark tokens to laravel mail', function () {
    config()->set('mail.default', 'smtp');
    config()->set('services.postmark.token', null);

    enableHostedPlatformMail();
    ShopIntegrationRuntimeConfig::apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('services.postmark.token'))->toBeNull();

    if (Schema::hasColumn('shop_settings', 'postmark_token')) {
        expect(ShopSettings::current()->fresh()->postmark_token)->toBe('leftover-shop-postmark');
    }
});

test('configured smtp and log mailers are left alone', function () {
    enableHostedPlatformMail();

    config()->set('mail.default', 'smtp');
    ShopIntegrationRuntimeConfig::apply();
    expect(config('mail.default'))->toBe('smtp');

    config()->set('mail.default', 'log');
    ShopIntegrationRuntimeConfig::apply();
    expect(config('mail.default'))->toBe('log');

    config()->set('mail.default', 'array');
    ShopIntegrationRuntimeConfig::apply();
    expect(config('mail.default'))->toBe('array');
});
