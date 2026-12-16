<?php

namespace App\Console\Commands;

use App\Ark\Runtime\Authorization\AdditiveAuthorizationSynchronizer;
use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use Illuminate\Console\Command;

class SyncAuthorizationAdditiveCommand extends Command
{
    protected $signature = 'ark:authorization-sync-additive
                            {--dry-run : Report creates and grants without writing}';

    protected $description = 'Create missing Ark capabilities and add only missing default role grants (never revokes; never auto-grants purge review/execute).';

    public function handle(AdditiveAuthorizationSynchronizer $synchronizer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $synchronizer->sync($dryRun);

        if (! $dryRun) {
            app(CannedJobsAuthorizationBackfill::class)->run();
        }

        $this->line('authorization_sync='.($dryRun ? 'dry_run' : 'applied'));
        $this->line('permissions_created='.count($summary['permissions_created']));
        $this->line('grants_added='.count($summary['grants_added']));
        $this->line('grants_skipped_deny='.count($summary['grants_skipped_deny']));
        $this->line('grants_skipped_elevated='.count($summary['grants_skipped_elevated']));

        if ($summary['permissions_created'] !== []) {
            $this->line('created: '.implode(', ', $summary['permissions_created']));
        }
        if ($summary['grants_added'] !== []) {
            $this->line('granted: '.implode(', ', $summary['grants_added']));
        }
        if ($summary['grants_skipped_deny'] !== []) {
            $this->line('deny_honored: '.implode(', ', $summary['grants_skipped_deny']));
        }

        return self::SUCCESS;
    }
}
