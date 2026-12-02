<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use Illuminate\Support\Str;

class ConversationResolver
{
    public function __construct(
        private readonly ConversationAdoption $adoption,
        private readonly UnambiguousCustomerLookup $customers,
        private readonly ConversationLinker $linker,
    ) {}

    public function forEmail(string $email): Conversation
    {
        $customer = $this->customers->forEmail($email);

        if ($customer instanceof Customer) {
            return $this->forCustomer($customer);
        }

        return $this->forContactKey(ConversationContactSurface::Email, $email);
    }

    public function findForContactKey(ConversationContactSurface $surface, string $contactKey): ?Conversation
    {
        $address = $this->normalizeContactKey($surface, $contactKey);

        if ($address === null) {
            return null;
        }

        return Conversation::query()
            ->where('contact_surface', $surface)
            ->where('contact_address', $address)
            ->first();
    }

    public function forContactKey(ConversationContactSurface $surface, string $contactKey): Conversation
    {
        $address = $this->normalizeContactKey($surface, $contactKey);

        abort_if($address === null, 422, 'A valid contact key is required for this conversation.');

        $customer = match ($surface) {
            ConversationContactSurface::Phone => $this->customers->forPhone($address),
            ConversationContactSurface::Email => $this->customers->forEmail($address),
            default => null,
        };

        // Identified customers use the customer hub; do not open a parallel contact-keyed thread.
        if ($customer instanceof Customer) {
            return $this->forCustomer($customer);
        }

        return Conversation::query()->firstOrCreate(
            [
                'contact_surface' => $surface,
                'contact_address' => $address,
            ],
            ['status' => ConversationStatus::Open],
        );
    }

    public function findForPhone(?string $phone): ?Conversation
    {
        $customer = $this->customers->forPhone($phone);

        if ($customer instanceof Customer) {
            return Conversation::query()
                ->where('customer_id', $customer->id)
                ->where('contact_surface', ConversationContactSurface::Customer)
                ->first()
                ?? $this->findForContactKey(ConversationContactSurface::Phone, (string) $phone);
        }

        return $this->findForContactKey(ConversationContactSurface::Phone, (string) $phone);
    }

    public function forPhone(?string $phone): Conversation
    {
        $customer = $this->customers->forPhone($phone);

        if ($customer instanceof Customer) {
            return $this->forCustomer($customer);
        }

        return $this->forContactKey(ConversationContactSurface::Phone, (string) $phone);
    }

    /**
     * Canonical conversation for an identified customer. SMS, email, and calls are channels
     * on this conversation, not separate customer threads.
     */
    public function forCustomer(Customer $customer, ?string $preferredEmail = null): Conversation
    {
        $existing = Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->orderBy('id')
            ->first();

        if ($existing instanceof Conversation) {
            $this->linker->link($existing, $customer);

            return $existing;
        }

        // Prefer adopting an unambiguous single contact-keyed row already stamped or linked.
        $adopted = $this->findAdoptableEndpoint($customer, $preferredEmail);

        if ($adopted instanceof Conversation) {
            $adopted = $this->adoption->adopt($adopted, $customer);

            if ($adopted->contact_surface !== ConversationContactSurface::Customer) {
                return $this->promoteToCustomerSurface($adopted, $customer);
            }

            return $adopted;
        }

        $conversation = Conversation::query()->firstOrCreate(
            [
                'contact_surface' => ConversationContactSurface::Customer,
                'contact_address' => $this->customerAddress($customer),
            ],
            [
                'status' => ConversationStatus::Open,
                'customer_id' => $customer->id,
            ],
        );

        if ($conversation->customer_id === null) {
            $conversation->forceFill(['customer_id' => $customer->id])->save();
        }

        $this->linker->link($conversation, $customer);

        return $conversation;
    }

    public function forWebsiteLead(?string $phone, ?string $websiteContactKey = null): Conversation
    {
        $customer = $this->customers->forPhone($phone);

        if ($customer instanceof Customer) {
            return $this->forCustomer($customer);
        }

        if (filled($phone)) {
            return $this->forContactKey(ConversationContactSurface::Phone, $phone);
        }

        $key = filled($websiteContactKey) ? $websiteContactKey : Str::uuid()->toString();

        return $this->forContactKey(ConversationContactSurface::Website, $key);
    }

    public function normalizeContactKey(ConversationContactSurface $surface, string $contactKey): ?string
    {
        return match ($surface) {
            ConversationContactSurface::Phone => PhoneNumber::normalize($contactKey),
            ConversationContactSurface::Email => Str::lower(trim($contactKey)) ?: null,
            ConversationContactSurface::Website => trim($contactKey) !== '' ? trim($contactKey) : null,
            ConversationContactSurface::Messenger => trim($contactKey) !== '' ? trim($contactKey) : null,
            ConversationContactSurface::Customer => $this->normalizeCustomerAddress($contactKey),
        };
    }

    public function customerAddress(Customer $customer): string
    {
        return 'customer:'.$customer->id;
    }

    private function normalizeCustomerAddress(string $contactKey): ?string
    {
        $trimmed = trim($contactKey);

        if (preg_match('/^customer:(\d+)$/', $trimmed, $matches) !== 1) {
            return null;
        }

        return 'customer:'.$matches[1];
    }

    private function findAdoptableEndpoint(Customer $customer, ?string $preferredEmail): ?Conversation
    {
        $owned = Conversation::query()
            ->where('customer_id', $customer->id)
            ->orderByRaw("contact_surface = 'customer' desc")
            ->orderBy('id')
            ->first();

        if ($owned instanceof Conversation) {
            return $owned;
        }

        $candidates = collect();

        if (filled($preferredEmail)) {
            $email = $this->normalizeContactKey(ConversationContactSurface::Email, $preferredEmail);
            if ($email !== null) {
                $candidates->push($this->findForContactKey(ConversationContactSurface::Email, $email));
            }
        }

        if (filled($customer->phone)) {
            $candidates->push($this->findForContactKey(ConversationContactSurface::Phone, (string) $customer->phone));
        }

        if (filled($customer->email)) {
            $candidates->push($this->findForContactKey(ConversationContactSurface::Email, (string) $customer->email));
        }

        return $candidates->filter()->unique('id')->first(
            fn (Conversation $conversation): bool => $conversation->customer_id === null
                || (int) $conversation->customer_id === (int) $customer->id
        );
    }

    /**
     * Move an identified contact-keyed conversation onto the customer surface without
     * deleting history. Messages stay on the same conversation row (surface/address update).
     */
    private function promoteToCustomerSurface(Conversation $conversation, Customer $customer): Conversation
    {
        $address = $this->customerAddress($customer);
        $conflict = Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->where('contact_address', $address)
            ->where('id', '!=', $conversation->id)
            ->first();

        if ($conflict instanceof Conversation) {
            $this->adoption->adopt($conflict, $customer);

            return $conflict;
        }

        $conversation->forceFill([
            'contact_surface' => ConversationContactSurface::Customer,
            'contact_address' => $address,
            'customer_id' => $customer->id,
        ])->save();

        $this->linker->link($conversation, $customer);

        return $conversation->fresh() ?? $conversation;
    }
}
