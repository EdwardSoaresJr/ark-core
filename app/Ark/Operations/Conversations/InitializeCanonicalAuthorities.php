<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Idempotent Alternative A backfill for existing tenant data: customer hubs adopt stamped and
 * unambiguous endpoint authorities, reconcile posture/reads/assignment/activity, bind unmatched
 * endpoints, and link orphan call sessions. Messages are never moved.
 */
final class InitializeCanonicalAuthorities
{
    private const ENDPOINT_SURFACES = [
        ConversationContactSurface::Phone,
        ConversationContactSurface::Email,
        ConversationContactSurface::Messenger,
    ];

    private const UNMATCHED_SURFACES = [
        ConversationContactSurface::Phone,
        ConversationContactSurface::Email,
    ];

    public function __construct(
        private readonly ConversationResolver $resolver,
        private readonly ConversationAdoption $adoption,
        private readonly ConversationCanonical $canonical,
        private readonly ConversationChannelBindings $bindings,
        private readonly ConversationCommunicationActivity $activity,
        private readonly UnambiguousCustomerLookup $customers,
        private readonly ConversationContactKey $keys,
    ) {}

    /**
     * @return array{
     *     inspected_customers: int,
     *     already_initialized: int,
     *     hubs_ensured: int,
     *     would_ensure_hubs: int,
     *     siblings_adopted: int,
     *     would_adopt_siblings: int,
     *     unmatched_bindings: int,
     *     would_bind_unmatched: int,
     *     call_sessions_linked: int,
     *     would_link_call_sessions: int,
     *     status_reconciled: int,
     *     would_reconcile_status: int,
     *     reads_reconciled: int,
     *     would_reconcile_reads: int,
     *     assignments_copied: int,
     *     would_copy_assignments: int,
     *     activity_backfilled: int,
     *     would_backfill_activity: int,
     *     skipped_ambiguous: int,
     *     skipped_ambiguous_details: list<array{kind: string, conversation_id?: int, address?: string, message: string}>,
     *     errors: list<array{scope: string, id: int|string, message: string}>
     * }
     */
    public function run(bool $dryRun = true, bool $forceWrites = false): array
    {
        if (! $dryRun && ! $this->canonical->writesEnabled() && ! $forceWrites) {
            throw new RuntimeException(
                'Canonical authority writes are gated off. Enable ARK_COMMS_CANONICAL_AUTHORITY for this tenant or pass --force-writes in rehearsal only.'
            );
        }

        $report = $this->emptyReport();

        Customer::query()
            ->orderBy('id')
            ->chunkById(100, function (Collection $chunk) use (&$report, $dryRun): void {
                foreach ($chunk as $customer) {
                    $report['inspected_customers']++;

                    try {
                        $this->initializeCustomer($customer, $dryRun, $report);
                    } catch (Throwable $exception) {
                        $report['errors'][] = [
                            'scope' => 'customer',
                            'id' => (int) $customer->id,
                            'message' => $exception->getMessage(),
                        ];
                    }
                }
            });

        $this->initializeUnmatchedEndpoints($dryRun, $report);
        $this->linkOrphanCallSessions($dryRun, $report);

        return $report;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function initializeCustomer(Customer $customer, bool $dryRun, array &$report): void
    {
        $hub = $this->findCustomerHub($customer);
        $siblings = $this->stampedSiblingCandidates($customer, $hub?->id);

        if ($hub instanceof Conversation && $siblings->isEmpty() && $this->hubFullyCanonical($hub)) {
            $report['already_initialized']++;

            return;
        }

        if ($dryRun) {
            if (! $hub instanceof Conversation) {
                $report['would_ensure_hubs']++;
            }

            foreach ($siblings as $sibling) {
                if ($this->adoption->canClaim($sibling, $customer)) {
                    $report['would_adopt_siblings']++;
                }
            }

            $hubPreview = $hub ?? new Conversation([
                'customer_id' => $customer->id,
                'contact_surface' => ConversationContactSurface::Customer,
            ]);
            $storageIds = $this->storageConversationIds($hubPreview, $siblings);

            if ($this->wouldReconcileStatus($hubPreview, $storageIds)) {
                $report['would_reconcile_status']++;
            }
            if ($this->wouldReconcileReads($hubPreview, $storageIds)) {
                $report['would_reconcile_reads']++;
            }
            if ($this->wouldCopyAssignment($hubPreview, $siblings)) {
                $report['would_copy_assignments']++;
            }
            if ($this->wouldBackfillActivity($hubPreview, $storageIds)) {
                $report['would_backfill_activity']++;
            }

            return;
        }

        $redirectCountBefore = $this->redirectCountForCustomer($customer);

        $hub = $this->resolver->forCustomer($customer);
        $report['hubs_ensured']++;
        $hub = $this->canonical->resolve($hub->fresh() ?? $hub);

        foreach ($this->stampedSiblingCandidates($customer, $hub->id) as $sibling) {
            if (! $this->adoption->canClaim($sibling, $customer)) {
                continue;
            }

            $this->adoption->adopt($sibling, $customer);
        }

        $report['siblings_adopted'] += max(0, $this->redirectCountForCustomer($customer) - $redirectCountBefore);

        $storageIds = $this->storageConversationIds($hub, $this->redirectedStorageForHub($hub));

        if ($this->reconcileHubStatus($hub, $storageIds)) {
            $report['status_reconciled']++;
        }

        if ($this->reconcileReadCursors($hub, $storageIds)) {
            $report['reads_reconciled']++;
        }

        if ($this->copySiblingAssignment($hub, $storageIds)) {
            $report['assignments_copied']++;
        }

        if ($this->backfillHubActivity($hub, $storageIds)) {
            $report['activity_backfilled']++;
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function initializeUnmatchedEndpoints(bool $dryRun, array &$report): void
    {
        Conversation::query()
            ->authorities()
            ->whereNull('customer_id')
            ->whereIn('contact_surface', self::UNMATCHED_SURFACES)
            ->orderBy('id')
            ->chunkById(100, function (Collection $chunk) use ($dryRun, &$report): void {
                foreach ($chunk as $conversation) {
                    if (! $conversation instanceof Conversation) {
                        continue;
                    }

                    if ($this->isAmbiguousUnmatchedEndpoint($conversation)) {
                        $report['skipped_ambiguous']++;
                        $report['skipped_ambiguous_details'][] = [
                            'kind' => 'unmatched_endpoint',
                            'conversation_id' => (int) $conversation->id,
                            'address' => (string) $conversation->contact_address,
                            'message' => 'Shared or ambiguous contact; left for manual review.',
                        ];

                        continue;
                    }

                    $surface = $conversation->contact_surface;
                    $address = (string) $conversation->contact_address;
                    $normalized = $this->keys->normalize($surface, $address);

                    if ($normalized === null) {
                        continue;
                    }

                    if ($this->bindings->activeOwner($surface, $normalized) instanceof Conversation) {
                        continue;
                    }

                    if ($dryRun) {
                        $report['would_bind_unmatched']++;

                        continue;
                    }

                    try {
                        match ($surface) {
                            ConversationContactSurface::Phone => $this->resolver->forPhone($address),
                            ConversationContactSurface::Email => $this->resolver->forEmail($address),
                            default => null,
                        };
                        $report['unmatched_bindings']++;
                    } catch (Throwable $exception) {
                        $report['errors'][] = [
                            'scope' => 'unmatched_endpoint',
                            'id' => (int) $conversation->id,
                            'message' => $exception->getMessage(),
                        ];
                    }
                }
            });
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function linkOrphanCallSessions(bool $dryRun, array &$report): void
    {
        CallSession::query()
            ->whereNull('conversation_id')
            ->orderBy('id')
            ->chunkById(200, function (Collection $chunk) use ($dryRun, &$report): void {
                foreach ($chunk as $session) {
                    if (! $session instanceof CallSession) {
                        continue;
                    }

                    $target = $this->callSessionStorageConversation($session);
                    if ($target === null) {
                        if ($this->callSessionPhoneIsAmbiguous($session)) {
                            $report['skipped_ambiguous']++;
                            $report['skipped_ambiguous_details'][] = [
                                'kind' => 'call_session',
                                'id' => (int) $session->id,
                                'message' => 'Ambiguous phone for conversation_id backfill.',
                            ];
                        }

                        continue;
                    }

                    if ($dryRun) {
                        $report['would_link_call_sessions']++;

                        continue;
                    }

                    $session->forceFill(['conversation_id' => $target->id])->saveQuietly();
                    $report['call_sessions_linked']++;
                }
            });
    }

    private function findCustomerHub(Customer $customer): ?Conversation
    {
        return Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->where(function ($query) use ($customer): void {
                $query->where('customer_id', $customer->id)
                    ->orWhere('contact_address', $this->keys->customerAddress($customer));
            })
            ->orderBy('id')
            ->first();
    }

    private function redirectCountForCustomer(Customer $customer): int
    {
        return (int) Conversation::query()
            ->where('customer_id', $customer->id)
            ->whereIn('contact_surface', self::ENDPOINT_SURFACES)
            ->whereNotNull('canonical_conversation_id')
            ->count();
    }

    private function hubFullyCanonical(Conversation $hub): bool
    {
        if ($hub->canonical_conversation_id !== null) {
            return false;
        }

        return ! Conversation::query()
            ->where('customer_id', $hub->customer_id)
            ->whereIn('contact_surface', self::ENDPOINT_SURFACES)
            ->whereNull('canonical_conversation_id')
            ->where('id', '!=', $hub->id)
            ->exists();
    }

    /**
     * @return Collection<int, Conversation>
     */
    private function stampedSiblingCandidates(Customer $customer, ?int $hubId): Collection
    {
        return Conversation::query()
            ->where('customer_id', $customer->id)
            ->whereIn('contact_surface', self::ENDPOINT_SURFACES)
            ->when($hubId !== null, fn ($query) => $query->where('id', '!=', $hubId))
            ->whereNull('canonical_conversation_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Conversation>
     */
    private function redirectedStorageForHub(Conversation $hub): Collection
    {
        return Conversation::query()
            ->where('canonical_conversation_id', $hub->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, Conversation>  $siblings
     * @return list<int>
     */
    private function storageConversationIds(Conversation $hub, Collection $siblings): array
    {
        $ids = $siblings->pluck('id')->push($hub->id)->unique()->values()->all();

        return array_map(intval(...), $ids);
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function wouldReconcileStatus(Conversation $hub, array $storageIds): bool
    {
        $rows = Conversation::query()->whereIn('id', $storageIds)->get();

        return $this->statusReconciliationPlan($hub, $rows) !== null;
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function reconcileHubStatus(Conversation $hub, array $storageIds): bool
    {
        $hub = $hub->fresh() ?? $hub;
        $rows = Conversation::query()->whereIn('id', $storageIds)->get();
        $plan = $this->statusReconciliationPlan($hub, $rows);

        if ($plan === null) {
            return false;
        }

        $hub->forceFill($plan)->save();

        return true;
    }

    /**
     * @param  Collection<int, Conversation>  $rows
     * @return array<string, mixed>|null
     */
    private function statusReconciliationPlan(Conversation $hub, Collection $rows): ?array
    {
        $hubStatus = $hub->status;
        $hubIsNonOpen = in_array($hubStatus, [
            ConversationStatus::Resolved,
            ConversationStatus::Archived,
            ConversationStatus::Spam,
        ], true);

        if (! $hubIsNonOpen) {
            return null;
        }

        $openSibling = $rows->first(
            fn (Conversation $row): bool => (int) $row->id !== (int) $hub->id
                && $row->status === ConversationStatus::Open
        );

        if (! $openSibling instanceof Conversation) {
            return null;
        }

        $attributes = [
            'status' => ConversationStatus::Open,
            'resolved_at' => null,
            'archived_at' => $hubStatus === ConversationStatus::Archived ? null : $hub->archived_at,
            'spam_at' => $hubStatus === ConversationStatus::Spam ? null : $hub->spam_at,
            'posture_changed_at' => now(),
        ];

        if ($hub->waiting_on === null) {
            $attributes['waiting_on'] = $this->mostUrgentWaitingOn($rows);
        }

        return $attributes;
    }

    /**
     * @param  Collection<int, Conversation>  $rows
     */
    private function mostUrgentWaitingOn(Collection $rows): ?ConversationWaitingOn
    {
        $hasShop = $rows->contains(
            fn (Conversation $row): bool => $row->status === ConversationStatus::Open
                && $row->waiting_on === ConversationWaitingOn::Shop
        );

        if ($hasShop) {
            return ConversationWaitingOn::Shop;
        }

        $hasCustomer = $rows->contains(
            fn (Conversation $row): bool => $row->status === ConversationStatus::Open
                && $row->waiting_on === ConversationWaitingOn::Customer
        );

        return $hasCustomer ? ConversationWaitingOn::Customer : null;
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function wouldReconcileReads(Conversation $hub, array $storageIds): bool
    {
        return $this->readCursorTargets($hub, $storageIds) !== [];
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function reconcileReadCursors(Conversation $hub, array $storageIds): bool
    {
        $targets = $this->readCursorTargets($hub, $storageIds);
        if ($targets === []) {
            return false;
        }

        $changed = false;

        foreach ($targets as $userId => $maxThrough) {
            /** @var ConversationRead|null $hubRead */
            $hubRead = ConversationRead::query()
                ->where('conversation_id', $hub->id)
                ->where('user_id', $userId)
                ->first();

            if ($hubRead instanceof ConversationRead) {
                if ($hubRead->read_through_at === null || $hubRead->read_through_at->lt($maxThrough)) {
                    $hubRead->forceFill(['read_through_at' => $maxThrough])->save();
                    $changed = true;
                }

                continue;
            }

            ConversationRead::query()->create([
                'conversation_id' => $hub->id,
                'user_id' => $userId,
                'read_through_at' => $maxThrough,
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param  list<int>  $storageIds
     * @return array<int, Carbon>
     */
    private function readCursorTargets(Conversation $hub, array $storageIds): array
    {
        $rows = ConversationRead::query()
            ->whereIn('conversation_id', $storageIds)
            ->whereNotNull('read_through_at')
            ->get(['user_id', 'conversation_id', 'read_through_at']);

        if ($rows->isEmpty()) {
            return [];
        }

        $maxByUser = [];
        foreach ($rows as $read) {
            $through = $read->read_through_at;
            if (! $through instanceof Carbon) {
                continue;
            }

            $userId = (int) $read->user_id;
            if (! isset($maxByUser[$userId]) || $maxByUser[$userId]->lt($through)) {
                $maxByUser[$userId] = $through;
            }
        }

        if ($maxByUser === []) {
            return [];
        }

        $targets = [];
        foreach ($maxByUser as $userId => $maxThrough) {
            $hubThrough = ConversationRead::query()
                ->where('conversation_id', $hub->id)
                ->where('user_id', $userId)
                ->value('read_through_at');

            if ($hubThrough !== null && Carbon::parse($hubThrough)->gte($maxThrough)) {
                continue;
            }

            $targets[$userId] = $maxThrough;
        }

        return $targets;
    }

    /**
     * @param  Collection<int, Conversation>  $siblings
     */
    private function wouldCopyAssignment(Conversation $hub, Collection $siblings): bool
    {
        if ($hub->owned_by_user_id !== null) {
            return false;
        }

        return $siblings->contains(fn (Conversation $row): bool => $row->owned_by_user_id !== null);
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function copySiblingAssignment(Conversation $hub, array $storageIds): bool
    {
        $hub = $hub->fresh() ?? $hub;
        if ($hub->owned_by_user_id !== null) {
            return false;
        }

        $ownerId = Conversation::query()
            ->whereIn('id', $storageIds)
            ->where('id', '!=', $hub->id)
            ->whereNotNull('owned_by_user_id')
            ->orderByDesc('posture_changed_at')
            ->orderByDesc('id')
            ->value('owned_by_user_id');

        if ($ownerId === null) {
            return false;
        }

        $hub->forceFill(['owned_by_user_id' => $ownerId])->save();

        return true;
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function wouldBackfillActivity(Conversation $hub, array $storageIds): bool
    {
        if ($hub->last_communication_at !== null) {
            return false;
        }

        return $this->maxMessageOccurredAt($storageIds) !== null;
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function backfillHubActivity(Conversation $hub, array $storageIds): bool
    {
        $hub = $hub->fresh() ?? $hub;
        if ($hub->last_communication_at !== null) {
            return false;
        }

        $at = $this->maxMessageOccurredAt($storageIds);
        if ($at === null) {
            return false;
        }

        $this->activity->touch($hub, $at);

        return $hub->fresh()?->last_communication_at !== null;
    }

    /**
     * @param  list<int>  $storageIds
     */
    private function maxMessageOccurredAt(array $storageIds): ?Carbon
    {
        $value = DB::table('conversation_messages')
            ->whereIn('conversation_id', $storageIds)
            ->max('occurred_at');

        return $value !== null ? Carbon::parse($value) : null;
    }

    private function isAmbiguousUnmatchedEndpoint(Conversation $conversation): bool
    {
        $address = (string) $conversation->contact_address;

        return match ($conversation->contact_surface) {
            ConversationContactSurface::Phone => $this->customers->forPhone($address) === null
                && Customer::query()->where('phone', $this->keys->normalize(ConversationContactSurface::Phone, $address))->limit(2)->count() > 1,
            ConversationContactSurface::Email => $this->customers->forEmail($address) === null
                && Customer::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($address))])->limit(2)->count() > 1,
            default => false,
        };
    }

    private function callSessionPhoneIsAmbiguous(CallSession $session): bool
    {
        $phone = $this->phoneForCallSession($session);
        if ($phone === null || $phone === '') {
            return false;
        }

        return $this->customers->forPhone($phone) === null
            && Customer::query()->where('phone', $phone)->limit(2)->count() > 1;
    }

    private function callSessionStorageConversation(CallSession $session): ?Conversation
    {
        $phone = $this->phoneForCallSession($session);
        if ($phone === null || strlen(preg_replace('/\D+/', '', $phone) ?? '') < 10) {
            return null;
        }

        $customer = $session->customer_id
            ? Customer::query()->find($session->customer_id)
            : $this->customers->forPhone($phone);

        $endpoint = Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->where('contact_address', $phone)
            ->orderBy('id')
            ->first();

        if (! $endpoint instanceof Conversation) {
            return null;
        }

        if ($endpoint->customer_id !== null && $customer instanceof Customer
            && (int) $endpoint->customer_id !== (int) $customer->id) {
            return null;
        }

        if ($session->customer_id !== null && $endpoint->customer_id !== null
            && (int) $session->customer_id !== (int) $endpoint->customer_id) {
            return null;
        }

        if ($customer === null && $this->callSessionPhoneIsAmbiguous($session)) {
            return null;
        }

        if ($customer instanceof Customer
            && $this->customers->forPhone($phone) instanceof Customer
            && (int) $this->customers->forPhone($phone)?->id !== (int) $customer->id) {
            return null;
        }

        return $endpoint;
    }

    private function phoneForCallSession(CallSession $session): ?string
    {
        if ($session->direction === CallSessionDirection::Outbound) {
            return PhoneNumber::normalize((string) ($session->normalized_to ?? $session->to_number ?? ''))
                ?? PhoneNumber::normalize((string) ($session->normalized_from ?? ''));
        }

        return PhoneNumber::normalize((string) ($session->normalized_from ?? $session->from_number ?? ''));
    }

    /**
     * @return array{
     *     inspected_customers: int,
     *     already_initialized: int,
     *     hubs_ensured: int,
     *     would_ensure_hubs: int,
     *     siblings_adopted: int,
     *     would_adopt_siblings: int,
     *     unmatched_bindings: int,
     *     would_bind_unmatched: int,
     *     call_sessions_linked: int,
     *     would_link_call_sessions: int,
     *     status_reconciled: int,
     *     would_reconcile_status: int,
     *     reads_reconciled: int,
     *     would_reconcile_reads: int,
     *     assignments_copied: int,
     *     would_copy_assignments: int,
     *     activity_backfilled: int,
     *     would_backfill_activity: int,
     *     skipped_ambiguous: int,
     *     skipped_ambiguous_details: list<array{kind: string, conversation_id?: int, address?: string, message: string}>,
     *     errors: list<array{scope: string, id: int|string, message: string}>
     * }
     */
    private function emptyReport(): array
    {
        return [
            'inspected_customers' => 0,
            'already_initialized' => 0,
            'hubs_ensured' => 0,
            'would_ensure_hubs' => 0,
            'siblings_adopted' => 0,
            'would_adopt_siblings' => 0,
            'unmatched_bindings' => 0,
            'would_bind_unmatched' => 0,
            'call_sessions_linked' => 0,
            'would_link_call_sessions' => 0,
            'status_reconciled' => 0,
            'would_reconcile_status' => 0,
            'reads_reconciled' => 0,
            'would_reconcile_reads' => 0,
            'assignments_copied' => 0,
            'would_copy_assignments' => 0,
            'activity_backfilled' => 0,
            'would_backfill_activity' => 0,
            'skipped_ambiguous' => 0,
            'skipped_ambiguous_details' => [],
            'errors' => [],
        ];
    }
}