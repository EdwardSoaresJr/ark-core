<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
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
     *
     * Historical contact-keyed rows that unambiguously belong to the customer are stamped and
     * linked in place (surface preserved) so messages stay discoverable without destructive merges.
     */
    public function forCustomer(Customer $customer, ?string $preferredEmail = null): Conversation
    {
        // Attempts > 1: concurrent hub creators can deadlock on firstOrCreate + claim locks;
        // MySQL retries via Laravel's transaction helper. Customer row lock serializes creators
        // for the same customer (empty hub lockForUpdate does not reserve a gap).
        return DB::transaction(function () use ($customer, $preferredEmail): Conversation {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $hub = Conversation::query()
                ->where('customer_id', $customer->id)
                ->where('contact_surface', ConversationContactSurface::Customer)
                ->lockForUpdate()
                ->orderBy('id')
                ->first();

            if (! $hub instanceof Conversation) {
                try {
                    $hub = Conversation::query()->firstOrCreate(
                        [
                            'contact_surface' => ConversationContactSurface::Customer,
                            'contact_address' => $this->customerAddress($customer),
                        ],
                        [
                            'status' => ConversationStatus::Open,
                            'customer_id' => $customer->id,
                        ],
                    );
                } catch (UniqueConstraintViolationException) {
                    $hub = Conversation::query()
                        ->where('contact_surface', ConversationContactSurface::Customer)
                        ->where('contact_address', $this->customerAddress($customer))
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                if ($hub->customer_id === null) {
                    $hub->forceFill(['customer_id' => $customer->id])->save();
                }
            }

            $this->linker->link($hub, $customer);
            $this->claimUnambiguousHistoricalEndpoints($customer, $preferredEmail);

            return $hub->fresh() ?? $hub;
        }, 5);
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

    /**
     * Stamp and link historical phone/email conversations that unambiguously belong to this
     * customer. Surfaces stay intact so history remains addressable; no promote/merge.
     */
    private function claimUnambiguousHistoricalEndpoints(Customer $customer, ?string $preferredEmail): void
    {
        $candidates = collect();

        if (filled($customer->phone)) {
            $candidates->push($this->findForContactKey(ConversationContactSurface::Phone, (string) $customer->phone));
        }

        if (filled($customer->email)) {
            $candidates->push($this->findForContactKey(ConversationContactSurface::Email, (string) $customer->email));
        }

        if (filled($preferredEmail)) {
            $preferred = $this->normalizeContactKey(ConversationContactSurface::Email, $preferredEmail);
            $owner = $preferred !== null ? $this->customers->forEmail($preferred) : null;
            // Preferred email is only claimable when it unambiguously resolves to this customer.
            if ($owner instanceof Customer && (int) $owner->id === (int) $customer->id) {
                $candidates->push($this->findForContactKey(ConversationContactSurface::Email, $preferred));
            }
        }

        $candidates->filter()
            ->unique('id')
            ->each(function (Conversation $conversation) use ($customer): void {
                if ($this->adoption->canClaim($conversation, $customer)) {
                    $this->adoption->adopt($conversation, $customer);
                }
            });
    }
}
