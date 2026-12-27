<?php

use Illuminate\Support\Env;
use Tests\Support\TestEnvironment;

/**
 * Surface-domain tests mutate process env and Laravel's Env repository.
 * Restore the phpunit/TestEnvironment defaults so later tests boot cleanly.
 */
function restoreCoreTestingProcessEnvironment(): void
{
    foreach ([
        'APP_DOMAIN',
        'PORTAL_DOMAIN',
        'PUBLIC_DOMAIN',
        'LEARN_DOMAIN',
        'SHOP_BASE_URL',
        'SURFACE_PUBLIC_ALIASES',
        'ARK_WEBSITE_HOST',
        'WEBSITE_CUSTOM_DOMAIN',
        'WEBSITE_CANONICAL_USES_CUSTOM_DOMAIN',
    ] as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
    }

    TestEnvironment::set('APP_URL', 'http://localhost');
    TestEnvironment::set('SURFACE_DOMAINS_ENABLED', 'false');

    $property = new ReflectionProperty(Env::class, 'repository');
    $property->setValue(null, null);
}
