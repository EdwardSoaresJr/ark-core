<?php

namespace App\Ark\Operations\Communications;

use Closure;

final class CallableCommunicationProvider implements CommunicationProvider
{
    /**
     * @param  Closure(): bool  $configured
     */
    public function __construct(
        private readonly string $id,
        private readonly string $channelId,
        private readonly bool $managed,
        private readonly Closure $configured,
    ) {}

    public function id(): string
    {
        return $this->id;
    }

    public function channelId(): string
    {
        return $this->channelId;
    }

    public function configured(): bool
    {
        return (bool) ($this->configured)();
    }

    public function managed(): bool
    {
        return $this->managed;
    }
}
