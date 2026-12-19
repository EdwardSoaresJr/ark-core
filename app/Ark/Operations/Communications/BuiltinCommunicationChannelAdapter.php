<?php

namespace App\Ark\Operations\Communications;

use Closure;

final class BuiltinCommunicationChannelAdapter implements CommunicationChannelAdapter
{
    /**
     * @param  Closure(): bool  $available
     */
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly ?CommunicationsSurfaceChannel $surfaceChannel,
        private readonly CommunicationChannelCapabilities $capabilities,
        private readonly Closure $available,
    ) {}

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function surfaceChannel(): ?CommunicationsSurfaceChannel
    {
        return $this->surfaceChannel;
    }

    public function capabilities(): CommunicationChannelCapabilities
    {
        return $this->capabilities;
    }

    public function available(): bool
    {
        return (bool) ($this->available)();
    }
}
