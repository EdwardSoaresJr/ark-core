<?php

namespace App\Ark\Operations\Telephony;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Schema;

class CallSessionTimeline
{
    /**
     * @return EloquentCollection<int, CallSession>
     */
    public function forCustomer(Customer $customer, int $limit = 12): EloquentCollection
    {
        return CallSession::query()
            ->where('customer_id', $customer->id)
            ->with(['owner:id,name', 'customer:id,first_name,last_name', 'repairOrder.vehicle'])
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
    public function forCustomerBefore(Customer $customer, \Illuminate\Support\Carbon $before, int $limit = 12): EloquentCollection
    {
        return CallSession::query()
            ->where('customer_id', $customer->id)
            ->where('started_at', '<', $before)
            ->with(['owner:id,name', 'customer:id,first_name,last_name', 'repairOrder.vehicle'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Calls associated to a canonical conversation via Stage 1 conversation_id FK.
     *
     * @param  list<int>|null  $storageIds  Optional redirected endpoint ids that also own call rows
     * @return EloquentCollection<int, CallSession>
     */
    public function forConversation(Conversation $conversation, int $limit = 12, ?array $storageIds = null): EloquentCollection
    {
        if (! Schema::hasColumn('call_sessions', 'conversation_id')) {
            return new EloquentCollection;
        }

        $ids = $storageIds ?? [(int) $conversation->id];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return new EloquentCollection;
        }

        return CallSession::query()
            ->whereIn('conversation_id', $ids)
            ->excludingExtensionLegArtifacts()
            ->with(['owner:id,name', 'customer:id,first_name,last_name', 'repairOrder.vehicle'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  list<int>|null  $storageIds
     * @return EloquentCollection<int, CallSession>
     */
    public function forConversationBefore(
        Conversation $conversation,
        \Illuminate\Support\Carbon $before,
        int $limit = 12,
        ?array $storageIds = null,
    ): EloquentCollection {
        if (! Schema::hasColumn('call_sessions', 'conversation_id')) {
            return new EloquentCollection;
        }

        $ids = $storageIds ?? [(int) $conversation->id];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return new EloquentCollection;
        }

        return CallSession::query()
            ->whereIn('conversation_id', $ids)
            ->where('started_at', '<', $before)
            ->excludingExtensionLegArtifacts()
            ->with(['owner:id,name', 'customer:id,first_name,last_name', 'repairOrder.vehicle'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Calls explicitly linked to this repair order - no customer time-window inference.
     *
     * @return EloquentCollection<int, CallSession>
     */
    public function forRepairOrder(RepairOrder $repairOrder, int $limit = 12): EloquentCollection
    {
        return CallSession::query()
            ->where('repair_order_id', $repairOrder->id)
            ->with(['owner:id,name', 'customer:id,first_name,last_name', 'repairOrder.vehicle'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
