<?php

use App\Ark\Operations\Messaging\OutboundSmsTransport;

test('the outbound sms port stays a fail-closed seam and does not grow provider methods', function () {
    $methods = array_map(
        static fn (ReflectionMethod $method): string => $method->getName(),
        (new ReflectionClass(OutboundSmsTransport::class))->getMethods(),
    );

    expect($methods)->toBe(['isConfigured', 'send']);
});

test('public core application code does not call twilio or the legacy platform texting client', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    $packages = array_keys(array_merge($composer['require'] ?? [], $composer['require-dev'] ?? []));

    foreach ($packages as $package) {
        expect(strtolower($package))->not->toMatch('/twilio|squareup|square\/square|partstech/');
    }

    $forbidden = [];
    $exceptions = [];
    $script = (string) file_get_contents(base_path('scripts/assert-no-communications.php'));
    if (preg_match('/const WORKSPACE_EXCEPTION = \[(.*?)\];/s', $script, $match) === 1) {
        preg_match_all("/'([^']+)'\\s*=>/", $match[1], $listed);
        $exceptions = $listed[1];
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app')));
    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $relative = str_replace(base_path().'/', '', $file->getPathname());
        $contents = (string) file_get_contents($file->getPathname());
        foreach (['api.twilio.com', 'PlatformOutboundSmsTransport', 'ArkTextingClient'] as $needle) {
            if (! str_contains($contents, $needle)) {
                continue;
            }
            // Owner-authorized delivery port for the existing managed platform send path.
            if ($needle === 'PlatformOutboundSmsTransport' && in_array($relative, $exceptions, true)) {
                continue;
            }
            $forbidden[] = $relative.' contains '.$needle;
        }
    }

    expect($forbidden)->toBe([]);
});
