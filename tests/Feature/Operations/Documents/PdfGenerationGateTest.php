<?php

use App\Ark\Operations\Documents\PdfGenerationBusy;
use App\Ark\Operations\Documents\PdfGenerationGate;

test('pdf generation waits only a short time when another render holds the lock', function () {
    $lock = storage_path('framework/pdf-generation.lock');
    if (! is_dir(dirname($lock))) {
        mkdir(dirname($lock), 0775, true);
    }

    $script = tempnam(sys_get_temp_dir(), 'ark-pdf-lock-');
    file_put_contents($script, <<<'PHP'
<?php
$handle = fopen($argv[1], 'c');
if ($handle === false || ! flock($handle, LOCK_EX)) {
    fwrite(STDERR, "lock failed\n");
    exit(2);
}
fwrite(STDOUT, "held\n");
fflush(STDOUT);
sleep(8);
PHP);

    $process = proc_open(
        [PHP_BINARY, $script, $lock],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    expect($process)->not->toBeFalse();

    $held = false;
    $deadline = microtime(true) + 3;
    while (microtime(true) < $deadline) {
        $line = fgets($pipes[1]);
        if (is_string($line) && str_contains($line, 'held')) {
            $held = true;
            break;
        }
    }

    expect($held)->toBeTrue();

    config(['services.pdf.wait_ms' => 400]);
    $started = microtime(true);

    try {
        expect(fn () => PdfGenerationGate::run(fn (): string => 'rendered'))
            ->toThrow(PdfGenerationBusy::class);
        expect(microtime(true) - $started)->toBeLessThan(2.0);
    } finally {
        proc_terminate($process);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        @unlink($script);
    }
});

test('pdf generation lock is reentrant for one request', function () {
    $result = PdfGenerationGate::run(function (): string {
        return PdfGenerationGate::run(fn (): string => 'nested');
    });

    expect($result)->toBe('nested');
});
