<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Database\Eloquent\Model;

class ConversationLinker
{
    public function link(Conversation $conversation, Model $target): ConversationLink
    {
        $link = ConversationLink::query()->firstOrCreate([
            'conversation_id' => $conversation->id,
            'linkable_type' => $target->getMorphClass(),
            'linkable_id' => $target->getKey(),
        ]);

        // Lifecycle write only on a newly created customer link. Skip re-entry when
        // ConversationResolver::forCustomer claims historical endpoints through adopt→link.
        // Lazy resolve avoids a ConversationResolver ↔ ConversationLinker constructor cycle.
        if ($link->wasRecentlyCreated && $target instanceof Customer) {
            app(EnsureCustomerConversationHub::class)
                ->afterCustomerLinkedToPhone($conversation, $target);
        }

        return $link;
    }

    public function linkRepairOrderContext(Conversation $conversation, RepairOrder $repairOrder): void
    {
        $repairOrder->loadMissing(['customer', 'vehicle']);

        $this->link($conversation, $repairOrder);

        if ($repairOrder->customer) {
            $this->link($conversation, $repairOrder->customer);
        }

        if ($repairOrder->vehicle) {
            $this->link($conversation, $repairOrder->vehicle);
        }
    }
}
