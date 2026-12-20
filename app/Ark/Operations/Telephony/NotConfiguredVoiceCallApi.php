<?php

namespace App\Ark\Operations\Telephony;

use DateTimeInterface;

final class NotConfiguredVoiceCallApi implements VoiceCallApi
{
    public function configured(): bool
    {
        return false;
    }

    public function createOutboundCall(
        string $from,
        string $to,
        string $twimlUrl,
        string $statusCallbackUrl,
        ?int $timeout = null,
    ): ?string {
        return null;
    }

    public function redirectCall(string $callSid, string $twimlUrl): bool
    {
        return false;
    }

    public function listRecordingsSince(DateTimeInterface $since): array
    {
        return [];
    }

    public function hangup(string $callSid): void
    {
    }
}
