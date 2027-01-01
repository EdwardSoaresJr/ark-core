<?php

namespace App\Ark\Operations\Documents;

/**
 * One PDF at a time on this host. Waiters give up after a short limit so a
 * slow Chromium render cannot occupy every PHP worker.
 */
final class PdfGenerationGate
{
    private static int $depth = 0;

    /** @var resource|null */
    private static $handle = null;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        self::acquire();

        try {
            return $callback();
        } finally {
            self::release();
        }
    }

    public static function timeoutSeconds(): int
    {
        $timeout = (int) config('services.pdf.timeout_seconds', 20);

        return $timeout > 0 ? $timeout : 20;
    }

    private static function acquire(): void
    {
        if (self::$depth > 0) {
            self::$depth++;

            return;
        }

        $directory = storage_path('framework');
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $path = $directory.DIRECTORY_SEPARATOR.'pdf-generation.lock';
        $handle = fopen($path, 'c');
        if ($handle === false) {
            throw new PdfGenerationBusy;
        }

        $waitMs = (int) config('services.pdf.wait_ms', 3000);
        if ($waitMs < 0) {
            $waitMs = 0;
        }

        $deadline = microtime(true) + ($waitMs / 1000);

        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($handle);

                throw new PdfGenerationBusy;
            }

            usleep(50_000);
        }

        self::$handle = $handle;
        self::$depth = 1;
    }

    private static function release(): void
    {
        if (self::$depth === 0) {
            return;
        }

        self::$depth--;

        if (self::$depth > 0 || self::$handle === null) {
            return;
        }

        flock(self::$handle, LOCK_UN);
        fclose(self::$handle);
        self::$handle = null;
    }
}
