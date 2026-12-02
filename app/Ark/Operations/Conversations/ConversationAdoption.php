<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;

/**
 * Stamps an unresolved conversation with a known customer without overwriting
 * an existing owner and without moving messages (reconciliation is separate).
 */
final class ConversationAdoption
{
    public function __construct(
        private readonly ConversationLinker $linker,
        private readonly ConversationParticipantResolver $participants,
    ) {}

    public function adopt(Conversation $conversation, Customer $customer): Conversation
    {
        if ($conversation->customer_id !== null && (int) $conversation->customer_id !== (int) $customer->id) {
            return $conversation;
        }

        if ($conversation->customer_id === null) {
            $conversation->forceFill(['customer_id' => $customer->id])->save();
        }

        $this->linker->link($conversation, $customer);

        $anonymous = $conversation->participants()
            ->where('participant_type', ConversationParticipantType::Customer->value)
            ->whereNull('customer_id')
            ->whereNull('user_id')
            ->orderBy('id')
            ->first();

        if ($anonymous !== null) {
            $anonymous->forceFill([
                'customer_id' => $customer->id,
                'display_name' => $customer->name ?: $anonymous->display_name,
            ])->save();
        } else {
            $this->participants->customer($conversation, $customer, displayName: $customer->name);
        }

        return $conversation->fresh() ?? $conversation;
    }
}
