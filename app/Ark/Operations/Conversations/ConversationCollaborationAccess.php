<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who may see and annotate a conversation as staff collaboration.
 *
 * Knowing a conversation id is never authorization: every read and write path asks this service.
 *
 * Durable involvement sources (a user without OperationsAccess sees the conversation while ANY holds):
 *  - they own the conversation;
 *  - they are the assignee of a pending follow-up on it;
 *  - they are a non-revoked ConversationCollaborator;
 *  - they are the technician currently assigned to a linked repair order.
 *
 * A historical @mention does NOT grant access by itself. Mentioning someone goes through
 * ConversationMentionService, which includes the user as a collaborator; that inclusion is the durable
 * path and lasts until a manager explicitly revokes it. Revoking removes access unless another source
 * above still applies. ConversationNoteMention rows are history only.
 */
final class ConversationCollaborationAccess
{
    public function canCollaborate(User $user): bool
    {
        return $user->isActive()
            && ($user->can(ArkCapability::CommunicationsCollaborate->value)
                || $user->can(ArkCapability::OperationsAccess->value));
    }

    public function hasFullInbox(User $user): bool
    {
        return $user->isActive() && $user->can(ArkCapability::OperationsAccess->value);
    }

    public function canViewConversation(User $user, Conversation $conversation): bool
    {
        if ($this->hasFullInbox($user)) {
            return true;
        }

        return $user->isActive()
            && $user->can(ArkCapability::CommunicationsCollaborate->value)
            && $this->isInvolved($user, $conversation);
    }

    public function canRecordInternalNote(User $user, Conversation $conversation): bool
    {
        return $this->canCollaborate($user) && $this->canViewConversation($user, $conversation);
    }

    /**
     * Include or revoke staff: operations staff, or the conversation owner holding the collaborate capability.
     */
    public function canManageCollaborators(User $user, Conversation $conversation): bool
    {
        if ($this->hasFullInbox($user)) {
            return true;
        }

        return $user->isActive()
            && $user->can(ArkCapability::CommunicationsCollaborate->value)
            && $this->isOwner($user, $conversation);
    }

    /**
     * Create follow-ups on a conversation: anyone who can collaborate and can view it.
     */
    public function canManageFollowUps(User $user, Conversation $conversation): bool
    {
        return $this->canCollaborate($user) && $this->canViewConversation($user, $conversation);
    }

    /**
     * Assign a follow-up to someone other than yourself, or reassign one: operations staff or the owner.
     */
    public function canAssignFollowUps(User $user, Conversation $conversation): bool
    {
        return $this->canManageFollowUps($user, $conversation)
            && ($this->hasFullInbox($user) || $this->isOwner($user, $conversation));
    }

    /**
     * Complete, cancel, or edit one follow-up: operations staff, the conversation owner, or its assignee.
     */
    public function canActOnFollowUp(User $user, AdvisorFollowUp $followUp): bool
    {
        $conversation = $followUp->conversation;
        $isAssignee = $followUp->assigned_to_user_id !== null
            && (int) $followUp->assigned_to_user_id === (int) $user->id;

        if ($conversation === null) {
            return $this->hasFullInbox($user) || ($this->canCollaborate($user) && $isAssignee);
        }

        return $this->canManageFollowUps($user, $conversation)
            && ($this->hasFullInbox($user) || $this->isOwner($user, $conversation) || $isAssignee);
    }

    private function isOwner(User $user, Conversation $conversation): bool
    {
        return $conversation->owned_by_user_id !== null
            && (int) $conversation->owned_by_user_id === (int) $user->id;
    }

    public function isInvolved(User $user, Conversation $conversation): bool
    {
        if ((int) $conversation->owned_by_user_id === (int) $user->id) {
            return true;
        }

        return AdvisorFollowUp::query()
            ->where('conversation_id', $conversation->id)
            ->where('assigned_to_user_id', $user->id)
            ->where('status', 'pending')
            ->whereNull('completed_at')
            ->exists()
            || ConversationCollaborator::query()
                ->where('conversation_id', $conversation->id)
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->exists()
            || ConversationLink::query()
                ->where('conversation_id', $conversation->id)
                ->where('linkable_type', (new RepairOrder)->getMorphClass())
                ->whereIn('linkable_id', $this->assignedRepairOrderIds($user))
                ->exists();
    }

    /**
     * @return Collection<int, int>
     */
    public function involvedConversationIds(User $user): Collection
    {
        $roMorph = (new RepairOrder)->getMorphClass();

        return collect()
            ->merge(Conversation::query()->where('owned_by_user_id', $user->id)->pluck('id'))
            ->merge(
                AdvisorFollowUp::query()
                    ->where('assigned_to_user_id', $user->id)
                    ->where('status', 'pending')
                    ->whereNull('completed_at')
                    ->whereNotNull('conversation_id')
                    ->pluck('conversation_id'),
            )
            ->merge(
                ConversationCollaborator::query()
                    ->where('user_id', $user->id)
                    ->whereNull('revoked_at')
                    ->pluck('conversation_id'),
            )
            ->merge(
                ConversationLink::query()
                    ->where('linkable_type', $roMorph)
                    ->whereIn('linkable_id', $this->assignedRepairOrderIds($user))
                    ->pluck('conversation_id'),
            )
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * Conversations linked to a repair order that this user may open.
     *
     * @return Collection<int, Conversation>
     */
    public function viewableConversationsForRepairOrder(User $user, RepairOrder $repairOrder): Collection
    {
        if (! $this->canCollaborate($user)) {
            return collect();
        }

        return Conversation::query()
            ->whereIn('id', ConversationLink::query()
                ->where('linkable_type', $repairOrder->getMorphClass())
                ->where('linkable_id', $repairOrder->id)
                ->select('conversation_id'))
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Conversation $conversation): bool => $this->canViewConversation($user, $conversation))
            ->values();
    }

    /**
     * Active staff who can collaborate, with those tied to the conversation first.
     *
     * @return Collection<int, array{id: int, name: string, suggested: bool, reason: string|null}>
     */
    public function mentionableStaff(User $viewer, Conversation $conversation): Collection
    {
        $roMorph = (new RepairOrder)->getMorphClass();
        $roIds = ConversationLink::query()
            ->where('conversation_id', $conversation->id)
            ->where('linkable_type', $roMorph)
            ->pluck('linkable_id');
        $technicianIds = RepairOrder::query()
            ->whereIn('id', $roIds)
            ->whereNotNull('assigned_technician_id')
            ->pluck('assigned_technician_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $ownerId = $conversation->owned_by_user_id !== null ? (int) $conversation->owned_by_user_id : null;

        return $this->mentionableStaffDirectory($viewer, $technicianIds, $ownerId);
    }

    /**
     * Mentionable staff for an RO before any conversation exists (first Team post).
     *
     * @return Collection<int, array{id: int, name: string, suggested: bool, reason: string|null}>
     */
    public function mentionableStaffForRepairOrder(User $viewer, RepairOrder $repairOrder): Collection
    {
        $technicianIds = $repairOrder->assigned_technician_id !== null
            ? [(int) $repairOrder->assigned_technician_id]
            : [];

        return $this->mentionableStaffDirectory($viewer, $technicianIds, null);
    }

    /**
     * @param  list<int>  $technicianIds
     * @return Collection<int, array{id: int, name: string, suggested: bool, reason: string|null}>
     */
    private function mentionableStaffDirectory(User $viewer, array $technicianIds, ?int $ownerId): Collection
    {
        return User::query()
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $user->id !== $viewer->id && $this->canCollaborate($user))
            ->map(function (User $user) use ($ownerId, $technicianIds): array {
                $reason = match (true) {
                    $ownerId !== null && $ownerId === (int) $user->id => 'Conversation owner',
                    in_array((int) $user->id, $technicianIds, true) => 'Assigned technician',
                    default => null,
                };

                return [
                    'id' => (int) $user->id,
                    'name' => (string) $user->name,
                    'suggested' => $reason !== null,
                    'reason' => $reason,
                ];
            })
            ->sortBy(fn (array $row): int => $row['suggested'] ? 0 : 1)
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function assignedRepairOrderIds(User $user): Collection
    {
        return RepairOrder::query()
            ->where('assigned_technician_id', $user->id)
            ->pluck('id');
    }
}
