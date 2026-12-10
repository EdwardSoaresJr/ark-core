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
        private readonly ConversationCommunicationActivity $activity,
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

        // Redirected historical storage is already owned — do not re-claim via mutable fields.
        if ($conversation->canonical_conversation_id !== null) {
            return (int) $conversation->canonical_conversation_id === (int) (
                Conversation::query()
                    ->where('customer_id', $customer->id)
                    ->where('contact_surface', ConversationContactSurface::Customer)
                    ->orderBy('id')
                    ->value('id') ?? 0
            );
        }

        return match ($conversation->contact_surface) {
            ConversationContactSurface::Phone => $this->stampedEndpointOwned($conversation, $customer)
                || $this->phoneOwnedUnambiguously($conversation, $customer),
            ConversationContactSurface::Email => $this->stampedEndpointOwned($conversation, $customer)
                || $this->emailOwnedUnambiguously($conversation, $customer),
            ConversationContactSurface::Messenger => $this->stampedEndpointOwned($conversation, $customer)
                || $this->messengerOwnedUnambiguously($conversation, $customer),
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
                $surface = $locked->contact_surface;
                $address = (string) $locked->contact_address;

                $this->canonical->redirect($locked, $hub, 'adoption');
                $this->bindings->adoptFromEndpoint($hub, $locked, $surface, $address, 'adoption');
                $this->activity->preserveFrom($hub, $locked);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Stamped customer_id on a contact-keyed row is authoritative; address rematch may disagree
     * after CRM edits or ambiguous shared contacts on file.
     */
    private function stampedEndpointOwned(Conversation $conversation, Customer $customer): bool
    {
        if ($conversation->customer_id === null) {
            return false;
        }

        return (int) $conversation->customer_id === (int) $customer->id;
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

    private function messengerOwnedUnambiguously(Conversation $conversation, Customer $customer): bool
    {
        $ownedPsid = trim((string) ($customer->messenger_psid ?? ''));
        if ($ownedPsid === '') {
            return false;
        }

        $stored = trim((string) $conversation->contact_address);
        $ownedPage = trim((string) ($customer->messenger_page_id ?? ''));

        // Canonical "{pageId}:{psid}"
        if ($ownedPage !== '' && hash_equals($ownedPage.':'.$ownedPsid, $stored)) {
            return true;
        }

        // Legacy bare PSID rows.
        return hash_equals($ownedPsid, $stored);
    }
}
