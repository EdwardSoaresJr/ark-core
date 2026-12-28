<?php

use Symfony\Component\Process\Process;

/**
 * Run a standalone Core test in a fresh process when this process has the Shop overlay.
 * Returns true when the isolated run completed and the caller should return.
 */
function runStandaloneCoreTestIfOverlaid(object $test, string $file, string $name): bool
{
    require_once __DIR__.'/HostedDragon.php';

    $overlaid = hostedDragonOverlayRoot() !== null
        || class_exists('Ark\\Saas\\SaasServiceProvider', false);
    if (! $overlaid) {
        return false;
    }

    if (getenv('ARK_STANDALONE_CORE_TEST') === '1') {
        $test->fail('The standalone Core test process still loaded a Shop overlay.');
    }

    $core = dirname(__DIR__, 2);
    $report = tempnam(sys_get_temp_dir(), 'ark-standalone-');
    try {
        $process = new Process([
            PHP_BINARY,
            '-d',
            'memory_limit=2048M',
            $core.'/bin/pest',
            '--no-coverage',
            '--colors=never',
            $file,
            '--filter',
            $name,
            '--log-junit',
            $report,
        ], $core, [
            'ARK_SHOP_OVERLAY' => false,
            'ARK_SAAS_ROOT' => false,
            'ARK_STANDALONE_CORE_TEST' => '1',
        ]);
        $process->setTimeout(180);
        $process->run();

        if (! $process->isSuccessful()) {
            $test->fail($process->getOutput().$process->getErrorOutput());
        }

        $xml = @simplexml_load_file($report);
        $cases = $xml === false ? [] : $xml->xpath('//testcase');
        if (count($cases) !== 1) {
            $test->fail('Expected one standalone Core test result.'.$process->getOutput().$process->getErrorOutput());
        }
        $case = $cases[0];
        if (isset($case->failure) || isset($case->error) || isset($case->skipped) || (int) $case['assertions'] === 0) {
            $test->fail('The standalone Core test did not pass.'.$process->getOutput().$process->getErrorOutput());
        }
        expect((int) $case['assertions'])->toBeGreaterThan(0);
    } finally {
        @unlink($report);
    }

    return true;
}
