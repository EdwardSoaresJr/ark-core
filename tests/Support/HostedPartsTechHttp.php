<?php

use App\Ark\Operations\Parts\PartsTechCatalogLauncher;
use App\Ark\Operations\Parts\PartsTechCredentialsResolver;
use App\Ark\Operations\Parts\PartsTechHttpClient;

function bindHostedPartsTechHttpClient(): void
{
    require_once __DIR__.'/HostedDragon.php';

    $client = '/src/Catalog/HostedPartsTechHttpClient.php';
    $root = hostedDragonOverlayRoot($client);
    if ($root === null) {
        test()->markTestSkipped('PartsTech HTTP is owned by ARK Shop.');
    }

    $path = $root.$client;
    require_once $path;
    $launcher = dirname($path).'/HostedPartsTechCatalogLauncher.php';
    if (is_file($launcher)) {
        require_once $launcher;
        app()->bind(PartsTechCatalogLauncher::class, \Ark\Saas\Catalog\HostedPartsTechCatalogLauncher::class);
    }
    app()->scoped(PartsTechHttpClient::class, function ($app): PartsTechHttpClient {
        $resolver = $app->make(PartsTechCredentialsResolver::class);

        return new \Ark\Saas\Catalog\HostedPartsTechHttpClient($resolver->forUser(auth()->user()));
    });
}
