<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only record of collaboration actions on a conversation. Never records page views.
 */
final class ConversationCollaborationAudit
{
    public const EVENTS = [
        'assigned',
        'unassigned',
        'internal_note',
        'mentioned',
        'staff_included',
        'staff_removed',
        'follow_up_created',
        'follow_up_reassigned',
        'follow_up_completed',
        'follow_up_cancelled',
        'resolved',
        'reopened',
        'archived',
        'restored_from_archive',
        'auto_reopened',
        'marked_spam',
        'restored_from_spam',
        'shop_pinned',
        'shop_unpinned',
        'directory_linked',
        'directory_unlinked',
    ];

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function record(
        Conversation $conversation,
        string $eventType,
        ?User $actor = null,
        ?Model $subject = null,
        ?array $payload = null,
    ): ConversationCollaborationEvent {
        if (! in_array($eventType, self::EVENTS, true)) {
            throw new \InvalidArgumentException("Unknown collaboration event [{$eventType}].");
        }

        return ConversationCollaborationEvent::query()->create([
            'conversation_id' => $conversation->id,
            'event_type' => $eventType,
            'actor_user_id' => $actor?->id,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'payload' => $payload,
        ]);
    }
}
