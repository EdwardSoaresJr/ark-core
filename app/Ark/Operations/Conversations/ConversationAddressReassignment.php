<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;

/**
 * When mutable customer contact fields change, end bindings and clear redirects so
 * historical ownership stays on the prior canonical conversation and the released
 * address does not inherit that history for a new owner.
 */
final class ConversationAddressReassignment
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly ConversationChannelBindings $bindings,
        private readonly ConversationContactKey $keys,
        private readonly ConversationResolver $resolver,
    ) {}

    public function customerPhoneChanged(Customer $customer, ?string $previousPhone, ?string $nextPhone): void
    {
        if (! $this->canonical->enabled()) {
            return;
        }

        $hub = Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->orderBy('id')
            ->first();

        if (! $hub instanceof Conversation) {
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
            $this->releaseEndpointRedirect(ConversationContactSurface::Phone, $prev);
        }

        if ($next !== null && $prev !== $next) {
            // Do not auto-claim a number that already has foreign active ownership.
            $this->resolver->forCustomer($customer);
        }
    }

    public function customerEmailChanged(Customer $customer, ?string $previousEmail, ?string $nextEmail): void
    {
        if (! $this->canonical->enabled()) {
            return;
        }

        $hub = Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->orderBy('id')
            ->first();

        if (! $hub instanceof Conversation) {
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
            $this->releaseEndpointRedirect(ConversationContactSurface::Email, $prev);
        }

        if ($next !== null && $prev !== $next) {
            $this->resolver->forCustomer($customer);
        }
    }

    private function releaseEndpointRedirect(ConversationContactSurface $surface, string $normalizedAddress): void
    {
        $endpoint = Conversation::query()
            ->where('contact_surface', $surface)
            ->where('contact_address', $normalizedAddress)
            ->first();

        if ($endpoint instanceof Conversation && $endpoint->canonical_conversation_id !== null) {
            $this->canonical->clearRedirect($endpoint);
            // Endpoint may again be unmatched authority; restore self-binding if none active.
            if ($this->bindings->activeOwner($surface, $normalizedAddress) === null) {
                $this->bindings->bind($endpoint, $surface, $normalizedAddress, 'release');
            }
        }
    }
}
