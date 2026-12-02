<?php

namespace App\Console\Commands;

use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchiveImportService;
use App\Ark\ShopArchive\ShopArchiveImportStaging;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ShopArchiveImportCommand extends Command
{
    protected $signature = 'ark:shop-archive-import
        {path : Path to a portable shop archive directory or .zip file}
        {--preview : Validate and print a preview report without import}
        {--apply : Import rows, restore attachments, and reconcile financials}
        {--force : Required with --apply}
        {--tenant= : Expected source tenant id when running in a hosted context}
        {--legacy-host-source-app-key= : Legacy full-host restore only — not customer portable import}';

    protected $description = 'Validate and import a Portable Shop Archive v1 into a clean standalone install.';

    public function handle(ShopArchiveImportService $service): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path) && ! is_dir($path)) {
            $this->error('Archive path not found: '.$path);

            return self::FAILURE;
        }

        $cleanup = null;

        try {
            if ($this->option('apply')) {
                if (! $this->option('force')) {
                    $this->error('Live apply requires --force.');

                    return self::FAILURE;
                }
                if ($this->option('preview')) {
                    $this->warn('--preview is ignored when --apply is set.');
                }

                $retained = ShopArchiveImportStaging::retainArchive($path);
                $result = $service->applyFromPath(
                    $path,
                    $this->option('tenant') !== null ? (string) $this->option('tenant') : null,
                    $this->option('legacy-host-source-app-key') !== null ? (string) $this->option('legacy-host-source-app-key') : null,
                );
                $cleanup = $result['cleanup'];
                $report = $result['report'];
                $report['retained_archive'] = $retained;
            } else {
                $result = $service->previewFromPath(
                    $path,
                    $this->option('tenant') !== null ? (string) $this->option('tenant') : null,
                );
                $cleanup = $result['cleanup'];
                $report = $result['report'];
            }

            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (ShopArchiveException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            if (is_string($cleanup) && is_dir($cleanup)) {
                ShopArchiveImportStaging::cleanupDisposableExtract($cleanup);
            }
        }
    }
}