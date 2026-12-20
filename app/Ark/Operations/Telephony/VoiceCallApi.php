<?php

namespace App\Ark\Operations\Telephony;

use DateTimeInterface;

/**
 * Provider-neutral voice call port. Core's implementation places no calls.
 * A host application may bind a provider adapter.
 */
interface VoiceCallApi
{
    public function configured(): bool;

    public function createOutboundCall(
        string $from,
        string $to,
        string $twimlUrl,
        string $statusCallbackUrl,
        ?int $timeout = null,
    ): ?string;

    public function redirectCall(string $callSid, string $twimlUrl): bool;

    /**
     * @return list<array{sid: string, call_sid: string, duration: int, url: string, status: string}>
     */
    public function listRecordingsSince(DateTimeInterface $since): array;

    public function hangup(string $callSid): void;
}
