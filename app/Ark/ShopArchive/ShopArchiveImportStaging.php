<?php

namespace App\Ark\ShopArchive;

use Illuminate\Support\Facades\File;

final class ShopArchiveImportStaging
{
    public const STATE_STAGED = 'staged';

    public const STATE_VALIDATED = 'validated';

    public const STATE_ROWS_APPLIED = 'rows_applied';

    public const STATE_FILES_RESTORED = 'files_restored';

    public const STATE_RECONCILED = 'reconciled';

    public const STATE_COMMITTED = 'committed';

    public const STATE_FAILED = 'failed';

    public static function basePath(): string
    {
        $path = storage_path('framework/shop-archive-import');
        if (! is_dir($path)) {
            mkdir($path, 0700, true);
        }

        return $path;
    }

    public static function retainedArchivePath(): string
    {
        return self::basePath().'/retained-archive';
    }

    public static function stateFile(): string
    {
        return self::basePath().'/import-state.json';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function writeState(string $stage, array $payload = []): void
    {
        $data = array_merge([
            'stage' => $stage,
            'updated_at' => now()->toIso8601String(),
        ], $payload);
        file_put_contents(
            self::stateFile(),
            json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            LOCK_EX,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function readState(): ?array
    {
        if (! is_file(self::stateFile())) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents(self::stateFile()), true);

        return is_array($decoded) ? $decoded : null;
    }

    public static function retainArchive(string $sourcePath): string
    {
        $dest = self::retainedArchivePath();
        if (! is_dir($dest)) {
            mkdir($dest, 0700, true);
        }
        $basename = is_file($sourcePath) ? basename($sourcePath) : 'archive-'.uniqid('', true);
        $target = $dest.'/'.$basename;
        if (is_dir($sourcePath)) {
            File::copyDirectory($sourcePath, $target);
        } else {
            copy($sourcePath, $target);
        }

        return $target;
    }

    public static function cleanupDisposableExtract(string $extractRoot): void
    {
        if (is_dir($extractRoot)) {
            File::deleteDirectory($extractRoot);
        }
    }

    public static function markFailed(string $reason): void
    {
        self::writeState(self::STATE_FAILED, ['failure' => $reason]);
    }
}