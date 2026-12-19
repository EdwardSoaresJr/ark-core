<?php

namespace App\Ark\Operations\Communications;

/**
 * A provider bound to one channel. Credentials stay with the host that owns
 * the account; this contract only reports identity and configuration.
 */
interface CommunicationProvider
{
    public function id(): string;

    public function channelId(): string;

    public function configured(): bool;

    /**
     * True when a hosted service owns the account. Standalone Core adapters
     * and shop-owned accounts report false.
     */
    public function managed(): bool;
}
