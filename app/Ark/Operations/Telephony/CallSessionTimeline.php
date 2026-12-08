<?php

namespace App\Ark\Operations\Telephony;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class CallSessionTimeline
{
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
        if (Schema::hasColumn('call_sessions', 'conversation_id')) {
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
     * Owned rows (conversation_id in storage) win; legacy fallback is only unowned rows
     * that match phone/customer identity — never another conversation's owned calls.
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
        if ($ids === [] && $normalizedPhone === null && $customerId === null) {
            return new EloquentCollection;
        }

        $query = $this->query();

        if (Schema::hasColumn('call_sessions', 'conversation_id')) {
            $query->where(function (Builder $scope) use ($ids, $normalizedPhone, $customerId): void {
                if ($ids !== []) {
                    $scope->whereIn('conversation_id', $ids);
                }

                $scope->orWhere(function (Builder $legacy) use ($normalizedPhone, $customerId): void {
                    $legacy->whereNull('conversation_id');
                    $legacy->where(function (Builder $identity) use ($normalizedPhone, $customerId): void {
                        $matched = false;
                        if ($normalizedPhone !== null && $normalizedPhone !== '') {
                            $matched = true;
                            $identity->where(function (Builder $phone) use ($normalizedPhone): void {
                                $phone->where('normalized_from', $normalizedPhone)
                                    ->orWhere('normalized_to', $normalizedPhone);
                            });
                        }
                        if ($customerId !== null && $customerId > 0) {
                            if ($matched) {
                                $identity->orWhere('customer_id', $customerId);
                            } else {
                                $identity->where('customer_id', $customerId);
                                $matched = true;
                            }
                        }
                        if (! $matched) {
                            $identity->whereRaw('0 = 1');
                        }
                    });
                });
            });
        } elseif ($normalizedPhone !== null || ($customerId !== null && $customerId > 0)) {
            $query->where(function (Builder $identity) use ($normalizedPhone, $customerId): void {
                if ($normalizedPhone !== null && $normalizedPhone !== '') {
                    $identity->where(function (Builder $phone) use ($normalizedPhone): void {
                        $phone->where('normalized_from', $normalizedPhone)
                            ->orWhere('normalized_to', $normalizedPhone);
                    });
                }
                if ($customerId !== null && $customerId > 0) {
                    if ($normalizedPhone !== null && $normalizedPhone !== '') {
                        $identity->orWhere('customer_id', $customerId);
                    } else {
                        $identity->where('customer_id', $customerId);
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
