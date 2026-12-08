<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Staff @mentions on internal notes. Mentions are in-app only and never leave the shop.
 */
final class ConversationMentionService
{
    public function __construct(
        private readonly ConversationCollaborationAccess $access,
        private readonly ConversationCollaborationAudit $audit,
        private readonly StaffNotifier $notifier,
        private readonly ConversationCanonical $canonical,
    ) {}

    /**
     * Requested ids narrowed to active staff who can collaborate. The author is never mentioned.
     *
     * @param  array<int, mixed>  $requestedIds
     * @return Collection<int, User>
     */
    public function resolveMentionedUsers(User $actor, array $requestedIds): Collection
    {
        $ids = collect($requestedIds)
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === (int) $actor->id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $ids)
            ->get()
            ->filter(fn (User $user): bool => $this->access->canCollaborate($user))
            ->values();
    }

    /**
     * @param  Collection<int, User>  $mentioned
     */
    public function recordForNote(
        Conversation $conversation,
        ConversationMessage $message,
        User $actor,
        Collection $mentioned,
    ): void {
        $authority = $this->canonical->resolve($conversation);
        $excerpt = Str::limit(trim((string) $message->body), 140);
        $notified = [];

        foreach ($mentioned as $user) {
            $mention = ConversationNoteMention::query()->firstOrCreate(
                [
                    'conversation_message_id' => $message->id,
                    'mentioned_user_id' => $user->id,
                ],
                ['created_by_user_id' => $actor->id],
            );

            if ($mention->wasRecentlyCreated) {
                $this->audit->record($authority, 'mentioned', $actor, $mention, [
                    'mentioned_user_id' => $user->id,
                    'message_id' => $message->id,
                ]);
            }

            $this->includeStaff($authority, $user, $actor);

            $this->notifier->notifyOnce(
                $user,
                'mention',
                $actor->name.' mentioned you',
                $excerpt,
                $authority,
                $mention,
                'mention:'.$message->id.':'.$user->id,
            );
            $notified[] = (int) $user->id;
        }

        $this->notifyReplyRecipients($authority, $message, $actor, $excerpt, $notified);
    }

    public function includeStaff(Conversation $conversation, User $user, ?User $actor): ConversationCollaborator
    {
        $authority = $this->canonical->resolve($conversation);

        $collaborator = ConversationCollaborator::query()->firstOrNew([
            'conversation_id' => $authority->id,
            'user_id' => $user->id,
        ]);
        $changed = ! $collaborator->exists || $collaborator->revoked_at !== null;

        $collaborator->included_by_user_id = $actor?->id ?? $collaborator->included_by_user_id;
        $collaborator->revoked_at = null;
        $collaborator->save();

        if ($changed) {
            $this->audit->record($authority, 'staff_included', $actor, $collaborator, [
                'user_id' => $user->id,
            ]);
        }

        return $collaborator;
    }

    /**
     * Revokes a staff inclusion. Returns false when the user had no active inclusion.
     */
    public function revokeStaff(Conversation $conversation, User $user, ?User $actor): bool
    {
        $authority = $this->canonical->resolve($conversation);

        $collaborator = ConversationCollaborator::query()
            ->where('conversation_id', $authority->id)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->first();

        if ($collaborator === null) {
            return false;
        }

        $collaborator->forceFill(['revoked_at' => now()])->save();
        $this->audit->record($authority, 'staff_removed', $actor, $collaborator, [
            'user_id' => $user->id,
        ]);

        return true;
    }

    /**
     * Owner and earlier note authors hear about a new internal note once. A reader with an unread
     * reply notice for this conversation is not notified again until they open it.
     *
     * @param  list<int>  $alreadyNotified
     */
    private function notifyReplyRecipients(
        Conversation $conversation,
        ConversationMessage $message,
        User $actor,
        string $excerpt,
        array $alreadyNotified,
    ): void {
        $authority = $this->canonical->resolve($conversation);

        $recipientIds = ConversationCollaborationEvent::query()
            ->where('conversation_id', $authority->id)
            ->where('event_type', 'internal_note')
            ->whereNotNull('actor_user_id')
            ->pluck('actor_user_id')
            ->push($authority->owned_by_user_id)
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->reject(fn (int $id): bool => $id === (int) $actor->id || in_array($id, $alreadyNotified, true));

        foreach (User::query()->whereIn('id', $recipientIds)->get() as $recipient) {
            if (! $this->access->canViewConversation($recipient, $authority)) {
                continue;
            }

            $hasUnread = StaffNotification::query()
                ->where('user_id', $recipient->id)
                ->where('conversation_id', $authority->id)
                ->where('kind', 'internal_reply')
                ->whereNull('read_at')
                ->exists();

            if ($hasUnread) {
                continue;
            }

            $this->notifier->notifyOnce(
                $recipient,
                'internal_reply',
                $actor->name.' added an internal note',
                $excerpt,
                $authority,
                $message,
                'internal_reply:'.$message->id.':'.$recipient->id,
            );
        }
    }
}
