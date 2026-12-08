<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use Illuminate\Support\Str;

/** Shared contact-key normalization for resolver and channel bindings. */
final class ConversationContactKey
{
    public function normalize(ConversationContactSurface $surface, string $contactKey): ?string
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
}
