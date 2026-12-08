<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationNoteMention;
use App\Ark\Operations\Conversations\StaffNotification;
use App\Models\User;

/**
 * Durable Inbox deep links for staff notifications.
 * Always resolves to the canonical conversation authority (never a redirected endpoint id).
 */
final class StaffNotificationDeepLink
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly ConversationCollaborationAccess $access,
    ) {}

    public function forNotification(StaffNotification $notification, User $viewer): ?string
    {
        if ($notification->conversation_id === null) {
            return null;
        }

        $authority = $this->canonical->resolveId((int) $notification->conversation_id);
        if ($authority === null || ! $this->access->canViewConversation($viewer, $authority)) {
            return null;
        }

        $params = ['conversation' => $authority->id];
        $messageId = $this->messageIdForNotification($notification);
        if ($messageId !== null) {
            $params['message'] = $messageId;
        }

        return $this->access->hasFullInbox($viewer)
            ? CommunicationsInbox::url($params)
            : route('operations.communications.involved', $params);
    }

    private function messageIdForNotification(StaffNotification $notification): ?int
    {
        if (! filled($notification->subject_type) || (int) $notification->subject_id <= 0) {
            return null;
        }

        $subjectType = (string) $notification->subject_type;
        $subjectId = (int) $notification->subject_id;

        if ($subjectType === ConversationMessage::class
            || $subjectType === (new ConversationMessage)->getMorphClass()) {
            return $subjectId;
        }

        if ($subjectType === ConversationNoteMention::class
            || $subjectType === (new ConversationNoteMention)->getMorphClass()) {
            $mention = ConversationNoteMention::query()->find($subjectId);

            return $mention !== null ? (int) $mention->conversation_message_id : null;
        }

        return null;
    }
}