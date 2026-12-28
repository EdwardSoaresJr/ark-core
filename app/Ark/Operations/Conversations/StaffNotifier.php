<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * In-app staff notifications only. No SMS, email, or push delivery.
 */
final class StaffNotifier
{
    /**
     * Idempotent on $dedupeKey: a retry returns null instead of notifying twice.
     */
    public function notifyOnce(
        User $user,
        string $kind,
        string $title,
        ?string $body,
        ?Conversation $conversation,
        ?Model $subject,
        string $dedupeKey,
    ): ?StaffNotification {
        if (! in_array($kind, StaffNotification::KINDS, true)) {
            throw new \InvalidArgumentException("Unknown staff notification kind [{$kind}].");
        }

        if (StaffNotification::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }

        $canonicalId = $conversation !== null
            ? app(ConversationCanonical::class)->resolve($conversation)->id
            : null;

        try {
            return DatabaseDialect::withSavepoint(function () use ($user, $kind, $canonicalId, $subject, $title, $body, $dedupeKey) {
                return StaffNotification::query()->create([
                    'user_id' => $user->id,
                    'kind' => $kind,
                    'conversation_id' => $canonicalId,
                    'subject_type' => $subject?->getMorphClass(),
                    'subject_id' => $subject?->getKey(),
                    'title' => $title,
                    'body' => $body === null ? null : mb_substr($body, 0, 500),
                    'dedupe_key' => $dedupeKey,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function unreadCount(User $user): int
    {
        return StaffNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();
    }
}
