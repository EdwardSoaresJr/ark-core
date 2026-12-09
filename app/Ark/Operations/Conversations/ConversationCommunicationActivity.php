<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsRequestMemo;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single activity clock for a canonical Conversation.
 * Only real communication events may advance last_communication_at — never admin stamps or hub ensure.
 * Updates are atomic and monotonic (never move backward under concurrency / out-of-order events).
 */
final class ConversationCommunicationActivity
{
    public const FALLBACK_PROBE_MEMO_KEY = 'activity.needs_historical_fallback';

    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly ConversationTimeline $timeline,
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    public function touch(Conversation $conversation, Carbon|string|null $occurredAt = null): void
    {
        if (! $this->canonical->writesEnabled()) {
            return;
        }

        $authority = $this->canonical->resolve($conversation);
        $at = $occurredAt instanceof Carbon
            ? $occurredAt
            : ($occurredAt !== null ? Carbon::parse($occurredAt) : now());

        DB::table('conversations')
            ->where('id', $authority->id)
            ->where(function ($query) use ($at): void {
                $query->whereNull('last_communication_at')
                    ->orWhere('last_communication_at', '<', $at);
            })
            ->update(['last_communication_at' => $at]);

        $this->memo->forget(self::FALLBACK_PROBE_MEMO_KEY);
    }

    /**
     * When adopting an endpoint onto a hub, preserve the endpoint's historical activity
     * on the canonical clock without inventing newer activity.
     */
    public function preserveFrom(Conversation $authority, Conversation $storage): void
    {
        if (! $this->canonical->writesEnabled()) {
            return;
        }

        $canonical = $this->canonical->resolve($authority);
        $at = $storage->last_communication_at;

        if ($at === null) {
            $at = $this->latestLegitimateAt($storage);
        }

        if ($at === null) {
            return;
        }

        $this->touch($canonical, $at);
    }

    /**
     * Latest legitimate communication timestamp for an authority (messages + calls).
     * Includes redirected storage conversations. Does not invent activity for empty identities.
     */
    public function latestLegitimateAt(Conversation $conversation): ?Carbon
    {
        $authority = $this->canonical->resolve($conversation);
        $storageIds = $this->timeline->canonicalStorageIds($authority);
        if ($storageIds === []) {
            $storageIds = [(int) $authority->id];
        }

        $candidates = [];

        if (SchemaPresence::hasTable('conversation_messages')) {
            $messageAt = DB::table('conversation_messages')
                ->whereIn('conversation_id', $storageIds)
                ->whereNull('deleted_at')
                ->max('occurred_at');
            if ($messageAt !== null) {
                $candidates[] = Carbon::parse((string) $messageAt);
            }
        }

        if (SchemaPresence::hasTable('call_sessions')) {
            $callAt = $this->latestCallAt($authority, $storageIds);
            if ($callAt !== null) {
                $candidates[] = $callAt;
            }
        }

        if ($candidates === []) {
            return null;
        }

        return collect($candidates)->sortByDesc(fn (Carbon $at): int => $at->getTimestampMs())->first();
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function latestCallAt(Conversation $authority, array $storageIds): ?Carbon
    {
        $candidates = [];

        if (SchemaPresence::hasColumn('call_sessions', 'conversation_id')) {
            $byConversation = CallSession::query()
                ->whereIn('conversation_id', $storageIds)
                ->max('started_at');
            if ($byConversation !== null) {
                $candidates[] = Carbon::parse((string) $byConversation);
            }
        }

        if ($authority->contact_surface === ConversationContactSurface::Customer
            && $authority->customer_id !== null) {
            $byCustomer = CallSession::query()
                ->where('customer_id', $authority->customer_id)
                ->max('started_at');
            if ($byCustomer !== null) {
                $candidates[] = Carbon::parse((string) $byCustomer);
            }
        }

        if ($authority->contact_surface === ConversationContactSurface::Phone) {
            $phone = trim((string) $authority->contact_address);
            if ($phone !== '' && ! str_contains($phone, '#hist:')) {
                $byPhone = CallSession::query()
                    ->where(function ($query) use ($phone): void {
                        $query->where('normalized_from', $phone)
                            ->orWhere('normalized_to', $phone);
                    })
                    ->when(
                        SchemaPresence::hasColumn('call_sessions', 'conversation_id'),
                        function ($query) use ($storageIds): void {
                            // Prefer bound legs; still count unmatched legacy legs for this phone.
                            $query->where(function ($scope) use ($storageIds): void {
                                $scope->whereIn('conversation_id', $storageIds)
                                    ->orWhereNull('conversation_id');
                            });
                        },
                    )
                    ->max('started_at');
                if ($byPhone !== null) {
                    $candidates[] = Carbon::parse((string) $byPhone);
                }
            }
        }

        if ($candidates === []) {
            return null;
        }

        return collect($candidates)->sortByDesc(fn (Carbon $at): int => $at->getTimestampMs())->first();
    }

    /**
     * True when any authority still has null clock despite legitimate history — list ORDER BY
     * must keep historical aggregate fallbacks until backfill completes.
     */
    public function needsHistoricalActivityFallback(): bool
    {
        if (! SchemaPresence::hasColumn('conversations', 'last_communication_at')) {
            return true;
        }

        return (bool) $this->memo->remember(self::FALLBACK_PROBE_MEMO_KEY, function (): bool {
            $query = Conversation::query()
                ->authorities()
                ->whereNull('last_communication_at');

            $query->where(function ($history): void {
                if (SchemaPresence::hasTable('conversation_messages')) {
                    $history->orWhereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('conversation_messages')
                            ->whereColumn('conversation_messages.conversation_id', 'conversations.id')
                            ->whereNull('conversation_messages.deleted_at');
                    })->orWhereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('conversation_messages')
                            ->join('conversations as storage', 'storage.id', '=', 'conversation_messages.conversation_id')
                            ->whereColumn('storage.canonical_conversation_id', 'conversations.id')
                            ->whereNull('conversation_messages.deleted_at');
                    });
                }

                if (SchemaPresence::hasTable('call_sessions')) {
                    if (SchemaPresence::hasColumn('call_sessions', 'conversation_id')) {
                        $history->orWhereExists(function ($exists): void {
                            $exists->selectRaw('1')
                                ->from('call_sessions')
                                ->whereColumn('call_sessions.conversation_id', 'conversations.id');
                        });
                    }
                    $history->orWhereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('call_sessions')
                            ->whereNotNull('call_sessions.customer_id')
                            ->whereColumn('call_sessions.customer_id', 'conversations.customer_id');
                    });
                }
            });

            return $query->limit(1)->exists();
        });
    }
}
