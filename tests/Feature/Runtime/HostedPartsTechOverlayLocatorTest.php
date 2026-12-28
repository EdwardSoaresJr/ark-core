<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../Support/HostedPartsTechHttp.php';

test('PartsTech overlay resolution binds the selected deployment configuration', function (string $configuration, ?string $expected, bool $launcher): void {
    $root = sys_get_temp_dir().'/ark-partstech-overlay-'.Str::uuid();
    File::ensureDirectoryExists($root);

    try {
        $hosted = str_starts_with($configuration, 'hosted');
        $base = $hosted ? $root.'/deployment/vendor/ark/core' : $root.'/standalone/core';
        File::ensureDirectoryExists($base);

        $locations = [
            'shop' => $root.'/explicit-shop',
            'saas' => $root.'/explicit-saas',
            'package' => $root.'/deployment/packages/ark-shop',
            'legacy' => dirname($base).'/ark-saas/saas',
        ];

        $available = match ($configuration) {
            'standalone', 'hosted missing' => [],
            'explicit shop' => ['shop', 'saas', 'legacy'],
            'explicit saas' => ['saas', 'legacy'],
            'hosted package' => ['package', 'legacy'],
            'hosted explicit' => ['shop', 'package', 'legacy'],
            'hosted invalid explicit fallback' => ['package'],
            'legacy', 'hosted legacy', 'legacy without launcher' => ['legacy'],
        };

        foreach ($available as $name) {
            $directory = $locations[$name].'/src/Catalog';
            File::ensureDirectoryExists($directory);
            File::put($directory.'/HostedPartsTechHttpClient.php', <<<'PHP'
                <?php
                namespace Ark\Saas\Catalog;
                class HostedPartsTechHttpClient extends \App\Ark\Operations\Parts\PartsTechHttpClient
                {
                    public function __construct(public mixed $login) {}
                }
                PHP);
            if ($launcher) {
                File::put($directory.'/HostedPartsTechCatalogLauncher.php', <<<'PHP'
                    <?php
                    namespace Ark\Saas\Catalog;
                    class HostedPartsTechCatalogLauncher extends \App\Ark\Operations\Parts\PartsTechCatalogLauncher
                    {
                        public function __construct() {}
                    }
                    PHP);
            }
        }

        $env = ['ARK_SHOP_OVERLAY' => false, 'ARK_SAAS_ROOT' => false];
        if (in_array($configuration, ['explicit shop', 'hosted explicit'], true)) {
            $env['ARK_SHOP_OVERLAY'] = $locations['shop'].'/';
            $env['ARK_SAAS_ROOT'] = $locations['saas'];
        }
        if ($configuration === 'explicit saas') {
            $env['ARK_SAAS_ROOT'] = $locations['saas'];
        }
        if ($configuration === 'hosted invalid explicit fallback') {
            $env['ARK_SHOP_OVERLAY'] = $root.'/missing';
        }

        $script = <<<'PHP'
            namespace App\Ark\Operations\Parts {
                class PartsTechHttpClient {}
                class PartsTechCatalogLauncher {}
                class PartsTechCredentialsResolver {
                    public function forUser($user) { return 'fixture-credentials'; }
                }
            }
            namespace {
                require $argv[1];
                $container = new \Illuminate\Foundation\Application($argv[2]);
                $auth = \Mockery::mock(\Illuminate\Contracts\Auth\Factory::class, \Illuminate\Contracts\Auth\Guard::class);
                $auth->shouldReceive('user')->andReturnNull();
                $container->instance('auth', $auth);
                function test() {
                    return new class {
                        public function markTestSkipped(string $message): void { throw new \RuntimeException($message); }
                    };
                }
                require $argv[3];
                try {
                    bindHostedPartsTechHttpClient();
                    $client = $container->make(\App\Ark\Operations\Parts\PartsTechHttpClient::class);
                    $launcher = $container->make(\App\Ark\Operations\Parts\PartsTechCatalogLauncher::class);
                    echo json_encode([
                        'client' => (new \ReflectionClass($client))->getFileName(),
                        'launcher' => (new \ReflectionClass($launcher))->getFileName(),
                        'credentials' => $client->login,
                    ]);
                } catch (\RuntimeException $e) {
                    echo json_encode([
                        'skipped' => $e->getMessage(),
                        'bound' => $container->bound(\App\Ark\Operations\Parts\PartsTechHttpClient::class),
                    ]);
                }
            }
            PHP;

        $core = dirname(__DIR__, 3);
        $process = new Process([
            PHP_BINARY, '-r', $script, '--', $core.'/vendor/autoload.php', $base,
            $core.'/tests/Support/HostedPartsTechHttp.php',
        ], $core, $env);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->fail($process->getErrorOutput().$process->getOutput());
        }
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        if ($expected === null) {
            expect($result)->toBe([
                'skipped' => 'PartsTech HTTP is owned by ARK Shop.',
                'bound' => false,
            ]);

            return;
        }

        expect($result['client'] ?? null)->toBe(realpath($locations[$expected].'/src/Catalog/HostedPartsTechHttpClient.php'))
            ->and($result['credentials'])->toBe('fixture-credentials');
        if ($launcher) {
            expect($result['launcher'])->toBe(realpath($locations[$expected].'/src/Catalog/HostedPartsTechCatalogLauncher.php'));
        } else {
            expect($result['launcher'])->toBe('Command line code');
        }
    } finally {
        File::deleteDirectory($root);
    }
})->with([
    'standalone Core' => ['standalone', null, true],
    'explicit Shop overlay takes priority' => ['explicit shop', 'shop', true],
    'explicit legacy environment' => ['explicit saas', 'saas', true],
    'hosted package' => ['hosted package', 'package', true],
    'hosted explicit overlay' => ['hosted explicit', 'shop', true],
    'invalid explicit overlay falls back' => ['hosted invalid explicit fallback', 'package', true],
    'legacy sibling' => ['legacy', 'legacy', true],
    'hosted legacy fallback' => ['hosted legacy', 'legacy', true],
    'legacy overlay without launcher' => ['legacy without launcher', 'legacy', false],
    'hosted deployment without overlay' => ['hosted missing', null, true],
]);

test('configured PartsTech overlay binds the actual hosted classes', function (): void {
    $root = hostedDragonOverlayRoot('/src/Catalog/HostedPartsTechHttpClient.php');
    if ($root === null) {
        test()->markTestSkipped('PartsTech HTTP is owned by ARK Shop.');
    }

    bindHostedPartsTechHttpClient();

    $client = app(\App\Ark\Operations\Parts\PartsTechHttpClient::class);
    expect($client)->toBeInstanceOf(\Ark\Saas\Catalog\HostedPartsTechHttpClient::class)
        ->and((new ReflectionClass($client))->getFileName())->toBe(realpath($root.'/src/Catalog/HostedPartsTechHttpClient.php'));

    if (is_file($root.'/src/Catalog/HostedPartsTechCatalogLauncher.php')) {
        expect(app(\App\Ark\Operations\Parts\PartsTechCatalogLauncher::class))
            ->toBeInstanceOf(\Ark\Saas\Catalog\HostedPartsTechCatalogLauncher::class);
    }
});
