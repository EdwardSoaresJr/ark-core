<?php

namespace App\Console\Commands;

use App\Ark\Operations\Conversations\BackfillConversationActivityClocks;
use App\Ark\Operations\Conversations\ConversationCanonical;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Tenant-aware (run inside the shop DB / via tenants:run). Default is dry-run.
 * Stamps conversations.last_communication_at from legitimate message/call history only.
 */
class BackfillConversationActivityClocksCommand extends Command
{
    protected $signature = 'communications:backfill-activity-clocks
                            {--dry-run : Report planned stamps without writing (default)}
                            {--apply : Apply monotonic activity clock stamps}
                            {--force-writes : Rehearsal-only: allow --apply when the tenant canonical gate is off}';

    protected $description = 'Backfill conversations.last_communication_at from canonical message/call history (default dry-run).';

    public function handle(
        BackfillConversationActivityClocks $backfill,
        ConversationCanonical $canonical,
    ): int {
        if (! Schema::hasTable('conversations')
            || ! Schema::hasColumn('conversations', 'last_communication_at')) {
            $this->components->warn('Activity clock column is not migrated yet.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $forceWrites = (bool) $this->option('force-writes');

        if ($apply && (bool) $this->option('dry-run')) {
            $this->components->error('Pass either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        $dryRun = ! $apply;

        if ($apply && ! $canonical->writesEnabled() && ! $forceWrites) {
            $this->components->error(
                'Canonical authority writes are gated off for this tenant. Enable ARK_COMMS_CANONICAL_AUTHORITY or pass --force-writes in an isolated rehearsal only.'
            );

            return self::FAILURE;
        }

        if ($forceWrites && $apply) {
            $this->components->warn('--force-writes enabled canonical writes for this run only (rehearsal).');
        }

        $this->components->info($dryRun
            ? 'Dry run — no last_communication_at values will be written.'
            : 'Applying — monotonic stamps only; newer live clocks are preserved.');

        try {
            $report = $backfill->run(dryRun: $dryRun, forceWrites: $forceWrites);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Authorities inspected', $report['inspected']],
                ['Already stamped', $report['already_stamped']],
                [$dryRun ? 'Would stamp' : 'Stamped', $dryRun ? $report['would_stamp'] : $report['stamped']],
                ['Skipped empty (no history)', $report['skipped_empty']],
                ['Skipped newer already present', $report['skipped_newer_present']],
                ['Unchanged (equal stamp)', $report['unchanged']],
                ['Errors', count($report['errors'])],
            ],
        );

        foreach ($report['errors'] as $error) {
            $this->components->error('#'.$error['id'].': '.$error['message']);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
