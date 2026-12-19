<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsRequestMemo;
use App\Ark\Operations\Customers\Customer;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Durable communication work on Core Conversation.
 * Platform owns messages. This owns whose turn it is.
 */
final class ConversationWork
{
    public function __construct(
        private readonly ConversationResolver $resolver,
        private readonly ConversationLinker $linker,
        private readonly ConversationPosture $posture,
        private readonly ConversationCanonical $canonical,
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    public function ensureForPhone(string $phone, ?Customer $customer = null): Conversation
    {
        $conversation = $this->resolver->forPhone($phone);

        if ($customer instanceof Customer) {
            $this->linker->link($conversation, $customer);
        }

        return $conversation;
    }

    /** Status / assignment / unread posture always mutate the canonical authority. */
    private function authority(Conversation $conversation): Conversation
    {
        return $this->canonical->resolve($conversation);
    }

    public function markNeedsAttention(Conversation $conversation): Conversation
    {
        return $this->posture->recordInbound($this->authority($conversation));
    }

    public function recordOutboundOwner(Conversation $conversation, User $actor): Conversation
    {
        return $this->posture->recordOutbound($this->authority($conversation), $actor);
    }

    public function followUp(Conversation $conversation, ?User $actor = null, ?Carbon $dueAt = null): Conversation
    {
        return $this->posture->waitOnCustomer($this->authority($conversation), $actor, $dueAt);
    }

    public function resolve(Conversation $conversation, User $actor): Conversation
    {
        return $this->posture->resolve($this->authority($conversation), $actor);
    }

    public function assign(Conversation $conversation, ?User $owner, ?User $actor = null): Conversation
    {
        return $this->posture->assign($this->authority($conversation), $owner, $actor);
    }

    public function assertCurrent(Conversation $conversation, ?string $expectedPostureChangedAt): void
    {
        $current = $conversation->posture_changed_at;

        if ($current === null) {
            return;
        }

        if (! filled($expectedPostureChangedAt)) {
            throw new StaleConversationWorkException;
        }

        $expected = Carbon::parse($expectedPostureChangedAt);

        if ($current->utc()->timestamp !== $expected->utc()->timestamp) {
            throw new StaleConversationWorkException;
        }
    }

    public function archive(Conversation $conversation, User $actor): Conversation
    {
        return $this->posture->archive($this->authority($conversation), $actor);
    }

    public function restoreFromArchive(Conversation $conversation, User $actor): Conversation
    {
        return $this->posture->restoreFromArchive($this->authority($conversation), $actor);
    }

    public function markSpam(Conversation $conversation, User $actor): Conversation
    {
        return $this->posture->markSpam($this->authority($conversation), $actor);
    }

    public function restoreFromSpam(Conversation $conversation, User $actor): Conversation
    {
        return $this->posture->restoreFromSpam($this->authority($conversation), $actor);
    }

    public function lane(Conversation $conversation): string
    {
        if ($conversation->status === ConversationStatus::Archived) {
            return 'archived';
        }

        if ($conversation->status === ConversationStatus::Spam) {
            return 'spam';
        }

        if ($conversation->status === ConversationStatus::Resolved) {
            return 'resolved';
        }

        if ($conversation->waiting_on === ConversationWaitingOn::Customer) {
            $dueAt = $conversation->follow_up_due_at;
            if ($dueAt instanceof DateTimeInterface && Carbon::parse($dueAt)->lte(now())) {
                return 'needs';
            }

            return 'waiting';
        }

        return 'needs';
    }

    /**
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    public function applyLane(Builder $query, string $lane): Builder
    {
        $open = ConversationStatus::Open->value;
        $customer = ConversationWaitingOn::Customer->value;
        $now = now();

        // Redirected endpoint rows are historical storage — never independent Inbox authorities.
        $query->authorities();

        $query = match ($lane) {
            // All history: open, resolved, and archived. Spam stays in its own folder.
            'all' => $query->whereIn('status', [
                ConversationStatus::Open->value,
                ConversationStatus::Resolved->value,
                ConversationStatus::Archived->value,
            ]),
            'archived' => $query->where('status', ConversationStatus::Archived->value),
            'spam' => $query->where('status', ConversationStatus::Spam->value),
            'resolved' => $query->where('status', ConversationStatus::Resolved->value),
            'waiting' => $query
                ->where('status', $open)
                ->where('waiting_on', $customer)
                ->where(function (Builder $due) use ($now): void {
                    $due->whereNull('follow_up_due_at')
                        ->orWhere('follow_up_due_at', '>', $now);
                }),
            // Needs Attention: open shop-turn, or overdue customer follow-up.
            // Authoritative Inbox lane definition (Advisor badge shop-turn aligns to this).
            default => $query
                ->where('status', $open)
                ->where(function (Builder $needs) use ($customer, $now): void {
                    $needs->where('waiting_on', '!=', $customer)
                        ->orWhereNull('waiting_on')
                        ->orWhere(function (Builder $overdue) use ($customer, $now): void {
                            $overdue->where('waiting_on', $customer)
                                ->whereNotNull('follow_up_due_at')
                                ->where('follow_up_due_at', '<=', $now);
                        });
                }),
        };

        // Customer hubs are identity/routing structures. Without messages they must not
        // occupy All / Needs / Waiting / Resolved as if they were communications.
        // Compose can still open them via selection synthesize / out_of_filter.
        if ($lane !== 'spam') {
            $this->excludeIdentityOnlyCustomerHubs($query);
        }

        return $query;
    }

    /**
     * Keep hubs that already carry real communication (messages or calls) or an
     * explicit staff follow-up. Pure identity hubs stay out of discoverable lanes.
     *
     * @param  Builder<Conversation>  $query
     */
    private function excludeIdentityOnlyCustomerHubs(Builder $query): void
    {
        $customerSurface = ConversationContactSurface::Customer->value;
        $hasCalls = \App\Ark\Runtime\Database\SchemaPresence::hasTable('call_sessions');
        $hasActivityClock = \App\Ark\Runtime\Database\SchemaPresence::hasColumn('conversations', 'last_communication_at');


        $query->where(function (Builder $visible) use ($customerSurface, $hasCalls, $hasActivityClock): void {
            $visible->where('contact_surface', '!=', $customerSurface)
                ->orWhereHas('messages')
                ->orWhereNotNull('follow_up_due_at')
                // Stage 1 redirects leave messages on endpoints; activity clock / redirected
                // storage mark the hub as a real communication authority.
                // Channel bindings alone are routing identity (forCustomer always binds phone/email)
                // and must not promote empty hubs into discoverable Inbox lanes.
                ->orWhere(function (Builder $redirected) use ($customerSurface): void {
                    $redirected->where('contact_surface', $customerSurface)
                        ->whereExists(function ($exists): void {
                            $exists->selectRaw('1')
                                ->from('conversation_messages')
                                ->join('conversations as storage', 'storage.id', '=', 'conversation_messages.conversation_id')
                                ->whereColumn('storage.canonical_conversation_id', 'conversations.id');
                        });
                });

            if ($hasActivityClock) {
                $visible->orWhere(function (Builder $hub) use ($customerSurface): void {
                    $hub->where('contact_surface', $customerSurface)
                        ->whereNotNull('last_communication_at');
                });
            }


            if ($hasCalls) {
                $visible->orWhere(function (Builder $hub) use ($customerSurface): void {
                    $hub->where('contact_surface', $customerSurface)
                        ->where(function (Builder $calls): void {
                            // Prefer Stage 1 authoritative FK; fall back to customer/phone match.
                            $calls->whereExists(function ($exists): void {
                                $exists->selectRaw('1')
                                    ->from('call_sessions')
                                    ->whereColumn('call_sessions.conversation_id', 'conversations.id');
                            })->orWhereExists(function ($exists): void {
                                $exists->selectRaw('1')
                                    ->from('call_sessions')
                                    ->whereNotNull('call_sessions.customer_id')
                                    ->whereColumn('call_sessions.customer_id', 'conversations.customer_id');
                            })->when(
                                ($phoneMatchedCustomerIds = $this->customerIdsMatchedByUnownedCallPhone()) !== [],
                                fn (Builder $calls) => $calls->orWhereIn('conversations.customer_id', $phoneMatchedCustomerIds),
                            );
                        });
                });
            }
        });
    }

    /**
     * Customer ids whose phone matches an unowned call leg.
     *
     * Bound as an integer IN list (not a correlated EXISTS or nested subquery in the lane
     * predicate). Correlated phone matching cost ~1.6s per lane scan on LugsNPlugs (~2k calls);
     * this join+pluck is a few milliseconds and keeps lane WHERE clauses sargable.
     *
     * @return list<int>
     */
    private function customerIdsMatchedByUnownedCallPhone(): array
    {
        if (! \App\Ark\Runtime\Database\SchemaPresence::hasTable('call_sessions')
            || ! \App\Ark\Runtime\Database\SchemaPresence::hasTable('customers')) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = $this->memo->remember('work.unowned_call_phone_customer_ids', function (): array {
            // EXISTS + LIMIT 1 per customer beats JOIN+UNION over the full unowned call history.
            return DB::table('customers')
                ->select('customers.id')
                ->whereNotNull('customers.phone')
                ->where('customers.phone', '!=', '')
                ->where(function ($query): void {
                    $query->whereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('call_sessions')
                            ->whereColumn('call_sessions.normalized_from', 'customers.phone')
                            ->whereNull('call_sessions.customer_id')
                            ->limit(1);
                    })->orWhereExists(function ($exists): void {
                        $exists->selectRaw('1')
                            ->from('call_sessions')
                            ->whereColumn('call_sessions.normalized_to', 'customers.phone')
                            ->whereNull('call_sessions.customer_id')
                            ->limit(1);
                    });
                })
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
        });

        return $ids;
    }

    /**
     * @return array{all: int, needs: int, waiting: int, resolved: int, archived: int, spam: int}
     */
    public function counts(): array
    {
        // One discoverable-authority scan for needs/waiting/resolved (shared identity filter),
        // plus cheap status counts for archive/spam folders.
        $open = ConversationStatus::Open->value;
        $customer = ConversationWaitingOn::Customer->value;
        $now = now();

        $discoverable = Conversation::query();
        $this->applyLane($discoverable, 'all');
        $row = $discoverable
            ->toBase()
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND (waiting_on != ? OR waiting_on IS NULL OR (waiting_on = ? AND follow_up_due_at IS NOT NULL AND follow_up_due_at <= ?)) THEN 1 ELSE 0 END) as needs_count',
                [$open, $customer, $customer, $now],
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND waiting_on = ? AND (follow_up_due_at IS NULL OR follow_up_due_at > ?) THEN 1 ELSE 0 END) as waiting_count',
                [$open, $customer, $now],
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as resolved_count',
                [ConversationStatus::Resolved->value],
            )
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as archived_in_all_count',
                [ConversationStatus::Archived->value],
            )
            ->first();

        $needs = (int) ($row->needs_count ?? 0);
        $waiting = (int) ($row->waiting_count ?? 0);
        $resolved = (int) ($row->resolved_count ?? 0);
        $archivedInAll = (int) ($row->archived_in_all_count ?? 0);
        $archived = $this->applyLane(Conversation::query(), 'archived')->count();
        $spam = $this->applyLane(Conversation::query(), 'spam')->count();

        return [
            'needs' => $needs,
            'waiting' => $waiting,
            'resolved' => $resolved,
            'archived' => $archived,
            'spam' => $spam,
            'all' => $needs + $waiting + $resolved + $archivedInAll,
        ];
    }

    public function laneLabel(Conversation $conversation): string
    {
        return match ($this->lane($conversation)) {
            'waiting' => 'Waiting',
            'resolved' => 'Resolved',
            'archived' => 'Archived',
            'spam' => 'Spam',
            default => 'Needs attention',
        };
    }

    public function isFollowUpOverdue(Conversation $conversation): bool
    {
        if ($conversation->waiting_on !== ConversationWaitingOn::Customer) {
            return false;
        }

        $dueAt = $conversation->follow_up_due_at;

        return $dueAt instanceof DateTimeInterface && Carbon::parse($dueAt)->lte(now());
    }

    public function badgeLabel(Conversation $conversation): string
    {
        if ($this->lane($conversation) !== 'waiting') {
            return $this->laneLabel($conversation);
        }

        $dueAt = $conversation->follow_up_due_at;
        if ($dueAt instanceof DateTimeInterface) {
            $due = Carbon::parse($dueAt);
            if ($due->isToday() || $due->isFuture()) {
                return 'Follow-up today';
            }
        }

        return 'Waiting';
    }

    public function wait(Conversation $conversation, ?User $actor = null): Conversation
    {
        return $this->followUp($conversation, $actor, null);
    }
}
