<?php

namespace App\Console\Commands;

use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\InitializeCanonicalAuthorities;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Tenant-aware (run inside the shop DB / via tenants:run). Default is dry-run.
 * Applies Alternative A redirects/bindings for existing data without moving messages.
 */
class InitializeCanonicalAuthoritiesCommand extends Command
{
    protected $signature = 'communications:initialize-canonical-authorities
                            {--dry-run : Report planned changes without writing (default)}
                            {--apply : Apply redirects, bindings, posture, reads, and call links}
                            {--force-writes : Rehearsal-only: allow --apply when the tenant canonical gate is off}';

    protected $description = 'Initialize canonical conversation authorities for existing tenant data (default dry-run).';

    public function handle(
        InitializeCanonicalAuthorities $initializer,
        ConversationCanonical $canonical,
    ): int {
        if (! Schema::hasTable('conversations')
            || ! Schema::hasColumn('conversations', 'canonical_conversation_id')
            || ! Schema::hasTable('conversation_channel_bindings')) {
            $this->components->warn('Canonical authority schema is not migrated yet.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $dryRun = ! $apply || (bool) $this->option('dry-run');
        $forceWrites = (bool) $this->option('force-writes');

        if ($apply && (bool) $this->option('dry-run')) {
            $this->components->error('Pass either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        if (! $apply) {
            $dryRun = true;
        }

        if ($apply && ! $canonical->writesEnabled() && ! $forceWrites) {
            $this->components->error(
                'Canonical authority writes are gated off for this tenant. Enable ARK_COMMS_CANONICAL_AUTHORITY or pass --force-writes in an isolated rehearsal only.'
            );

            return self::FAILURE;
        }

        if ($forceWrites && $apply) {
            config(['ark-communications.canonical_authority' => true]);
            if (config('ark-communications.canonical_authority_tenants') !== []) {
                $this->components->warn('--force-writes enabled canonical writes for this run only (rehearsal).');
            }
        }

        $this->components->info($dryRun
            ? 'Dry run — no redirects, bindings, posture, or call links will be written.'
            : 'Applying — existing messages stay on endpoint storage rows; authority consolidates on customer hubs.');

        try {
            $report = $initializer->run(dryRun: $dryRun, forceWrites: $forceWrites);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Customers inspected', $report['inspected_customers']],
                ['Already initialized', $report['already_initialized']],
                [$dryRun ? 'Hubs that would be ensured' : 'Hubs ensured', $dryRun ? $report['would_ensure_hubs'] : $report['hubs_ensured']],
                [$dryRun ? 'Siblings that would be adopted' : 'Siblings adopted', $dryRun ? $report['would_adopt_siblings'] : $report['siblings_adopted']],
                [$dryRun ? 'Unmatched bindings that would be created' : 'Unmatched bindings created', $dryRun ? $report['would_bind_unmatched'] : $report['unmatched_bindings']],
                [$dryRun ? 'Call sessions that would be linked' : 'Call sessions linked', $dryRun ? $report['would_link_call_sessions'] : $report['call_sessions_linked']],
                [$dryRun ? 'Status reconciliations that would run' : 'Status reconciled', $dryRun ? $report['would_reconcile_status'] : $report['status_reconciled']],
                [$dryRun ? 'Read cursors that would be merged' : 'Read cursors merged', $dryRun ? $report['would_reconcile_reads'] : $report['reads_reconciled']],
                [$dryRun ? 'Assignments that would be copied' : 'Assignments copied', $dryRun ? $report['would_copy_assignments'] : $report['assignments_copied']],
                [$dryRun ? 'Activity clocks that would be backfilled' : 'Activity clocks backfilled', $dryRun ? $report['would_backfill_activity'] : $report['activity_backfilled']],
                ['Skipped (ambiguous)', $report['skipped_ambiguous']],
                ['Errors', count($report['errors'])],
            ],
        );

        if ($report['skipped_ambiguous_details'] !== []) {
            $this->components->warn('Ambiguous rows skipped — review manually:');
            $this->table(
                ['Kind', 'Reference', 'Detail'],
                collect($report['skipped_ambiguous_details'])->map(fn (array $row): array => [
                    $row['kind'],
                    $row['conversation_id'] ?? $row['id'] ?? '—',
                    $row['message'],
                ])->all(),
            );
        }

        foreach ($report['errors'] as $error) {
            $this->components->error($error['scope'].' '.$error['id'].': '.$error['message']);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}