<?php

namespace App\Console\Commands;

use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchiveReader;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ShopArchiveImportCommand extends Command
{
    protected $signature = 'ark:shop-archive-import
        {path : Path to a portable shop archive directory or .zip file}
        {--preview : Validate and print a preview report without import}
        {--apply : Run apply guards (still does not write business rows in Phase 4 foundation)}
        {--force : Required with --apply}
        {--tenant= : Expected source tenant id when running in a hosted context}
        {--allow-nonempty : Refuse by default; skips clean-destination probe tables}';

    protected $description = 'Validate and (eventually) import a Portable Shop Archive v1 into a clean standalone install.';

    public function handle(ShopArchiveStagedImporter $importer, ShopArchiveReader $reader): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) && ! is_dir($path)) {
            $this->error('Archive path not found: '.$path);

            return self::FAILURE;
        }

        $archiveRoot = $path;
        $cleanup = null;
        if (is_file($path) && str_ends_with(strtolower($path), '.zip')) {
            $cleanup = storage_path('framework/shop-archive-import/'.uniqid('psa-', true));
            $archiveRoot = $reader->extractZipTo($path, $cleanup);
        }

        try {
            if ($this->option('apply')) {
                if (! $this->option('force')) {
                    $this->error('Live apply requires --force.');

                    return self::FAILURE;
                }
                if ($this->option('preview')) {
                    $this->warn('--preview is ignored when --apply is set.');
                }

                $report = $importer->apply(
                    $archiveRoot,
                    (bool) $this->option('allow-nonempty'),
                    $this->option('tenant') !== null ? (string) $this->option('tenant') : null,
                );
            } else {
                $report = $importer->preview(
                    $archiveRoot,
                    $this->option('tenant') !== null ? (string) $this->option('tenant') : null,
                );
            }

            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (ShopArchiveException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            if (is_string($cleanup) && is_dir($cleanup)) {
                File::deleteDirectory($cleanup);
            }
        }
    }
}