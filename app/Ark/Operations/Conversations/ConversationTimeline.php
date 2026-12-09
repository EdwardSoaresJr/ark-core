<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsRequestMemo;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ConversationTimeline
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function forPhone(string $normalizedPhone, int $limit = 8): Collection
    {
        $conversation = Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->where('contact_address', $normalizedPhone)
            ->first();

        if ($conversation === null) {
            return collect();
        }

        return $this->messagesForConversations(collect([$conversation->id]), $limit);
    }

    /**
     * Customer-relationship projection: messages on phone conversation plus any conversation linked to customer.
     *
     * @return Collection<int, ConversationMessage>
     */
    public function forCustomerRelationship(Customer $customer, ?string $normalizedPhone = null, int $limit = 8): Collection
    {
        return $this->customerRelationshipMessages($customer, $normalizedPhone)
            ?->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get() ?? collect();
    }

    /**
     * Messages strictly older than $before (SQL keyset page for older-thread scroll).
     *
     * @return Collection<int, ConversationMessage>
     */
    public function forCustomerRelationshipBefore(
        Customer $customer,
        \Illuminate\Support\Carbon $before,
        ?string $normalizedPhone = null,
        int $limit = 8,
    ): Collection {
        return $this->customerRelationshipMessages($customer, $normalizedPhone)
            ?->where('occurred_at', '<', $before)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get() ?? collect();
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function forCustomerRelationshipSince(
        Customer $customer,
        int $sinceMessageId,
        ?string $normalizedPhone = null,
        int $limit = 20,
    ): Collection {
        return $this->customerRelationshipMessages($customer, $normalizedPhone)
            ?->when($sinceMessageId > 0, fn ($query) => $query->where('id', '>', $sinceMessageId))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get() ?? collect();
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    /**
     * The messages about this repair order. A message names its repair order; one that names none belongs here only
     * when it is in the customer's own conversation. A warranty company's thread holds documents for many repair
     * orders, so its conversation being linked to this one does not make all of its messages this one's.
     *
     * @return Collection<int, ConversationMessage>
     */
    public function forRepairOrder(RepairOrder $repairOrder, int $limit = 12): Collection
    {
        $repairOrder->loadMissing('customer');

        $conversations = Conversation::query()
            ->whereIn('id', ConversationLink::query()
                ->where('linkable_type', $repairOrder->getMorphClass())
                ->where('linkable_id', $repairOrder->id)
                ->select('conversation_id'))
            ->get();

        if ($conversations->isEmpty()) {
            return collect();
        }

        $customerOwn = $repairOrder->customer === null
            ? collect()
            : $this->customerConversationIds($repairOrder->customer, $conversations);

        return $this->messageQuery()
            ->with(['participant.user', 'participant.customer', 'attachments', 'deletedBy:id,name'])
            ->whereIn('conversation_id', $conversations->modelKeys())
            ->where(fn ($query) => $query
                ->where(fn ($tagged) => $this->aboutRepairOrders($tagged, [$repairOrder->id]))
                ->when($customerOwn->isNotEmpty(), fn ($query) => $query->orWhere(fn ($untagged) => $this
                    ->namingNoRepairOrder($untagged)
                    ->whereIn('conversation_id', $customerOwn->all()))))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function forConversation(Conversation $conversation, int $limit = 12): Collection
    {
        return $this->messagesForConversations(
            collect($this->canonicalStorageIds($conversation)),
            $limit,
        );
    }

    /**
     * Canonical storage messages strictly older than $before (SQL-bounded — not fetch-then-filter).
     *
     * @return Collection<int, ConversationMessage>
     */
    public function forConversationBefore(
        Conversation $conversation,
        Carbon $before,
        int $limit = 12,
    ): Collection {
        $conversationIds = collect($this->canonicalStorageIds($conversation));
        if ($conversationIds->isEmpty()) {
            return collect();
        }

        return $this->messageQuery()
            ->with(['participant.user', 'participant.customer', 'attachments', 'deletedBy:id,name'])
            ->whereIn('conversation_id', $conversationIds)
            ->where('occurred_at', '<', $before)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Canonical authority id plus redirected endpoint storage rows (messages stay on endpoints).
     *
     * @return list<int>
     */
    public function canonicalStorageIds(Conversation $conversation): array
    {
        $canonical = $this->canonical->resolve($conversation);
        $authorityId = (int) $canonical->id;

        /** @var list<int> $ids */
        $ids = $this->memo->remember('canonical.storage.'.$authorityId, function () use ($canonical): array {
            return Conversation::query()
                ->where(function (Builder $query) use ($canonical): void {
                    $query->whereKey($canonical->id)
                        ->orWhere('canonical_conversation_id', $canonical->id);
                })
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
        });

        return $ids;
    }

    /**
     * The customer's own conversations, whole, and from any other conversation about one of their repair orders (a
     * warranty company's, say) only the messages that name one of those repair orders: that thread may hold other
     * customers' documents too.
     *
     * @return Builder<ConversationMessage>|null
     */
    private function customerRelationshipMessages(Customer $customer, ?string $normalizedPhone): ?Builder
    {
        $repairOrderIds = RepairOrder::query()->where('customer_id', $customer->id)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $linked = ConversationLink::query()
            ->where(fn ($query) => $query
                ->where('linkable_type', $customer->getMorphClass())
                ->where('linkable_id', $customer->id))
            ->when($repairOrderIds !== [], fn ($query) => $query->orWhere(fn ($query) => $query
                ->where('linkable_type', (new RepairOrder)->getMorphClass())
                ->whereIn('linkable_id', $repairOrderIds)))
            ->select('conversation_id');

        // Include customer hubs + redirected historical storage. Do not attach an unrelated
        // live phone thread solely because mutable customer.phone currently matches — that
        // leaks reassigned-number history across owners.
        $hubIds = Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $conversations = Conversation::query()
            ->where(function ($query) use ($linked, $hubIds, $customer): void {
                $query->whereIn('id', $linked)
                    ->orWhere(function ($owned) use ($customer): void {
                        $owned->where('customer_id', $customer->id);
                    });
                if ($hubIds !== []) {
                    $query->orWhereIn('canonical_conversation_id', $hubIds);
                }
            })
            ->when($normalizedPhone !== null, function ($query) use ($normalizedPhone, $hubIds, $customer): void {
                // Unowned/live phone rows only when still bound/owned by this customer.
                $query->orWhere(function ($phoneRow) use ($normalizedPhone, $hubIds, $customer): void {
                    $phoneRow->where('contact_surface', ConversationContactSurface::Phone)
                        ->where('contact_address', $normalizedPhone)
                        ->where(function ($owner) use ($hubIds, $customer): void {
                            $owner->where('customer_id', $customer->id);
                            if ($hubIds !== []) {
                                $owner->orWhereIn('canonical_conversation_id', $hubIds)
                                    ->orWhereIn('id', $hubIds);
                            }
                            if (\App\Ark\Runtime\Database\SchemaPresence::hasTable('conversation_channel_bindings')) {
                                $owner->orWhere(function ($unmatched) use ($customer): void {
                                    $unmatched->whereNull('customer_id')
                                        ->whereNull('canonical_conversation_id')
                                        ->whereExists(function ($binding) use ($customer): void {
                                            $binding->selectRaw('1')
                                                ->from('conversation_channel_bindings')
                                                ->join('conversations as hub', 'hub.id', '=', 'conversation_channel_bindings.conversation_id')
                                                ->whereColumn('conversation_channel_bindings.normalized_address', 'conversations.contact_address')
                                                ->where('conversation_channel_bindings.channel_surface', 'phone')
                                                ->whereNull('conversation_channel_bindings.valid_to')
                                                ->where('hub.customer_id', $customer->id);
                                        });
                                });
                            }
                        });
                });
            })
            ->get();

        if ($conversations->isEmpty()) {
            return null;
        }

        $own = $this->customerConversationIds($customer, $conversations, $normalizedPhone);
        $others = $repairOrderIds === [] ? collect() : collect($conversations->modelKeys())->diff($own)->values();

        if ($own->isEmpty() && $others->isEmpty()) {
            return null;
        }

        return $this->messageQuery()
            ->with(['participant.user', 'participant.customer', 'attachments', 'deletedBy:id,name'])
            ->where(fn ($query) => $query
                ->when($own->isNotEmpty(), fn ($query) => $query->whereIn('conversation_id', $own->all()))
                ->when($others->isNotEmpty(), fn ($query) => $query->orWhere(fn ($query) => $this
                    ->aboutRepairOrders($query->whereIn('conversation_id', $others->all()), $repairOrderIds))));
    }

    /**
     * Among these conversations, the ones that are the customer's own: their phone, a thread they take part in, or
     * one linked to them that is with them (an email thread at their own address).
     *
     * @param  EloquentCollection<int, Conversation>  $conversations
     * @return Collection<int, int>
     */
    private function customerConversationIds(Customer $customer, EloquentCollection $conversations, ?string $normalizedPhone = null): Collection
    {
        $phone = $normalizedPhone ?? PhoneNumber::normalize((string) ($customer->getAttributes()['phone'] ?? ''));
        $participating = ConversationParticipant::query()
            ->whereIn('conversation_id', $conversations->modelKeys())
            ->where('customer_id', $customer->id)
            ->pluck('conversation_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $linked = ConversationLink::query()
            ->whereIn('conversation_id', $conversations->modelKeys())
            ->where('linkable_type', $customer->getMorphClass())
            ->where('linkable_id', $customer->id)
            ->pluck('conversation_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return $conversations
            ->filter(function (Conversation $conversation) use ($participating, $linked, $customer, $phone): bool {
                if (in_array($conversation->id, $participating, true)) {
                    return true;
                }
                if (in_array($conversation->id, $linked, true) && $conversation->isWithCustomer($customer)) {
                    return true;
                }
                if ((int) ($conversation->customer_id ?? 0) === (int) $customer->id) {
                    return true;
                }
                // Historical redirected storage of this customer's hub.
                if ($conversation->canonical_conversation_id !== null) {
                    return Conversation::query()
                        ->whereKey($conversation->canonical_conversation_id)
                        ->where('customer_id', $customer->id)
                        ->exists();
                }
                // Live phone match only when this customer still unambiguously owns the address.
                return $phone !== null
                    && $conversation->contact_surface === ConversationContactSurface::Phone
                    && $conversation->contact_address === $phone
                    && (int) ($conversation->customer_id ?? 0) === (int) $customer->id;
            })
            ->map(fn (Conversation $conversation): int => $conversation->id)
            ->values();
    }

    /**
     * Messages that name one of these repair orders: `repair_order_id`, or a `repair_order_ids` list.
     *
     * @param  Builder<ConversationMessage>  $query
     * @param  list<int>  $repairOrderIds
     * @return Builder<ConversationMessage>
     */
    private function aboutRepairOrders(Builder $query, array $repairOrderIds): Builder
    {
        return $query->where(function ($query) use ($repairOrderIds): void {
            // Recorded as a number; older writers stored the id as a string.
            $query->whereIn('metadata->repair_order_id', [...$repairOrderIds, ...array_map('strval', $repairOrderIds)]);

            foreach ($repairOrderIds as $id) {
                $query->orWhereJsonContains('metadata->repair_order_ids', $id);
            }
        });
    }

    /**
     * @param  Builder<ConversationMessage>  $query
     * @return Builder<ConversationMessage>
     */
    private function namingNoRepairOrder(Builder $query): Builder
    {
        return $query->whereNull('metadata->repair_order_id')->whereNull('metadata->repair_order_ids');
    }

    /**
     * @param  Collection<int, int|string>  $conversationIds
     * @return Collection<int, ConversationMessage>
     */
    private function messagesForConversations(Collection $conversationIds, int $limit): Collection
    {
        if ($conversationIds->isEmpty()) {
            return collect();
        }

        return $this->messageQuery()
            ->with(['participant.user', 'participant.customer', 'attachments', 'deletedBy:id,name'])
            ->whereIn('conversation_id', $conversationIds)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Staff with view-deleted capability see soft-deleted and purged tombstones in operational history.
     * Everyone else uses the default not_deleted scope (content and tombstones stay hidden).
     *
     * @return Builder<ConversationMessage>
     */
    private function messageQuery(): Builder
    {
        $query = ConversationMessage::query();
        $viewer = auth()->user();

        if ($viewer !== null && $viewer->can(ArkCapability::CommunicationsViewDeleted->value)) {
            $query->withDeleted();
        }

        return $query;
    }
}
