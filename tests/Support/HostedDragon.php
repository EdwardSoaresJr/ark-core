<?php

function hostedDragonOverlayRoot(
    string $provider = '/src/Dragon/Agent/DragonAgentServiceProvider.php',
    ?string $base = null,
): ?string {
    $candidates = [];

    foreach (['ARK_SHOP_OVERLAY', 'ARK_SAAS_ROOT'] as $envName) {
        $value = getenv($envName);
        if (is_string($value) && $value !== '') {
            $candidates[] = rtrim($value, '/');
        }
    }

    $base ??= base_path();
    // Hosted Stancl pins Core at vendor/ark/core. The Shop overlay lives beside that pin.
    if (str_ends_with($base, '/vendor/ark/core')) {
        $candidates[] = dirname($base, 3).'/packages/ark-shop';
    }

    // Legacy sibling overlay used before Dragon moved into ark-shop.
    $candidates[] = dirname($base).'/ark-saas/saas';

    foreach (array_unique($candidates) as $candidate) {
        if (is_file($candidate.$provider)) {
            return $candidate;
        }
    }

    return null;
}

function bootHostedDragon(): bool
{
    $root = hostedDragonOverlayRoot();
    if ($root === null) {
        return false;
    }

    static $autoloadRoots = [];
    if (! isset($autoloadRoots[$root])) {
        spl_autoload_register(static function (string $class) use ($root): void {
            $prefix = 'Ark\\Saas\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $path = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($path)) {
                require_once $path;
            }
        });
        $autoloadRoots[$root] = true;
    }

    $provider = \Ark\Saas\Dragon\Agent\DragonAgentServiceProvider::class;
    if (app()->getProvider($provider) === null) {
        app()->register($provider);
    }

    return true;
}

function requireHostedDragon(): void
{
    if (! bootHostedDragon()) {
        test()->markTestSkipped('Dragon is owned by ARK Shop.');
    }
}

function grantHostedDragon(): void
{
    if (! bootHostedDragon()) {
        return;
    }

    require_once __DIR__.'/AllowDragonEntitlement.php';

    app()->instance(
        \Ark\Saas\Entitlement\Entitlement::class,
        new \Tests\Support\AllowDragonEntitlement,
    );
}

function migrateHostedDragon(): void
{
    if (! bootHostedDragon()) {
        return;
    }

    $root = hostedDragonOverlayRoot();
    test()->artisan('migrate', [
        '--path' => $root.'/database/migrations/dragon',
        '--realpath' => true,
        '--force' => true,
    ]);
    grantHostedDragon();
}
