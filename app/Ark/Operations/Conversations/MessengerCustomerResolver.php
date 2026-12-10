<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\Messenger\MessengerContactAddress;

class MessengerCustomerResolver
{
    /**
     * Match only by Page ID + PSID (or legacy PSID when no page is stored yet).
     * Never match by display name.
     */
    public function forPsid(string $psid, ?string $pageId = null): ?Customer
    {
        $address = MessengerContactAddress::fromParts((string) $pageId, $psid);
        $normalizedPsid = trim($psid);

        if ($normalizedPsid === '') {
            return null;
        }

        if ($address instanceof MessengerContactAddress) {
            $exact = Customer::query()
                ->where('messenger_page_id', $address->pageId)
                ->where('messenger_psid', $address->psid)
                ->first();

            if ($exact instanceof Customer) {
                return $exact;
            }

            // Legacy: PSID stamped without a page, only while that page is the active claimer.
            return Customer::query()
                ->whereNull('messenger_page_id')
                ->where('messenger_psid', $address->psid)
                ->first();
        }

        return Customer::query()
            ->where('messenger_psid', $normalizedPsid)
            ->first();
    }
}
