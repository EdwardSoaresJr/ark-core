<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ark\Operations\Directory\Acceptance\Seed337WorkspaceAcceptance;
use Illuminate\Console\Command;

/**
 * Staging/demo owner-acceptance dataset for Core #337. Idempotent. Does not send SMS/email.
 */
final class Seed337WorkspaceAcceptanceCommand extends Command
{
    protected $signature = 'ark:acceptance:seed-337-workspace
        {--show-urls : Print relative URLs for each scenario}';

    protected $description = 'Seed idempotent Core #337 acceptance scenarios (warranty, deferred, notes, fleet, directory). Synthetic only; no external delivery.';

    public function handle(Seed337WorkspaceAcceptance $seed): int
    {
        $result = $seed->handle($this->laravel['auth']->user());

        $this->info('Core #337 acceptance scenarios ready.');

        foreach ($result['scenarios'] as $key => $scenario) {
            $this->newLine();
            $this->line("<fg=cyan>{$key}</> {$scenario['label']}");
            if ($this->option('show-urls') || true) {
                foreach ($scenario['urls'] as $url) {
                    $this->line("  URL: {$url}");
                }
            }
            foreach ($scenario['actions'] as $action) {
                $this->line("  • {$action}");
            }
        }

        return self::SUCCESS;
    }
}
