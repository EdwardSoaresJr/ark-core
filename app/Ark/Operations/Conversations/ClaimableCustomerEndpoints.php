<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use Illuminate\Support\Collection;

/**
 * Read-only preview of contact-keyed endpoints ConversationResolver::forCustomer would
 * attempt to claim (via ConversationAdoption::canClaim). Performs no writes.
 */
final class ClaimableCustomerEndpoints
{
    public function __construct(
        private readonly ConversationResolver $resolver,
        private readonly ConversationAdoption $adoption,
    ) {}

    /**
     * @return Collection<int, Conversation>
     */
    public function forCustomer(Customer $customer): Collection
    {
        $candidates = collect();

        if (filled($customer->phone)) {
            $candidates->push($this->resolver->findForContactKey(
                ConversationContactSurface::Phone,
                (string) $customer->phone,
            ));
        }

        if (filled($customer->email)) {
            $candidates->push($this->resolver->findForContactKey(
                ConversationContactSurface::Email,
                (string) $customer->email,
            ));
        }

        return $candidates
            ->filter()
            ->unique('id')
            ->filter(fn (Conversation $conversation): bool => $this->adoption->canClaim($conversation, $customer))
            ->values();
    }
}
