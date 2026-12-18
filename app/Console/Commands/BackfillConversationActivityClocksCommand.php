<?php

namespace App\Console\Commands;

use App\Ark\Operations\Conversations\BackfillConversationActivityClocks;
use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\SyncConversationTurnAction;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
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
                            {--force-writes : Rehearsal-only: allow --apply when the tenant canonical gate is off}
                            {--link-orphan-calls : Link calls with no conversation to their phone or customer Thread instead of stamping clocks}';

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

        if ((bool) $this->option('link-orphan-calls')) {
            return $this->linkOrphanCalls($dryRun);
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

    private function linkOrphanCalls(bool $dryRun): int
    {
        if (! Schema::hasColumn('call_sessions', 'conversation_id')) {
            $this->components->warn('call_sessions.conversation_id is not migrated yet.');

            return self::FAILURE;
        }

        $this->components->info($dryRun
            ? 'Dry run — no calls will be linked and no Threads created.'
            : 'Applying — links orphan calls without changing Thread posture.');

        $resolver = app(ConversationResolver::class);
        $sync = app(SyncConversationTurnAction::class);
        $report = ['inspected' => 0, 'customer' => 0, 'existing_thread' => 0, 'new_thread_phones' => [], 'skipped' => 0, 'linked' => 0, 'errors' => []];

        CallSession::query()
            ->whereNull('conversation_id')
            ->excludingFeatureCodeDials()
            ->chunkById(200, function ($sessions) use (&$report, $dryRun, $resolver, $sync): void {
                foreach ($sessions as $session) {
                    $report['inspected']++;
                    $phone = PhoneNumber::normalize((string) ($session->direction === CallSessionDirection::Outbound
                        ? ($session->normalized_to ?? $session->to_number)
                        : ($session->normalized_from ?? $session->from_number)));

                    if ($phone === null || strlen($phone) < 10) {
                        $report['skipped']++;

                        continue;
                    }

                    if ($session->customer_id !== null) {
                        $report['customer']++;
                    } elseif ($resolver->findForPhone($phone) !== null) {
                        $report['existing_thread']++;
                    } else {
                        $report['new_thread_phones'][$phone] = true;
                    }

                    if ($dryRun) {
                        continue;
                    }

                    try {
                        if ($sync->linkHistoricalCallSession($session) !== null
                            && $session->fresh()?->conversation_id !== null) {
                            $report['linked']++;
                        }
                    } catch (\Throwable $exception) {
                        $report['errors'][] = ['id' => $session->id, 'message' => $exception->getMessage()];
                    }
                }
            });

        $this->table(
            ['Metric', 'Count'],
            [
                ['Orphan calls inspected', $report['inspected']],
                ['With customer (customer Thread)', $report['customer']],
                ['Phone Thread already exists', $report['existing_thread']],
                [$dryRun ? 'Would create phone Thread' : 'Phone Threads needed', count($report['new_thread_phones'])],
                ['Skipped (no 10-digit number)', $report['skipped']],
                [$dryRun ? 'Would link' : 'Linked', $dryRun ? $report['inspected'] - $report['skipped'] : $report['linked']],
                ['Errors', count($report['errors'])],
            ],
        );

        foreach ($report['errors'] as $error) {
            $this->components->error('#'.$error['id'].': '.$error['message']);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
