<?php

namespace App\Ark\Operations\Messaging;

use App\Ark\Operations\Conversations\ConversationMessage;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Durable outbound SMS lifecycle. The local intent and idempotency key exist
 * before the provider is called. An unknown outcome is not resent automatically.
 */
final class OutboundSmsLifecycle
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const UNKNOWN = 'unknown';

    /**
     * @param  callable(): ConversationMessage  $recordPending
     * @param  callable(ConversationMessage): void  $afterAccepted
     * @return array{message: ConversationMessage, provider_message_sid: string, replayed: bool}
     */
    public function deliver(
        string $idempotencyKey,
        callable $recordPending,
        callable $send,
        callable $afterAccepted,
    ): array {
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '') {
            throw new RuntimeException('Outbound SMS requires a stable idempotency key.');
        }

        return Cache::lock('outbound-sms:'.$idempotencyKey, 30)->block(10, function () use ($idempotencyKey, $recordPending, $send, $afterAccepted): array {
            $existing = $this->find($idempotencyKey);
            if ($existing instanceof ConversationMessage) {
                $status = $this->status($existing);
                if (in_array($status, [self::PENDING, self::UNKNOWN], true)) {
                    return [
                        'message' => $existing,
                        'provider_message_sid' => (string) ($existing->metadata['twilio_message_sid'] ?? ''),
                        'replayed' => true,
                    ];
                }
                if (in_array($status, [self::ACCEPTED, self::DELIVERED, 'queued', 'sent', 'demo_simulated'], true)
                    || filled($existing->metadata['twilio_message_sid'] ?? null)) {
                    return [
                        'message' => $existing,
                        'provider_message_sid' => (string) ($existing->metadata['twilio_message_sid'] ?? ''),
                        'replayed' => true,
                    ];
                }
            }

            $message = $existing instanceof ConversationMessage ? $existing : $recordPending();
            $this->writeStatus($message, self::PENDING, ['idempotency_key' => $idempotencyKey]);

            try {
                $result = $send();
            } catch (Throwable $exception) {
                $this->writeStatus($message, $this->failureStatus($exception), [
                    'delivery_error' => $exception->getMessage(),
                ]);
                throw $exception;
            }

            if (! $result instanceof OutboundSmsResult || trim($result->messageId) === '') {
                $this->writeStatus($message, self::UNKNOWN, [
                    'delivery_error' => 'Provider response did not include a message id.',
                ]);

                throw new RuntimeException('Outbound SMS outcome is unknown.');
            }

            $accepted = strtolower(trim($result->status)) ?: self::ACCEPTED;
            $this->writeStatus($message, in_array($accepted, ['queued', 'sent', 'accepted', 'demo_simulated'], true) ? $accepted : self::ACCEPTED, [
                'twilio_message_sid' => $result->messageId,
                'provider_message_id' => $result->messageId,
            ]);
            $message = $message->fresh() ?? $message;
            $afterAccepted($message);

            return [
                'message' => $message,
                'provider_message_sid' => $result->messageId,
                'replayed' => false,
            ];
        });
    }

    public function operationKey(?string $callerKey, string $fallbackPrefix = ''): string
    {
        $callerKey = trim((string) $callerKey);
        if ($callerKey === '') {
            throw new RuntimeException('Outbound SMS requires a stable idempotency key.');
        }

        return $callerKey;
    }

    public static function coreRecordsOutbound(): bool
    {
        return true;
    }

    private function find(string $idempotencyKey): ?ConversationMessage
    {
        return ConversationMessage::query()
            ->where('metadata->idempotency_key', $idempotencyKey)
            ->orderBy('id')
            ->first();
    }

    private function status(ConversationMessage $message): string
    {
        return strtolower(trim((string) ($message->metadata['delivery_status'] ?? $message->metadata['delivery'] ?? '')));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function writeStatus(ConversationMessage $message, string $status, array $extra = []): void
    {
        $metadata = array_merge($message->metadata ?? [], $extra, [
            'delivery_status' => $status,
            'delivery' => $status,
        ]);
        $message->forceFill(['metadata' => $metadata])->saveQuietly();
        $message->refresh();
    }

    private function failureStatus(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'timed out')
            || str_contains($message, 'timeout')
            || str_contains($message, 'connection reset')
            || str_contains($message, 'unknown')) {
            return self::UNKNOWN;
        }

        return self::FAILED;
    }
}
