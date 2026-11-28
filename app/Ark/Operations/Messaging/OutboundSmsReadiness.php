<?php

namespace App\Ark\Operations\Messaging;

use App\Ark\Platform\Communications\ManagedCommunicationsGate;

/**
 * Whether this shop can send SMS/MMS through an authorized transport.
 *
 * Core Twilio env credentials alone are not the shop UI gate: managed Platform send
 * and a configured OutboundSmsTransport both count as ready.
 */
final class OutboundSmsReadiness
{
    public static function ready(): bool
    {
        if (ManagedCommunicationsGate::platformSend()) {
            return true;
        }

        try {
            return app(OutboundSmsTransport::class)->isConfigured();
        } catch (\Throwable) {
            return false;
        }
    }
}
