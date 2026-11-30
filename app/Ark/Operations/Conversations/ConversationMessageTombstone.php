<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;

final class ConversationMessageTombstone
{
    /**
     * @return array{
     *     is_deleted: bool,
     *     is_purged: bool,
     *     label: string,
     *     show_reason: bool,
     *     reason: string|null,
     *     can_restore: bool,
     *     can_request_purge: bool,
     * }
     */
    public static function present(ConversationMessage $message, ?User $viewer): array
    {
        $deleted = $message->deleted_at !== null;
        $purged = $message->purged_at !== null;

        if (! $deleted && ! $purged) {
            return [
                'is_deleted' => false,
                'is_purged' => false,
                'label' => '',
                'show_reason' => false,
                'reason' => null,
                'can_restore' => false,
                'can_request_purge' => false,
            ];
        }

        $canView = $viewer !== null && $viewer->can(ArkCapability::CommunicationsViewDeleted->value);
        $when = ($message->purged_at ?? $message->deleted_at)
            ?->timezone(config('app.display_timezone'))
            ?->format('M j, g:i A');

        $actorName = null;
        if ($canView) {
            $message->loadMissing(['deletedBy:id,name']);
            $actorName = $message->deletedBy?->name;
        }

        if ($purged) {
            $label = $canView && filled($actorName)
                ? 'Message permanently deleted · '.$when
                : 'Message permanently deleted';
        } else {
            $label = $canView && filled($actorName)
                ? 'Message deleted by '.$actorName.($when ? ' · '.$when : '')
                : 'Message deleted';
        }

        return [
            'is_deleted' => true,
            'is_purged' => $purged,
            'label' => $label,
            'show_reason' => $canView && filled($message->deletion_reason),
            'reason' => $canView ? $message->deletion_reason : null,
            'can_restore' => $deleted && ! $purged
                && $viewer !== null
                && $viewer->can(ArkCapability::CommunicationsRestoreDeleted->value),
            'can_request_purge' => $deleted && ! $purged
                && $viewer !== null
                && $viewer->can(ArkCapability::CommunicationsRequestPurge->value),
        ];
    }
}
