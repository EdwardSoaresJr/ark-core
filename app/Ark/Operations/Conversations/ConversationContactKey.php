<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\Messenger\MessengerContactAddress;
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
            ConversationContactSurface::Messenger => $this->normalizeMessengerAddress($contactKey),
            ConversationContactSurface::Customer => $this->normalizeCustomerAddress($contactKey),
        };
    }

    /**
     * Canonical Messenger address is "{pageId}:{psid}". Bare PSIDs remain valid
     * for historical rows until they are rewritten on next claim/inbound.
     */
    public function messengerAddress(string $pageId, string $psid): ?string
    {
        return MessengerContactAddress::fromParts($pageId, $psid)?->encoded();
    }

    private function normalizeMessengerAddress(string $contactKey): ?string
    {
        $trimmed = trim($contactKey);
        if ($trimmed === '') {
            return null;
        }

        $parsed = MessengerContactAddress::parse($trimmed);
        if ($parsed instanceof MessengerContactAddress) {
            return $parsed->encoded();
        }

        // Legacy bare PSID — preserve as-is so existing threads still resolve.
        return $trimmed;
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
