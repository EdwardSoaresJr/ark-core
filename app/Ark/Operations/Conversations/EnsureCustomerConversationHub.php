<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;

/**
 * Lifecycle write: ensure the customer hub exists so Email compose can resolve without
 * Inbox-read mutations. Idempotent via ConversationResolver::forCustomer.
 */
final class EnsureCustomerConversationHub
{
    private bool $provisioning = false;

    public function __construct(
        private readonly ConversationResolver $resolver,
    ) {}

    public static function emailIsEligible(?string $email): bool
    {
        $normalized = strtolower(trim((string) $email));

        return $normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * After a customer is linked to a phone conversation, provision the hub when they
     * already have an eligible email (the reported missing-hub Email defect).
     */
    public function afterCustomerLinkedToPhone(Conversation $conversation, Customer $customer): ?Conversation
    {
        if ($conversation->contact_surface !== ConversationContactSurface::Phone) {
            return null;
        }

        if (! self::emailIsEligible($customer->email)) {
            return null;
        }

        return $this->provision($customer);
    }

    /**
     * When an established customer gains or changes to a valid email, ensure the hub exists
     * (and claim an unambiguous current-email endpoint when present).
     */
    public function whenEligibleEmailPresent(Customer $customer): ?Conversation
    {
        if (! self::emailIsEligible($customer->email)) {
            return null;
        }

        return $this->provision($customer, skipIfHubExists: false);
    }

    private function provision(Customer $customer, bool $skipIfHubExists = true): ?Conversation
    {
        if ($this->provisioning) {
            return null;
        }

        if ($skipIfHubExists && $this->hubExists($customer)) {
            return Conversation::query()
                ->where('contact_surface', ConversationContactSurface::Customer)
                ->where(function ($query) use ($customer): void {
                    $query->where('customer_id', $customer->id)
                        ->orWhere('contact_address', 'customer:'.$customer->id);
                })
                ->orderBy('id')
                ->first();
        }

        $this->provisioning = true;
        try {
            return $this->resolver->forCustomer($customer);
        } finally {
            $this->provisioning = false;
        }
    }

    private function hubExists(Customer $customer): bool
    {
        return Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->where(function ($query) use ($customer): void {
                $query->where('customer_id', $customer->id)
                    ->orWhere('contact_address', 'customer:'.$customer->id);
            })
            ->exists();
    }
}
