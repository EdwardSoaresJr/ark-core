<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;

/**
 * When mutable customer contact fields change:
 * - end active routing bindings on the customer hub
 * - keep historical redirects and message storage permanently attached to that hub
 * - archive the historical endpoint surface address so the released normalized address
 *   can become a new unmatched authority without violating conv_surface_addr_unique
 *
 * Next-address binding uses the explicit $next* argument — never re-read stale Customer
 * fields that may still hold the released address mid-update.
 */
final class ConversationAddressReassignment
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly ConversationChannelBindings $bindings,
        private readonly ConversationContactKey $keys,
        private readonly ConversationAdoption $adoption,
    ) {}

    public function customerPhoneChanged(Customer $customer, ?string $previousPhone, ?string $nextPhone): void
    {
        if (! $this->canonical->writesEnabled()) {
            return;
        }

        $hub = $this->hubFor($customer);
        if ($hub === null) {
            return;
        }

        $prev = $previousPhone !== null
            ? $this->keys->normalize(ConversationContactSurface::Phone, $previousPhone)
            : null;
        $next = $nextPhone !== null
            ? $this->keys->normalize(ConversationContactSurface::Phone, $nextPhone)
            : null;

        if ($prev !== null && $prev !== $next) {
            $this->bindings->end($hub, ConversationContactSurface::Phone, $prev);
            $this->releaseAddressForNewRouting(ConversationContactSurface::Phone, $prev, $hub);
        }

        if ($next !== null && $prev !== $next) {
            $this->claimNextAddress($hub, $customer, ConversationContactSurface::Phone, $next);
        }
    }

    public function customerEmailChanged(Customer $customer, ?string $previousEmail, ?string $nextEmail): void
    {
        if (! $this->canonical->writesEnabled()) {
            return;
        }

        $hub = $this->hubFor($customer);
        if ($hub === null) {
            return;
        }

        $prev = $previousEmail !== null
            ? $this->keys->normalize(ConversationContactSurface::Email, $previousEmail)
            : null;
        $next = $nextEmail !== null
            ? $this->keys->normalize(ConversationContactSurface::Email, $nextEmail)
            : null;

        if ($prev !== null && $prev !== $next) {
            $this->bindings->end($hub, ConversationContactSurface::Email, $prev);
            $this->releaseAddressForNewRouting(ConversationContactSurface::Email, $prev, $hub);
        }

        if ($next !== null && $prev !== $next) {
            $this->claimNextAddress($hub, $customer, ConversationContactSurface::Email, $next);
        }
    }

    private function hubFor(Customer $customer): ?Conversation
    {
        return Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->orderBy('id')
            ->first();
    }

    /**
     * Bind the new address from the explicit next value and adopt any unmatched endpoint.
     * Does not call forCustomer (avoids rebinding a released address from stale Customer fields).
     */
    private function claimNextAddress(
        Conversation $hub,
        Customer $customer,
        ConversationContactSurface $surface,
        string $normalizedNext,
    ): void {
        $this->bindings->bind($hub, $surface, $normalizedNext, 'reassignment');

        $endpoint = Conversation::query()
            ->where('contact_surface', $surface)
            ->where('contact_address', $normalizedNext)
            ->first();

        if ($endpoint instanceof Conversation && $this->adoption->canClaim($endpoint, $customer)) {
            $this->adoption->adopt($endpoint, $customer);
        }
    }

    /**
     * Keep redirect to $hub; free the normalized address for a future unmatched thread.
     */
    private function releaseAddressForNewRouting(
        ConversationContactSurface $surface,
        string $normalizedAddress,
        Conversation $hub,
    ): void {
        $endpoint = Conversation::query()
            ->where('contact_surface', $surface)
            ->where('contact_address', $normalizedAddress)
            ->first();

        if (! $endpoint instanceof Conversation) {
            return;
        }

        // Historical ownership: leave or establish redirect to the releasing hub.
        if ($endpoint->canonical_conversation_id === null) {
            $this->canonical->redirect($endpoint, $hub, 'release_archive');
            $endpoint->refresh();
        } elseif ((int) $endpoint->canonical_conversation_id !== (int) $hub->id) {
            // Already owned by another canonical — do not reassign history.
            return;
        }

        $this->canonical->archiveSurfaceAddressForReuse($endpoint, $normalizedAddress);
    }
}
