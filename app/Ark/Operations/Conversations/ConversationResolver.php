<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversationResolver
{
    public function __construct(
        private readonly ConversationAdoption $adoption,
        private readonly UnambiguousCustomerLookup $customers,
        private readonly ConversationLinker $linker,
        private readonly ConversationCanonical $canonical,
        private readonly ConversationChannelBindings $bindings,
        private readonly ConversationContactKey $keys,
    ) {}

    public function forEmail(string $email): Conversation
    {
        return $this->resolveSurface(ConversationContactSurface::Email, $email);
    }

    public function findForContactKey(ConversationContactSurface $surface, string $contactKey): ?Conversation
    {
        $address = $this->keys->normalize($surface, $contactKey);

        if ($address === null) {
            return null;
        }

        if ($bindingOwner = $this->bindings->activeOwner($surface, $address)) {
            return $bindingOwner;
        }

        $row = Conversation::query()
            ->where('contact_surface', $surface)
            ->where('contact_address', $address)
            ->first();

        return $row instanceof Conversation ? $this->canonical->resolve($row) : null;
    }

    public function forContactKey(ConversationContactSurface $surface, string $contactKey): Conversation
    {
        $address = $this->keys->normalize($surface, $contactKey);

        abort_if($address === null, 422, 'A valid contact key is required for this conversation.');

        return $this->resolveSurface($surface, $address);
    }

    public function findForPhone(?string $phone): ?Conversation
    {
        $address = $this->keys->normalize(ConversationContactSurface::Phone, (string) $phone);
        if ($address === null) {
            return null;
        }

        return $this->findForContactKey(ConversationContactSurface::Phone, $address);
    }

    public function forPhone(?string $phone): Conversation
    {
        return $this->forContactKey(ConversationContactSurface::Phone, (string) $phone);
    }

    /**
     * Canonical conversation for an identified customer. SMS, email, and calls are channels
     * on this conversation, not separate customer threads.
     *
     * Historical contact-keyed rows are redirected (messages preserved in place) and bound.
     */
    public function forCustomer(Customer $customer, ?string $preferredEmail = null): Conversation
    {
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
                    $hub = DatabaseDialect::withSavepoint(function () use ($customer) {
                        return Conversation::query()->firstOrCreate(
                            [
                                'contact_surface' => ConversationContactSurface::Customer,
                                'contact_address' => $this->keys->customerAddress($customer),
                            ],
                            [
                                'status' => ConversationStatus::Open,
                                'customer_id' => $customer->id,
                            ],
                        );
                    });
                } catch (UniqueConstraintViolationException) {
                    $hub = Conversation::query()
                        ->where('contact_surface', ConversationContactSurface::Customer)
                        ->where('contact_address', $this->keys->customerAddress($customer))
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                if ($hub->customer_id === null) {
                    $hub->forceFill(['customer_id' => $customer->id])->save();
                }
            }

            $this->linker->link($hub, $customer);
            $this->bindCustomerCurrentAddresses($hub, $customer, $preferredEmail);
            $this->claimUnambiguousHistoricalEndpoints($customer, $preferredEmail);

            return $this->canonical->resolve($hub->fresh() ?? $hub);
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
        return $this->keys->normalize($surface, $contactKey);
    }

    public function customerAddress(Customer $customer): string
    {
        return $this->keys->customerAddress($customer);
    }

    /**
     * Unified inbound/outbound identity resolution for a surface address.
     */
    private function resolveSurface(ConversationContactSurface $surface, string $contactKey): Conversation
    {
        $address = $this->keys->normalize($surface, $contactKey);
        abort_if($address === null, 422, 'A valid contact key is required for this conversation.');

        if ($bindingOwner = $this->bindings->activeOwner($surface, $address)) {
            return $bindingOwner;
        }

        $customer = match ($surface) {
            ConversationContactSurface::Phone => $this->customers->forPhone($address),
            ConversationContactSurface::Email => $this->customers->forEmail($address),
            default => null,
        };

        if ($customer instanceof Customer) {
            return $this->forCustomer($customer);
        }

        return DB::transaction(function () use ($surface, $address): Conversation {
            $row = Conversation::query()->firstOrCreate(
                [
                    'contact_surface' => $surface,
                    'contact_address' => $address,
                ],
                ['status' => ConversationStatus::Open],
            );

            $authority = $this->canonical->resolve($row);

            if ((int) $authority->id === (int) $row->id
                && in_array($surface, [
                    ConversationContactSurface::Phone,
                    ConversationContactSurface::Email,
                    ConversationContactSurface::Messenger,
                    ConversationContactSurface::Website,
                ], true)) {
                $this->bindings->bind($authority, $surface, $address, 'unmatched');
            }

            return $authority;
        });
    }

    private function bindCustomerCurrentAddresses(
        Conversation $hub,
        Customer $customer,
        ?string $preferredEmail,
    ): void {
        if (filled($customer->phone)) {
            $this->bindings->bind($hub, ConversationContactSurface::Phone, (string) $customer->phone, 'customer');
        }

        if (filled($customer->email)) {
            $this->bindings->bind($hub, ConversationContactSurface::Email, (string) $customer->email, 'customer');
        }

        if (filled($preferredEmail)) {
            $preferred = $this->keys->normalize(ConversationContactSurface::Email, $preferredEmail);
            $owner = $preferred !== null ? $this->customers->forEmail($preferred) : null;
            if ($owner instanceof Customer && (int) $owner->id === (int) $customer->id && $preferred !== null) {
                $this->bindings->bind($hub, ConversationContactSurface::Email, $preferred, 'customer');
            }
        }

        if (filled($customer->messenger_psid)) {
            $messengerKey = $this->keys->messengerAddress(
                (string) ($customer->messenger_page_id ?? ''),
                (string) $customer->messenger_psid,
            ) ?? (string) $customer->messenger_psid;

            $this->bindings->bind(
                $hub,
                ConversationContactSurface::Messenger,
                $messengerKey,
                'customer',
            );
        }
    }

    /**
     * Redirect and bind historical phone/email/Messenger conversations that unambiguously belong
     * to this customer. Messages stay on endpoint storage rows.
     */
    private function claimUnambiguousHistoricalEndpoints(Customer $customer, ?string $preferredEmail): void
    {
        $candidates = collect();

        if (filled($customer->phone)) {
            $candidates->push(
                Conversation::query()
                    ->where('contact_surface', ConversationContactSurface::Phone)
                    ->where('contact_address', $this->keys->normalize(ConversationContactSurface::Phone, (string) $customer->phone))
                    ->first()
            );
        }

        if (filled($customer->email)) {
            $candidates->push(
                Conversation::query()
                    ->where('contact_surface', ConversationContactSurface::Email)
                    ->where('contact_address', $this->keys->normalize(ConversationContactSurface::Email, (string) $customer->email))
                    ->first()
            );
        }

        if (filled($preferredEmail)) {
            $preferred = $this->keys->normalize(ConversationContactSurface::Email, $preferredEmail);
            $owner = $preferred !== null ? $this->customers->forEmail($preferred) : null;
            if ($owner instanceof Customer && (int) $owner->id === (int) $customer->id && $preferred !== null) {
                $candidates->push(
                    Conversation::query()
                        ->where('contact_surface', ConversationContactSurface::Email)
                        ->where('contact_address', $preferred)
                        ->first()
                );
            }
        }

        if (filled($customer->messenger_psid)) {
            $keys = array_values(array_filter([
                $this->keys->messengerAddress(
                    (string) ($customer->messenger_page_id ?? ''),
                    (string) $customer->messenger_psid,
                ),
                $this->keys->normalize(
                    ConversationContactSurface::Messenger,
                    (string) $customer->messenger_psid,
                ),
            ]));

            foreach (array_unique($keys) as $messengerKey) {
                $candidates->push(
                    Conversation::query()
                        ->where('contact_surface', ConversationContactSurface::Messenger)
                        ->where('contact_address', $messengerKey)
                        ->first()
                );
            }
        }

        $candidates = $candidates->merge(
            Conversation::query()
                ->where('customer_id', $customer->id)
                ->whereIn('contact_surface', [
                    ConversationContactSurface::Phone,
                    ConversationContactSurface::Email,
                    ConversationContactSurface::Messenger,
                ])
                ->whereNull('canonical_conversation_id')
                ->get()
        );

        $candidates->filter()
            ->unique('id')
            ->each(function (Conversation $conversation) use ($customer): void {
                if ($this->adoption->canClaim($conversation, $customer)) {
                    $this->adoption->adopt($conversation, $customer);
                }
            });
    }
}
