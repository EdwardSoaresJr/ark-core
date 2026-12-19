<?php

namespace App\Ark\Operations\Communications;

/**
 * A communication channel, independent of the provider that carries it.
 * SMS is a channel; a Twilio or shop-owned account is a provider.
 */
interface CommunicationChannelAdapter
{
    public function id(): string;

    public function label(): string;

    public function surfaceChannel(): ?CommunicationsSurfaceChannel;

    public function capabilities(): CommunicationChannelCapabilities;

    public function available(): bool;
}
