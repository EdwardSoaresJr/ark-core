<?php

namespace App\Ark\Operations\Telephony;

use App\Ark\Operations\Communications\CommunicationsRequestMemo;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

class CallSessionTimeline
{
    public function __construct(
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    /**
     * @return EloquentCollection<int, CallSession>
     */
    public function forCustomer(Customer $customer, int $limit = 12): EloquentCollection
    {
        return $this->customerOwnedQuery($customer)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Calls strictly older than $before (SQL keyset page for older-thread scroll).
     *
     * @return EloquentCollection<int, CallSession>
     */
    public function forCustomerBefore(Customer $customer, Carbon $before, int $limit = 12): EloquentCollection
    {
        return $this->customerOwnedQuery($customer)
            ->where('started_at', '<', $before)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<CallSession>
     */
    private function customerOwnedQuery(Customer $customer): Builder
    {
        $query = $this->query()->where('customer_id', $customer->id);

        // Canonical ownership wins: drop calls stamped to a foreign conversation.
        if (SchemaPresence::hasColumn('call_sessions', 'conversation_id')) {
            $ownedIds = Conversation::query()
                ->where('customer_id', $customer->id)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $query->where(function (Builder $owned) use ($ownedIds): void {
                $owned->whereNull('conversation_id');
                if ($ownedIds !== []) {
                    $owned->orWhereIn('conversation_id', $ownedIds);
                }
            });
        }

        return $query;
    }

    /**
     * Calls for a canonical conversation authority.
     *
     * Ownership precedence (a missing conversation_id is not "unowned"):
     * 1. Established canonical conversation ownership (`conversation_id` in storage).
     * 2. Established historical customer ownership (`customer_id` for this customer).
     * 3. Unambiguous unmatched identity (null conversation_id AND null customer_id + phone).
     *
     * Mutable phone/email matching must never attach a call already owned by another customer.
     *
     * @param  list<int>  $storageIds
     * @return EloquentCollection<int, CallSession>
     */
    public function forAuthority(
        Conversation $conversation,
        array $storageIds,
        ?string $normalizedPhone = null,
        ?int $customerId = null,
        int $limit = 12,
        ?Carbon $before = null,
    ): EloquentCollection {
        $ids = array_values(array_unique(array_filter(array_map('intval', $storageIds))));
        $phone = ($normalizedPhone !== null && $normalizedPhone !== '') ? $normalizedPhone : null;
        $ownedCustomerId = ($customerId !== null && $customerId > 0) ? $customerId : null;

        if ($ids === [] && $phone === null && $ownedCustomerId === null) {
            return new EloquentCollection;
        }

        $memoKey = 'calls.authority.'.(int) $conversation->id
            .'|'.implode(',', $ids)
            .'|'.($phone ?? '')
            .'|'.($ownedCustomerId ?? 0)
            .'|'.$limit
            .'|'.($before?->getTimestampMs() ?? 0);

        /** @var EloquentCollection<int, CallSession> $sessions */
        $sessions = $this->memo->remember($memoKey, function () use ($ids, $phone, $ownedCustomerId, $limit, $before): EloquentCollection {
            return $this->queryForAuthority($ids, $phone, $ownedCustomerId, $limit, $before);
        });

        return $sessions;
    }

    /**
     * @param  list<int>  $ids
     * @return EloquentCollection<int, CallSession>
     */
    private function queryForAuthority(
        array $ids,
        ?string $phone,
        ?int $ownedCustomerId,
        int $limit,
        ?Carbon $before,
    ): EloquentCollection {
        $query = $this->query();

        if (SchemaPresence::hasColumn('call_sessions', 'conversation_id')) {
            $query->where(function (Builder $scope) use ($ids, $phone, $ownedCustomerId): void {
                if ($ids !== []) {
                    $scope->whereIn('conversation_id', $ids);
                }

                // Legacy pre-migration rows: conversation_id null.
                $scope->orWhere(function (Builder $legacy) use ($phone, $ownedCustomerId): void {
                    $legacy->whereNull('conversation_id');
                    $legacy->where(function (Builder $eligible) use ($phone, $ownedCustomerId): void {
                        $hasClause = false;

                        // 2. Historical customer ownership for THIS customer.
                        if ($ownedCustomerId !== null) {
                            $hasClause = true;
                            $eligible->where('customer_id', $ownedCustomerId);
                        }

                        // 3. Unmatched eligible identity only (no customer ownership stamp).
                        if ($phone !== null) {
                            $unmatched = function (Builder $row) use ($phone): void {
                                $row->whereNull('customer_id')
                                    ->where(function (Builder $match) use ($phone): void {
                                        $match->where('normalized_from', $phone)
                                            ->orWhere('normalized_to', $phone);
                                    });
                            };
                            if ($hasClause) {
                                $eligible->orWhere($unmatched);
                            } else {
                                $eligible->where($unmatched);
                                $hasClause = true;
                            }
                        }

                        if (! $hasClause) {
                            $eligible->whereRaw('0 = 1');
                        }
                    });
                });
            });
        } elseif ($phone !== null || $ownedCustomerId !== null) {
            // Pre-schema shops: still refuse foreign customer ownership via phone alone.
            $query->where(function (Builder $identity) use ($phone, $ownedCustomerId): void {
                $hasClause = false;
                if ($ownedCustomerId !== null) {
                    $hasClause = true;
                    $identity->where('customer_id', $ownedCustomerId);
                }
                if ($phone !== null) {
                    $unmatched = function (Builder $row) use ($phone): void {
                        $row->where(function (Builder $owner) {
                            $owner->whereNull('customer_id');
                        })->where(function (Builder $match) use ($phone): void {
                            $match->where('normalized_from', $phone)
                                ->orWhere('normalized_to', $phone);
                        });
                    };
                    if ($hasClause) {
                        $identity->orWhere($unmatched);
                    } else {
                        $identity->where($unmatched);
                    }
                }
            });
        } else {
            return new EloquentCollection;
        }

        if ($before !== null) {
            $query->where('started_at', '<', $before);
        }

        return $query
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  list<int>|null  $storageIds
     * @return EloquentCollection<int, CallSession>
     */
    public function forConversation(Conversation $conversation, int $limit = 12, ?array $storageIds = null): EloquentCollection
    {
        $ids = $storageIds ?? [(int) $conversation->id];

        return $this->forAuthority($conversation, $ids, null, null, $limit);
    }

    /**
     * @param  list<int>|null  $storageIds
     * @return EloquentCollection<int, CallSession>
     */
    public function forConversationBefore(
        Conversation $conversation,
        Carbon $before,
        int $limit = 12,
        ?array $storageIds = null,
    ): EloquentCollection {
        $ids = $storageIds ?? [(int) $conversation->id];

        return $this->forAuthority($conversation, $ids, null, null, $limit, $before);
    }

    /**
     * Calls explicitly linked to this repair order - no customer time-window inference.
     *
     * @return EloquentCollection<int, CallSession>
     */
    public function forRepairOrder(RepairOrder $repairOrder, int $limit = 12): EloquentCollection
    {
        return $this->query()
            ->where('repair_order_id', $repairOrder->id)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<CallSession>
     */
    private function query(): Builder
    {
        return CallSession::query()
            ->excludingExtensionLegArtifacts()
            ->with(['owner:id,name', 'customer:id,first_name,last_name', 'repairOrder.vehicle']);
    }
}
