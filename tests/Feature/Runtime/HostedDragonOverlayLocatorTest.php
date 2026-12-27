<?php

test('standalone Core does not invent a Dragon overlay from a sibling checkout', function (): void {
    $previousShop = getenv('ARK_SHOP_OVERLAY');
    $previousSaas = getenv('ARK_SAAS_ROOT');
    putenv('ARK_SHOP_OVERLAY');
    putenv('ARK_SAAS_ROOT');
    unset($_ENV['ARK_SHOP_OVERLAY'], $_ENV['ARK_SAAS_ROOT'], $_SERVER['ARK_SHOP_OVERLAY'], $_SERVER['ARK_SAAS_ROOT']);

    try {
        if (str_ends_with(base_path(), '/vendor/ark/core')) {
            expect(hostedDragonOverlayRoot())->not->toBeNull();
        } else {
            expect(hostedDragonOverlayRoot())->toBeNull()
                ->and(bootHostedDragon())->toBeFalse();
        }
    } finally {
        if (is_string($previousShop) && $previousShop !== '') {
            putenv('ARK_SHOP_OVERLAY='.$previousShop);
        }
        if (is_string($previousSaas) && $previousSaas !== '') {
            putenv('ARK_SAAS_ROOT='.$previousSaas);
        }
    }
});

test('ARK_SHOP_OVERLAY loads the ark-shop Dragon provider when the overlay is present', function (): void {
    $overlay = getenv('ARK_SHOP_OVERLAY') ?: '';
    if ($overlay === '' || ! is_file(rtrim($overlay, '/').'/src/Dragon/Agent/DragonAgentServiceProvider.php')) {
        test()->markTestSkipped('Set ARK_SHOP_OVERLAY to a packages/ark-shop checkout to prove hosted Dragon loading.');
    }

    expect(hostedDragonOverlayRoot())->toBe(rtrim($overlay, '/'))
        ->and(bootHostedDragon())->toBeTrue()
        ->and(class_exists(\Ark\Saas\Dragon\Agent\DragonAgentServiceProvider::class))->toBeTrue();
});
