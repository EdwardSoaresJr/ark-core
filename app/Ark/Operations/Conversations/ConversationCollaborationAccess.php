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

    public function isInvolved(User $user, Conversation $conversation): bool
    {
        if ((int) $conversation->owned_by_user_id === (int) $user->id) {
            return true;
        }

        return ConversationNoteMention::query()
            ->where('mentioned_user_id', $user->id)
            ->whereHas('message', fn ($query) => $query->where('conversation_id', $conversation->id))
            ->exists()
            || AdvisorFollowUp::query()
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
                ConversationNoteMention::query()
                    ->where('conversation_note_mentions.mentioned_user_id', $user->id)
                    ->join('conversation_messages', 'conversation_messages.id', '=', 'conversation_note_mentions.conversation_message_id')
                    ->pluck('conversation_messages.conversation_id'),
            )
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

        return User::query()
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $user->id !== $viewer->id && $this->canCollaborate($user))
            ->map(function (User $user) use ($ownerId, $technicianIds): array {
                $reason = match (true) {
                    $ownerId === (int) $user->id => 'Conversation owner',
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
