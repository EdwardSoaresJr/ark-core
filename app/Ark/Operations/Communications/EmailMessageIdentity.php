<?php

namespace App\Ark\Operations\Communications;

/**
 * Canonical email identity metadata.
 * New writes store email_message_id. Historical message_id remains readable.
 */
final class EmailMessageIdentity
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public static function id(?array $metadata): ?string
    {
        foreach (['email_message_id', 'message_id'] as $key) {
            $value = trim((string) ($metadata[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array{email_message_id: string, message_id: string}
     */
    public static function write(string $messageId): array
    {
        $messageId = trim($messageId);

        return [
            'email_message_id' => $messageId,
            'message_id' => $messageId,
        ];
    }
}
