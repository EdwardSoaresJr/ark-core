<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use Illuminate\Support\Facades\DB;

/**
 * Associates an unresolved endpoint conversation with a known customer.
 * Stage 1: stamp + link + canonical redirect + channel binding. Messages are not moved.
 */
final class ConversationAdoption
{
    public function __construct(
        private readonly ConversationLinker $linker,
        private readonly ConversationParticipantResolver $participants,
        private readonly UnambiguousCustomerLookup $customers,
        private readonly ConversationCanonical $canonical,
        private readonly ConversationChannelBindings $bindings,
    ) {}

    /**
     * Whether this contact-keyed conversation may be associated with the customer.
     * Shared or foreign endpoints never claim.
     */
    public function canClaim(Conversation $conversation, Customer $customer): bool
    {
        if ($conversation->contact_surface === ConversationContactSurface::Customer) {
            return (int) ($conversation->customer_id ?? 0) === (int) $customer->id
                || $conversation->contact_address === 'customer:'.$customer->id;
        }

        if ($conversation->customer_id !== null && (int) $conversation->customer_id !== (int) $customer->id) {
            return false;
        }

        $foreignOwner = ConversationLink::query()
            ->where('conversation_id', $conversation->id)
            ->where('linkable_type', (new Customer)->getMorphClass())
            ->where('linkable_id', '!=', $customer->id)
            ->exists();

        if ($foreignOwner) {
            return false;
        }

        return match ($conversation->contact_surface) {
            ConversationContactSurface::Phone => $this->phoneOwnedUnambiguously($conversation, $customer),
            ConversationContactSurface::Email => $this->emailOwnedUnambiguously($conversation, $customer),
            default => false,
        };
    }

    public function adopt(Conversation $conversation, Customer $customer): Conversation
    {
        if (! $this->canClaim($conversation, $customer)) {
            return $conversation;
        }

        return DB::transaction(function () use ($conversation, $customer): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if (! $this->canClaim($locked, $customer)) {
                return $locked;
            }

            if ($locked->customer_id === null) {
                $locked->forceFill(['customer_id' => $customer->id])->save();
            }

            $this->linker->link($locked, $customer);

            $anonymous = $locked->participants()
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
                $this->participants->customer($locked, $customer, displayName: $customer->name);
            }

            $hub = Conversation::query()
                ->where('customer_id', $customer->id)
                ->where('contact_surface', ConversationContactSurface::Customer)
                ->lockForUpdate()
                ->orderBy('id')
                ->first();

            if ($hub instanceof Conversation
                && $locked->contact_surface !== ConversationContactSurface::Customer
                && (int) $locked->id !== (int) $hub->id) {
                $this->canonical->redirect($locked, $hub, 'adoption');
                $this->bindings->bind(
                    $hub,
                    $locked->contact_surface,
                    (string) $locked->contact_address,
                    'adoption',
                );
            }

            return $locked->fresh() ?? $locked;
        });
    }

    private function phoneOwnedUnambiguously(Conversation $conversation, Customer $customer): bool
    {
        $owner = $this->customers->forPhone((string) $conversation->contact_address);

        return $owner instanceof Customer && (int) $owner->id === (int) $customer->id;
    }

    private function emailOwnedUnambiguously(Conversation $conversation, Customer $customer): bool
    {
        $owner = $this->customers->forEmail((string) $conversation->contact_address);

        return $owner instanceof Customer && (int) $owner->id === (int) $customer->id;
    }
}
