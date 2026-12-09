<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsRequestMemo;
use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic tenant-scoped backfill of conversations.last_communication_at.
 * Uses {@see ConversationCommunicationActivity::latestLegitimateAt} — no second activity system.
 */
final class BackfillConversationActivityClocks
{
    public function __construct(
        private readonly ConversationCommunicationActivity $activity,
        private readonly ConversationCanonical $canonical,
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    /**
     * @return array{
     *     inspected: int,
     *     already_stamped: int,
     *     would_stamp: int,
     *     stamped: int,
     *     skipped_empty: int,
     *     skipped_newer_present: int,
     *     unchanged: int,
     *     errors: list<array{id: int, message: string}>,
     * }
     */
    public function run(bool $dryRun = true, bool $forceWrites = false): array
    {
        $report = [
            'inspected' => 0,
            'already_stamped' => 0,
            'would_stamp' => 0,
            'stamped' => 0,
            'skipped_empty' => 0,
            'skipped_newer_present' => 0,
            'unchanged' => 0,
            'errors' => [],
        ];

        if (! SchemaPresence::hasTable('conversations')
            || ! SchemaPresence::hasColumn('conversations', 'last_communication_at')) {
            return $report;
        }

        if (! $dryRun && ! $this->canonical->writesEnabled() && ! $forceWrites) {
            throw new \RuntimeException(
                'Canonical authority writes are gated off for this tenant. Enable the gate or pass --force-writes in an isolated rehearsal only.'
            );
        }

        if ($forceWrites && ! $dryRun) {
            config(['ark-communications.canonical_authority' => true]);
        }

        Conversation::query()
            ->authorities()
            ->orderBy('id')
            ->chunkById(100, function (Collection $chunk) use ($dryRun, &$report): void {
                foreach ($chunk as $conversation) {
                    if (! $conversation instanceof Conversation) {
                        continue;
                    }

                    $report['inspected']++;

                    try {
                        $this->processAuthority($conversation, $dryRun, $report);
                    } catch (\Throwable $exception) {
                        $report['errors'][] = [
                            'id' => (int) $conversation->id,
                            'message' => $exception->getMessage(),
                        ];
                    }
                }
            });

        $this->memo->forget(ConversationCommunicationActivity::FALLBACK_PROBE_MEMO_KEY);

        return $report;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function processAuthority(Conversation $conversation, bool $dryRun, array &$report): void
    {
        $calculated = $this->activity->latestLegitimateAt($conversation);
        $current = $conversation->last_communication_at;

        if ($calculated === null) {
            $report['skipped_empty']++;

            return;
        }

        if ($current instanceof Carbon) {
            $report['already_stamped']++;

            // Never overwrite a newer concurrent/live stamp with an older calculated value.
            if ($current->greaterThanOrEqualTo($calculated)) {
                $report[$current->equalTo($calculated) ? 'unchanged' : 'skipped_newer_present']++;

                return;
            }
        }

        if ($dryRun) {
            $report['would_stamp']++;

            return;
        }

        // Monotonic conditional update — concurrent inbound with a newer occurred_at wins.
        $updated = DB::table('conversations')
            ->where('id', $conversation->id)
            ->where(function ($query) use ($calculated): void {
                $query->whereNull('last_communication_at')
                    ->orWhere('last_communication_at', '<', $calculated);
            })
            ->update(['last_communication_at' => $calculated]);

        if ($updated > 0) {
            $report['stamped']++;
        } else {
            // Lost the race to a concurrent newer write, or already equal after re-read.
            $report['skipped_newer_present']++;
        }
    }
}
